<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class CsvImportService
{
    protected $requiredColumns = ['sku', 'name', 'price', 'quantity'];
    
    /**
     * Import products from CSV file.
     *
     * @param string $filePath
     * @param callable|null $progressCallback
     * @return array
     */
    public function importProducts(string $filePath, callable $progressCallback = null): array
    {
        $results = [
            'total' => 0,
            'imported' => 0,
            'updated' => 0,
            'invalid' => 0,
            'duplicates' => 0,
            'errors' => [],
        ];

        if (!file_exists($filePath)) {
            throw new \Exception("File not found: {$filePath}");
        }

        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new \Exception("Unable to open file: {$filePath}");
        }

        // Read header row
        $headers = fgetcsv($handle);
        if ($headers === false) {
            fclose($handle);
            throw new \Exception("Unable to read CSV headers");
        }

        // Normalize headers
        $headers = array_map('trim', $headers);
        $headers = array_map('strtolower', $headers);

        // Validate required columns
        $missingColumns = array_diff($this->requiredColumns, $headers);
        if (!empty($missingColumns)) {
            fclose($handle);
            throw new \Exception("Missing required columns: " . implode(', ', $missingColumns));
        }

        // Count total rows for progress tracking
        $totalRows = 0;
        while (fgetcsv($handle) !== false) {
            $totalRows++;
        }
        rewind($handle);
        fgetcsv($handle); // Skip header again

        $lineNumber = 1;
        $seenSkus = [];
        $processedRows = 0;

        while (($row = fgetcsv($handle)) !== false) {
            $lineNumber++;
            $results['total']++;

            // Skip empty rows
            if (empty(array_filter($row))) {
                continue;
            }

            // Combine headers with row data
            $data = array_combine($headers, $row);

            // Check for duplicate SKU in current batch
            $sku = trim($data['sku'] ?? '');
            if (isset($seenSkus[$sku])) {
                $results['duplicates']++;
                $results['errors'][] = "Line {$lineNumber}: Duplicate SKU '{$sku}' in CSV";
                continue;
            }
            $seenSkus[$sku] = true;

            // Validate row data
            $validationResult = $this->validateRow($data, $lineNumber);
            if (!$validationResult['valid']) {
                $results['invalid']++;
                $results['errors'] = array_merge($results['errors'], $validationResult['errors']);
                continue;
            }

            // Upsert product
            try {
                $upsertResult = $this->upsertProduct($validationResult['data']);
                if ($upsertResult['created']) {
                    $results['imported']++;
                } else {
                    $results['updated']++;
                }
            } catch (\Exception $e) {
                $results['invalid']++;
                $results['errors'][] = "Line {$lineNumber}: " . $e->getMessage();
                Log::error("CSV Import Error", [
                    'line' => $lineNumber,
                    'data' => $data,
                    'error' => $e->getMessage(),
                ]);
            }

            // Call progress callback
            $processedRows++;
            if ($progressCallback) {
                $progressCallback($processedRows, $totalRows);
            }
        }

        fclose($handle);

        return $results;
    }

    /**
     * Validate a single row of data.
     *
     * @param array $data
     * @param int $lineNumber
     * @return array
     */
    protected function validateRow(array $data, int $lineNumber): array
    {
        $rules = [
            'sku' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'quantity' => 'required|integer|min:0',
        ];

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            $errors = [];
            foreach ($validator->errors()->all() as $error) {
                $errors[] = "Line {$lineNumber}: {$error}";
            }
            return [
                'valid' => false,
                'errors' => $errors,
                'data' => null,
            ];
        }

        return [
            'valid' => true,
            'errors' => [],
            'data' => [
                'sku' => trim($data['sku']),
                'name' => trim($data['name']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'price' => (float) $data['price'],
                'quantity' => (int) $data['quantity'],
            ],
        ];
    }

    /**
     * Upsert a product (create or update).
     *
     * @param array $data
     * @return array
     */
    public function upsertProduct(array $data): array
    {
        $created = false;

        DB::beginTransaction();
        try {
            $product = Product::where('sku', $data['sku'])->first();

            if ($product) {
                // Update existing product
                $product->update($data);
            } else {
                // Create new product
                $product = Product::create($data);
                $created = true;
            }

            DB::commit();

            return [
                'created' => $created,
                'product' => $product,
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }
}
