<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeeklyRecapTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_recap_requires_authentication(): void
    {
        $this->getJson('/api/recaps/weekly')->assertStatus(401);
        $this->getJson('/api/recaps/weekly/export')->assertStatus(401);
    }

    public function test_weekly_recap_aggregates_monday_to_sunday_buckets_and_calculates_metrics(): void
    {
        $user = User::factory()->create();

        $coffee = Product::create([
            'sku' => 'SB-KOPI-01',
            'name' => 'Biji Kopi Arabica',
            'category' => 'Biji Kopi',
            'unit' => 'kg',
            'current_stock' => 10,
            'lead_time_days' => 3,
            'purchase_price' => 200000,
        ]);

        $milk = Product::create([
            'sku' => 'SB-SUSU-01',
            'name' => 'Fresh Milk 1L',
            'category' => 'Susu & Dairy',
            'unit' => 'pack',
            'current_stock' => 20,
            'lead_time_days' => 2,
            'purchase_price' => 25000,
        ]);

        // Week 1 of Nov 2026 (2026-11-02 Mon .. 2026-11-08 Sun): out = 2 * 200.000 = 400.000
        StockMovement::create([
            'product_id' => $coffee->id,
            'type' => 'out',
            'source' => 'manual',
            'quantity' => 2,
            'transaction_date' => '2026-11-03',
        ]);

        // Week 2 of Nov 2026 (2026-11-09 Mon .. 2026-11-15 Sun):
        // out coffee: 3 * 200.000 = 600.000, out milk: 4 * 25.000 = 100.000 -> total out = 700.000 (+75% vs 400.000)
        // in milk: 10 * 25.000 = 250.000
        StockMovement::create([
            'product_id' => $coffee->id,
            'type' => 'out',
            'source' => 'manual',
            'quantity' => 3,
            'transaction_date' => '2026-11-10',
        ]);
        StockMovement::create([
            'product_id' => $milk->id,
            'type' => 'out',
            'source' => 'manual',
            'quantity' => 4,
            'transaction_date' => '2026-11-12',
        ]);
        StockMovement::create([
            'product_id' => $milk->id,
            'type' => 'in',
            'source' => 'manual',
            'quantity' => 10,
            'transaction_date' => '2026-11-13',
        ]);

        $response = $this->actingAs($user)
            ->getJson('/api/recaps/weekly?month=2026-11');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.filters.mode', 'month')
            ->assertJsonPath('data.filters.month', '2026-11')
            ->assertJsonPath('data.filters.selected_week', '2026-11-09')
            ->assertJsonPath('data.summary.total_usage_value', 700000)
            ->assertJsonPath('data.summary.previous_usage_value', 400000)
            ->assertJsonPath('data.summary.usage_change_percent', 75)
            ->assertJsonPath('data.summary.total_purchase_value', 250000)
            ->assertJsonPath('data.summary.top_used_product.sku', 'SB-KOPI-01')
            ->assertJsonPath('data.summary.top_used_product.out_value', 600000);

        $breakdown = $response->json('data.product_breakdown');
        $this->assertCount(2, $breakdown);
        $this->assertEquals('SB-KOPI-01', $breakdown[0]['sku']);
        $this->assertEquals(3, $breakdown[0]['total_out']);
        $this->assertEquals('SB-SUSU-01', $breakdown[1]['sku']);
        $this->assertEquals(10, $breakdown[1]['total_in']);
    }

    public function test_weekly_recap_supports_product_filter_trailing_weeks_and_csv_export(): void
    {
        $user = User::factory()->create();

        $coffee = Product::create([
            'sku' => 'SB-KOPI-01',
            'name' => 'Biji Kopi Arabica',
            'unit' => 'kg',
            'current_stock' => 15,
            'lead_time_days' => 3,
            'purchase_price' => 150000,
        ]);

        $syrup = Product::create([
            'sku' => 'SB-SYR-01',
            'name' => 'Sirup Caramel',
            'unit' => 'botol',
            'current_stock' => 8,
            'lead_time_days' => 2,
            'purchase_price' => 120000,
        ]);

        $today = now()->toDateString();

        StockMovement::create([
            'product_id' => $coffee->id,
            'type' => 'out',
            'source' => 'manual',
            'quantity' => 2,
            'transaction_date' => $today,
        ]);

        StockMovement::create([
            'product_id' => $syrup->id,
            'type' => 'out',
            'source' => 'manual',
            'quantity' => 5,
            'transaction_date' => $today,
        ]);

        // Filter trailing 4 weeks + specific product
        $res = $this->actingAs($user)
            ->getJson('/api/recaps/weekly?month=&weeks=4&product_id=' . $coffee->id);

        $res->assertStatus(200)
            ->assertJsonPath('data.filters.mode', 'weeks')
            ->assertJsonPath('data.filters.weeks', 4)
            ->assertJsonPath('data.summary.total_usage_value', 300000);

        $this->assertCount(4, $res->json('data.weekly_list'));
        $this->assertCount(1, $res->json('data.product_breakdown'));
        $this->assertEquals('SB-KOPI-01', $res->json('data.product_breakdown.0.sku'));

        // CSV Export check
        $exportRes = $this->actingAs($user)
            ->get('/api/recaps/weekly/export?month=&weeks=4&product_id=' . $coffee->id);

        $exportRes->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $exportRes->headers->get('Content-Type'));
        $csvContent = $exportRes->streamedContent();
        $this->assertStringContainsString('SB-KOPI-01', $csvContent);
        $this->assertStringNotContainsString('SB-SYR-01', $csvContent);
    }
}
