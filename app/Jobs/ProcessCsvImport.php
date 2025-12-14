<?php

namespace App\Jobs;

use App\Models\ImportJob;
use App\Services\CsvImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessCsvImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 600; // 10 minutes
    public $tries = 3;

    protected $importJobId;
    protected $filePath;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($importJobId, $filePath)
    {
        $this->importJobId = $importJobId;
        $this->filePath = $filePath;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(CsvImportService $csvImportService)
    {
        $importJob = ImportJob::where('job_id', $this->importJobId)->first();

        if (!$importJob) {
            Log::error("Import job not found: {$this->importJobId}");
            return;
        }

        try {
            // Update status to processing
            $importJob->update([
                'status' => 'processing',
                'started_at' => now(),
            ]);

            // Process the CSV with progress callback
            $result = $csvImportService->importProducts(
                $this->filePath,
                function ($processed, $total) use ($importJob) {
                    // Update progress every 100 rows
                    if ($processed % 100 == 0 || $processed == $total) {
                        $importJob->update([
                            'processed_rows' => $processed,
                            'total_rows' => $total,
                        ]);
                    }
                }
            );

            // Update final results
            $importJob->update([
                'status' => 'completed',
                'total_rows' => $result['total'],
                'processed_rows' => $result['total'],
                'imported_count' => $result['imported'],
                'updated_count' => $result['updated'],
                'invalid_count' => $result['invalid'],
                'duplicate_count' => $result['duplicates'],
                'errors' => $result['errors'] ?? [],
                'completed_at' => now(),
            ]);

            // Clean up the uploaded file
            if (Storage::exists($this->filePath)) {
                Storage::delete($this->filePath);
            }

        } catch (\Exception $e) {
            Log::error("CSV Import failed: " . $e->getMessage(), [
                'job_id' => $this->importJobId,
                'trace' => $e->getTraceAsString(),
            ]);

            $importJob->update([
                'status' => 'failed',
                'errors' => [
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ],
                'completed_at' => now(),
            ]);

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     *
     * @param  \Throwable  $exception
     * @return void
     */
    public function failed(\Throwable $exception)
    {
        $importJob = ImportJob::where('job_id', $this->importJobId)->first();

        if ($importJob) {
            $importJob->update([
                'status' => 'failed',
                'errors' => [
                    'message' => $exception->getMessage(),
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                ],
                'completed_at' => now(),
            ]);
        }
    }
}
