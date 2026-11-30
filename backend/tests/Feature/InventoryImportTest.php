<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class InventoryImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_preview_csv_and_auto_detect_columns(): void
    {
        $csvContent = "Nama Bahan,Pemakaian,Stok,Harga Beli\n" .
                      "Biji Kopi Gayo,15 kg,10 pack,Rp 120.000\n" .
                      "Susu UHT,30 liter,50 pack,Rp 24.000\n";

        $file = UploadedFile::fake()->createWithContent('stok_kedai.csv', $csvContent);

        $response = $this->postJson('/api/import/preview', [
            'file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'headers',
            'sample_rows',
            'suggested_mapping' => [
                'name',
                'qty_out',
                'current_stock',
                'purchase_price',
            ],
        ]);

        $mapping = $response->json('suggested_mapping');
        $this->assertEquals('Nama Bahan', $mapping['name']);
        $this->assertEquals('Pemakaian', $mapping['qty_out']);
        $this->assertEquals('Stok', $mapping['current_stock']);
        $this->assertEquals('Harga Beli', $mapping['purchase_price']);
    }

    public function test_can_import_csv_with_flexible_mapping_and_auto_clean_values(): void
    {
        $csvContent = "Item,Usage,Sisa,Price\n" .
                      "Arabica Blend,25,10 pack,Rp 150.000\n" .
                      "Matcha Powder,8,5 kaleng,Rp 95.000\n";

        $file = UploadedFile::fake()->createWithContent('import_custom.csv', $csvContent);

        $response = $this->postJson('/api/import', [
            'file' => $file,
            'replace_existing' => 1,
            'mapping' => [
                'name' => 'Item',
                'qty_out' => 'Usage',
                'current_stock' => 'Sisa',
                'purchase_price' => 'Price',
            ],
        ]);

        $response->assertStatus(200);
        $this->assertEquals(2, Product::count());

        $coffee = Product::where('name', 'Arabica Blend')->first();
        $this->assertNotNull($coffee);
        $this->assertStringStartsWith('SB-', $coffee->sku); // auto-generated SKU
        $this->assertEquals(10.0, $coffee->current_stock);
        $this->assertEquals(150000.0, $coffee->purchase_price);

        // Verify stock movement was created
        $movement = $coffee->stockMovements()->where('type', 'out')->first();
        $this->assertNotNull($movement);
        $this->assertEquals(25.0, $movement->quantity);

        // Verify forecasting recommendations were created
        $this->assertNotNull($coffee->latestRecommendation);

        // Verify safety_stock > 0 and rop > 0 are persisted to products table
        $coffee->refresh();
        $this->assertGreaterThan(0, (float) $coffee->safety_stock);
        $this->assertGreaterThan(0, (float) $coffee->reorder_point);
        $this->assertContains($coffee->status, ['critical', 'warning', 'safe']);

        $matcha = Product::where('name', 'Matcha Powder')->first();
        $this->assertNotNull($matcha);
        $this->assertGreaterThan(0, (float) $matcha->safety_stock);
        $this->assertGreaterThan(0, (float) $matcha->reorder_point);
    }

    public function test_multi_period_csv_import_calculates_and_persists_forecast_metrics_on_products(): void
    {
        $csvContent = "SKU,Nama Bahan,Bulan,Pemakaian,Stok,Lead Time,Harga\n" .
                      "SB-KOPI-01,Biji Kopi Arabica,2026-06,80,5,3,Rp 150.000\n" .
                      "SB-KOPI-01,Biji Kopi Arabica,2026-07,90,5,3,Rp 150.000\n" .
                      "SB-KOPI-01,Biji Kopi Arabica,2026-08,110,5,3,Rp 150.000\n" .
                      "SB-KOPI-01,Biji Kopi Arabica,2026-09,105,5,3,Rp 150.000\n" .
                      "SB-KOPI-01,Biji Kopi Arabica,2026-10,120,5,3,Rp 150.000\n" .
                      "SB-KOPI-01,Biji Kopi Arabica,2026-11,130,5,3,Rp 150.000\n";

        $file = UploadedFile::fake()->createWithContent('sweetbrew_dataset_multi.csv', $csvContent);

        $response = $this->postJson('/api/import', [
            'file' => $file,
            'replace_existing' => 1,
            'mapping' => [
                'sku' => 'SKU',
                'name' => 'Nama Bahan',
                'period_month' => 'Bulan',
                'qty_out' => 'Pemakaian',
                'current_stock' => 'Stok',
                'lead_time_days' => 'Lead Time',
                'purchase_price' => 'Harga',
            ],
        ]);

        $response->assertStatus(200);

        // Product should exist as a single consolidated record
        $this->assertEquals(1, Product::count());
        $product = Product::where('sku', 'SB-KOPI-01')->first();
        $this->assertNotNull($product);

        // 6 historical stock movements should be recorded
        $this->assertEquals(6, $product->stockMovements()->where('type', 'out')->count());

        // safety_stock and reorder_point must be strictly > 0 and persisted
        $this->assertGreaterThan(0, (float) $product->safety_stock);
        $this->assertGreaterThan(0, (float) $product->reorder_point);

        // Since current_stock is 5 and reorder_point / safety_stock will be higher, status should be warning or critical
        $this->assertContains($product->status, ['critical', 'warning']);

        // Auto-ROP Pipeline: Verify that RestockOrder was automatically created in 'to_order'
        $restockOrder = \App\Models\RestockOrder::where('product_id', $product->id)->first();
        $this->assertNotNull($restockOrder);
        $this->assertEquals('to_order', $restockOrder->status);
        $this->assertEquals('auto', $restockOrder->trigger_type);
        $this->assertGreaterThan(0, $restockOrder->qty_order);

        // Verify that recalculating forecast does NOT create duplicate tickets
        app(\App\Services\InventoryForecastService::class)->calculateForProduct($product->fresh());
        $this->assertEquals(1, \App\Models\RestockOrder::where('product_id', $product->id)->count());
    }

    public function test_auto_rop_pipeline_triggers_on_product_update(): void
    {
        $user = User::factory()->create();

        $supplier = \App\Models\Supplier::create([
            'name' => 'Supplier Test',
            'whatsapp' => '08123456789',
        ]);

        $product = Product::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SB-TEST-01',
            'name' => 'Syrup Vanilla',
            'unit' => 'botol',
            'current_stock' => 20,
            'lead_time_days' => 2,
            'purchase_price' => 50000,
            'safety_stock' => 5,
            'reorder_point' => 15,
            'status' => 'safe',
        ]);

        // When updated to low stock (e.g., current_stock = 3 <= safety_stock 5 -> critical)
        $response = $this->actingAs($user)->putJson("/api/products/{$product->id}", [
            'supplier_id' => $supplier->id,
            'sku' => 'SB-TEST-01',
            'name' => 'Syrup Vanilla',
            'unit' => 'botol',
            'current_stock' => 3,
            'lead_time_days' => 2,
            'safety_stock' => 5,
            'reorder_point' => 15,
        ]);

        $response->assertStatus(200);

        $product->refresh();
        $this->assertEquals('critical', $product->status);

        // An auto-ROP restock order ticket should be created in 'to_order'
        $order = \App\Models\RestockOrder::where('product_id', $product->id)->first();
        $this->assertNotNull($order);
        $this->assertEquals('to_order', $order->status);
        $this->assertEquals('auto', $order->trigger_type);
        $this->assertGreaterThan(0, $order->qty_order);

        // Updating again should NOT create duplicate orders
        $this->actingAs($user)->putJson("/api/products/{$product->id}", [
            'sku' => 'SB-TEST-01',
            'name' => 'Syrup Vanilla',
            'unit' => 'botol',
            'current_stock' => 2,
        ]);
        $this->assertEquals(1, \App\Models\RestockOrder::where('product_id', $product->id)->count());
    }
}
