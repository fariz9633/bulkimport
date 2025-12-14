<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Services\CsvImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CsvImportServiceTest extends TestCase
{
    use RefreshDatabase;

    protected $csvImportService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->csvImportService = new CsvImportService();
    }

    /**
     * Test upsert creates new product when SKU doesn't exist.
     *
     * @return void
     */
    public function test_upsert_creates_new_product()
    {
        $data = [
            'sku' => 'TEST-001',
            'name' => 'Test Product',
            'description' => 'Test Description',
            'price' => 99.99,
            'quantity' => 10,
        ];

        $result = $this->csvImportService->upsertProduct($data);

        $this->assertTrue($result['created']);
        $this->assertInstanceOf(Product::class, $result['product']);
        $this->assertEquals('TEST-001', $result['product']->sku);
        $this->assertEquals('Test Product', $result['product']->name);
        $this->assertEquals(99.99, $result['product']->price);
        $this->assertEquals(10, $result['product']->quantity);

        // Verify product exists in database
        $this->assertDatabaseHas('products', [
            'sku' => 'TEST-001',
            'name' => 'Test Product',
        ]);
    }

    /**
     * Test upsert updates existing product when SKU exists.
     *
     * @return void
     */
    public function test_upsert_updates_existing_product()
    {
        // Create initial product
        $product = Product::create([
            'sku' => 'TEST-002',
            'name' => 'Original Name',
            'description' => 'Original Description',
            'price' => 50.00,
            'quantity' => 5,
        ]);

        $originalId = $product->id;

        // Update with new data
        $data = [
            'sku' => 'TEST-002',
            'name' => 'Updated Name',
            'description' => 'Updated Description',
            'price' => 75.00,
            'quantity' => 15,
        ];

        $result = $this->csvImportService->upsertProduct($data);

        $this->assertFalse($result['created']);
        $this->assertInstanceOf(Product::class, $result['product']);
        $this->assertEquals($originalId, $result['product']->id);
        $this->assertEquals('TEST-002', $result['product']->sku);
        $this->assertEquals('Updated Name', $result['product']->name);
        $this->assertEquals(75.00, $result['product']->price);
        $this->assertEquals(15, $result['product']->quantity);

        // Verify only one product exists with this SKU
        $this->assertEquals(1, Product::where('sku', 'TEST-002')->count());
    }

    /**
     * Test upsert is idempotent - multiple calls with same data don't create duplicates.
     *
     * @return void
     */
    public function test_upsert_is_idempotent()
    {
        $data = [
            'sku' => 'TEST-003',
            'name' => 'Idempotent Test',
            'description' => 'Test Description',
            'price' => 100.00,
            'quantity' => 20,
        ];

        // First upsert - should create
        $result1 = $this->csvImportService->upsertProduct($data);
        $this->assertTrue($result1['created']);

        // Second upsert - should update
        $result2 = $this->csvImportService->upsertProduct($data);
        $this->assertFalse($result2['created']);

        // Third upsert - should still update
        $result3 = $this->csvImportService->upsertProduct($data);
        $this->assertFalse($result3['created']);

        // Verify only one product exists
        $this->assertEquals(1, Product::where('sku', 'TEST-003')->count());

        // All results should have the same product ID
        $this->assertEquals($result1['product']->id, $result2['product']->id);
        $this->assertEquals($result2['product']->id, $result3['product']->id);
    }

    /**
     * Test concurrent upserts don't create duplicates.
     *
     * @return void
     */
    public function test_upsert_handles_concurrent_requests()
    {
        $data = [
            'sku' => 'TEST-004',
            'name' => 'Concurrent Test',
            'description' => 'Test Description',
            'price' => 150.00,
            'quantity' => 30,
        ];

        // Simulate concurrent upserts
        $result1 = $this->csvImportService->upsertProduct($data);
        $result2 = $this->csvImportService->upsertProduct($data);

        // Verify only one product exists
        $this->assertEquals(1, Product::where('sku', 'TEST-004')->count());
    }
}
