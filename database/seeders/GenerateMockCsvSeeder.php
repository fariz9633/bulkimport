<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class GenerateMockCsvSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $rowCount = 10000;
        $filename = 'mock_products.csv';
        
        // Create storage directory if it doesn't exist
        if (!Storage::exists('mock-data')) {
            Storage::makeDirectory('mock-data');
        }

        $filePath = storage_path('app/mock-data/' . $filename);
        $handle = fopen($filePath, 'w');

        // Write header
        fputcsv($handle, ['sku', 'name', 'description', 'price', 'quantity']);

        // Generate mock data
        $categories = ['Electronics', 'Clothing', 'Books', 'Home & Garden', 'Sports', 'Toys', 'Food', 'Beauty'];
        $adjectives = ['Premium', 'Deluxe', 'Standard', 'Professional', 'Classic', 'Modern', 'Vintage', 'Eco-Friendly'];
        $colors = ['Red', 'Blue', 'Green', 'Black', 'White', 'Silver', 'Gold', 'Purple'];

        for ($i = 1; $i <= $rowCount; $i++) {
            $category = $categories[array_rand($categories)];
            $adjective = $adjectives[array_rand($adjectives)];
            $color = $colors[array_rand($colors)];
            
            $sku = sprintf('SKU-%06d', $i);
            $name = "{$adjective} {$color} {$category} Item {$i}";
            $description = "This is a high-quality {$adjective} {$category} product in {$color}. Perfect for everyday use.";
            $price = number_format(rand(999, 99999) / 100, 2, '.', '');
            $quantity = rand(0, 1000);

            fputcsv($handle, [$sku, $name, $description, $price, $quantity]);

            // Add some duplicates (for testing)
            if ($i % 500 == 0) {
                fputcsv($handle, [$sku, $name . ' Duplicate', $description, $price, $quantity]);
            }

            // Add some invalid rows (for testing)
            if ($i % 1000 == 0) {
                // Missing required field
                fputcsv($handle, [$sku, '', $description, $price, $quantity]);
            }

            if ($i % 1500 == 0) {
                // Invalid price
                fputcsv($handle, [sprintf('SKU-%06d-INV', $i), $name, $description, 'invalid', $quantity]);
            }
        }

        fclose($handle);

        $this->command->info("Generated {$rowCount} mock products in {$filePath}");
        $this->command->info("File size: " . number_format(filesize($filePath) / 1024 / 1024, 2) . " MB");
    }
}

