<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\RestockOrder;
use App\Models\StockMovement;
use App\Services\InventoryForecastService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function __construct(
        protected InventoryForecastService $forecastService
    ) {}

    /**
     * Get KPI summary, valuation, and restock pipeline sneak peek.
     */
    public function summary(): JsonResponse
    {
        $products = Product::all();

        $totalProducts = $products->count();
        $totalValuation = $products->sum(function ($p) {
            return (float) $p->current_stock * (float) ($p->purchase_price ?? 0);
        });

        $criticalCount = $products->filter(fn ($p) => (float) $p->current_stock <= (float) $p->safety_stock)->count();
        $warningCount = $products->filter(fn ($p) => (float) $p->current_stock > (float) $p->safety_stock && (float) $p->current_stock <= (float) $p->reorder_point)->count();
        $safeCount = $products->filter(fn ($p) => (float) $p->current_stock > (float) $p->reorder_point)->count();

        // Count of to_order restock orders for dynamic sidebar badge
        $toOrderCount = RestockOrder::where('status', 'to_order')->count();

        // 2-3 latest cards for each column in Restock Pipeline sneak peek
        $toOrderCards = RestockOrder::with('product')
            ->where('status', 'to_order')
            ->orderBy('created_at', 'desc')
            ->limit(3)
            ->get()
            ->map(fn ($o) => $this->formatSneakPeekCard($o));

        $purchasedCards = RestockOrder::with('product')
            ->where('status', 'purchased')
            ->orderBy('created_at', 'desc')
            ->limit(3)
            ->get()
            ->map(fn ($o) => $this->formatSneakPeekCard($o));

        $receivedCards = RestockOrder::with('product')
            ->where('status', 'received')
            ->orderBy('synced_at', 'desc')
            ->limit(3)
            ->get()
            ->map(fn ($o) => $this->formatSneakPeekCard($o));

        return response()->json([
            'status' => 'success',
            'data' => [
                'total_products' => $totalProducts,
                'total_valuation' => $totalValuation,
                'critical_count' => $criticalCount,
                'warning_count' => $warningCount,
                'safe_count' => $safeCount,
                'to_order_count' => $toOrderCount,
                'restock_sneak_peek' => [
                    'to_order' => [
                        'count' => RestockOrder::where('status', 'to_order')->count(),
                        'items' => $toOrderCards,
                    ],
                    'purchased' => [
                        'count' => RestockOrder::where('status', 'purchased')->count(),
                        'items' => $purchasedCards,
                    ],
                    'received' => [
                        'count' => RestockOrder::where('status', 'received')->count(),
                        'items' => $receivedCards,
                    ],
                ],
            ],
        ]);
    }

    /**
     * Get SES Forecast, accuracy, and chart data for selected product.
     */
    public function forecast(Request $request): JsonResponse
    {
        $productId = $request->query('product_id');

        if ($productId) {
            $product = Product::find($productId);
        } else {
            // Default to first product or product with critical/warning status
            $product = Product::where('status', 'critical')->first()
                ?? Product::where('status', 'warning')->first()
                ?? Product::orderBy('id', 'asc')->first();
        }

        if (! $product) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada produk ditemukan dalam sistem.',
            ], 404);
        }

        $alpha = (float) $request->query('alpha', $product->optimal_alpha ?? 0.35);
        $alpha = max(0.05, min(0.95, $alpha));

        $result = $this->calculateProductForecastDetails($product, $alpha);

        return response()->json([
            'status' => 'success',
            'data' => $result,
        ]);
    }

    /**
     * Grid search alpha (0.05 to 0.95) for lowest MAPE and persist optimal_alpha.
     */
    public function autoAlpha(Request $request): JsonResponse
    {
        $request->validate([
            'product_id' => ['required', 'exists:products,id'],
        ]);

        $product = Product::findOrFail($request->input('product_id'));

        $formatSql = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', transaction_date)"
            : "DATE_FORMAT(transaction_date, '%Y-%m')";

        // Retrieve historical monthly usages
        $monthlyUsages = $product->stockMovements()
            ->where('type', 'out')
            ->select(
                DB::raw("{$formatSql} as period_month"),
                DB::raw('SUM(quantity) as total_out')
            )
            ->groupBy('period_month')
            ->orderBy('period_month', 'asc')
            ->get();

        if ($monthlyUsages->count() < 2) {
            return response()->json([
                'status' => 'success',
                'message' => 'Data historis belum cukup untuk optimasi otomatis. Menggunakan default alpha 0.35.',
                'best_alpha' => 0.35,
                'data' => $this->calculateProductForecastDetails($product, 0.35),
            ]);
        }

        $actuals = $monthlyUsages->pluck('total_out')->map(fn ($v) => (float) $v)->toArray();

        $bestAlpha = 0.35;
        $lowestMape = PHP_FLOAT_MAX;

        // Grid search step 0.05 from 0.05 to 0.95
        for ($a = 5; $a <= 95; $a += 5) {
            $testAlpha = $a / 100.0;
            $mapeList = [];
            $forecasts = [];

            foreach ($actuals as $idx => $act) {
                if ($idx === 0) {
                    $forecasts[] = $act;
                } else {
                    $prevAct = $actuals[$idx - 1];
                    $prevF = $forecasts[$idx - 1];
                    $fVal = ($testAlpha * $prevAct) + ((1 - $testAlpha) * $prevF);
                    $forecasts[] = $fVal;

                    if ($act > 0) {
                        $mapeList[] = (abs($act - $fVal) / $act) * 100;
                    }
                }
            }

            $avgMape = count($mapeList) > 0 ? (array_sum($mapeList) / count($mapeList)) : 100;
            if ($avgMape < $lowestMape) {
                $lowestMape = $avgMape;
                $bestAlpha = $testAlpha;
            }
        }

        // Save optimal_alpha to product
        $product->update([
            'optimal_alpha' => $bestAlpha,
        ]);

        $result = $this->calculateProductForecastDetails($product->fresh(), $bestAlpha);

        return response()->json([
            'status' => 'success',
            'message' => "Nilai alpha optimal ({$bestAlpha}) dengan MAPE terendah (" . round($lowestMape, 1) . "%) berhasil ditetapkan.",
            'best_alpha' => $bestAlpha,
            'data' => $result,
        ]);
    }

    /**
     * Export summary report as downloadable CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $products = Product::with(['supplier'])->orderBy('name', 'asc')->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="SweetBrew_Inventory_Report_' . date('Ymd_His') . '.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($products) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM for Excel compatibility
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // CSV Header
            fputcsv($handle, [
                'SKU',
                'Nama Bahan Baku',
                'Kategori',
                'Supplier',
                'Stok Saat Ini',
                'Satuan',
                'Harga Beli (Rp)',
                'Total Valuasi (Rp)',
                'Lead Time (Hari)',
                'Safety Stock',
                'Reorder Point (ROP)',
                'Status',
                'Optimal Alpha (a)',
            ]);

            foreach ($products as $p) {
                $valuation = (float) $p->current_stock * (float) ($p->purchase_price ?? 0);
                fputcsv($handle, [
                    $p->sku,
                    $p->name,
                    $p->category ?? '-',
                    $p->supplier?->name ?? '-',
                    $p->current_stock,
                    $p->unit,
                    $p->purchase_price ?? 0,
                    $valuation,
                    $p->lead_time_days,
                    $p->safety_stock,
                    $p->reorder_point,
                    strtoupper($p->status),
                    $p->optimal_alpha ?? 0.35,
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Calculate detailed SES series, MAPE, and metrics for a product.
     */
    protected function calculateProductForecastDetails(Product $product, float $alpha): array
    {
        $formatSql = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', transaction_date)"
            : "DATE_FORMAT(transaction_date, '%Y-%m')";

        $monthlyUsages = $product->stockMovements()
            ->where('type', 'out')
            ->select(
                DB::raw("{$formatSql} as period_month"),
                DB::raw('SUM(quantity) as total_out')
            )
            ->groupBy('period_month')
            ->orderBy('period_month', 'asc')
            ->get();

        $labels = [];
        $actualSeries = [];
        $forecastSeries = [];
        $mapeList = [];

        $indonesianMonths = [
            '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr',
            '05' => 'Mei', '06' => 'Jun', '07' => 'Jul', '08' => 'Agu',
            '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des',
        ];

        if ($monthlyUsages->isNotEmpty()) {
            foreach ($monthlyUsages as $idx => $row) {
                $parts = explode('-', $row->period_month);
                $yearShort = substr($parts[0], -2);
                $monthAbbr = $indonesianMonths[$parts[1]] ?? $parts[1];
                $labels[] = "{$monthAbbr} {$yearShort}";

                $act = (float) $row->total_out;
                $actualSeries[] = round($act, 1);

                if ($idx === 0) {
                    $fVal = $act;
                    $forecastSeries[] = round($fVal, 1);
                } else {
                    $prevAct = $actualSeries[$idx - 1];
                    $prevF = $forecastSeries[$idx - 1];
                    $fVal = ($alpha * $prevAct) + ((1 - $alpha) * $prevF);
                    $forecastSeries[] = round($fVal, 1);

                    if ($act > 0) {
                        $mapeList[] = (abs($act - $fVal) / $act) * 100;
                    }
                }
            }

            // Next period projection (Ft+1)
            $lastIndex = count($actualSeries) - 1;
            $nextForecastVal = ($alpha * $actualSeries[$lastIndex]) + ((1 - $alpha) * $forecastSeries[$lastIndex]);

            $lastDate = Carbon::createFromFormat('Y-m', $monthlyUsages[$lastIndex]->period_month);
            $nextDate = $lastDate->copy()->addMonth();
            $nextMonthAbbr = $indonesianMonths[$nextDate->format('m')] ?? $nextDate->format('m');
            $nextPeriodLabel = "{$nextMonthAbbr} " . $nextDate->format('y');

            $avgMape = count($mapeList) > 0 ? round(array_sum($mapeList) / count($mapeList), 1) : 0;
        } else {
            $labels = ['Jun 26', 'Jul 26', 'Agu 26', 'Sep 26', 'Okt 26', 'Nov 26'];
            $actualSeries = [0, 0, 0, 0, 0, 0];
            $forecastSeries = [0, 0, 0, 0, 0, 0];
            $nextForecastVal = 0;
            $nextPeriodLabel = 'Des 26';
            $avgMape = 0;
        }

        // Determine MAPE Accuracy Category
        if ($avgMape < 10) {
            $mapeCategory = 'Sangat Akurat';
            $mapeBadgeColor = 'emerald';
        } elseif ($avgMape <= 20) {
            $mapeCategory = 'Baik';
            $mapeBadgeColor = 'blue';
        } elseif ($avgMape <= 50) {
            $mapeCategory = 'Cukup';
            $mapeBadgeColor = 'amber';
        } else {
            $mapeCategory = 'Kurang Akurat';
            $mapeBadgeColor = 'rose';
        }

        // Active ticket in Restock Orders
        $activeRestockOrder = RestockOrder::where('product_id', $product->id)
            ->whereIn('status', ['to_order', 'purchased'])
            ->latest('id')
            ->first();

        return [
            'product' => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'unit' => $product->unit,
                'category' => $product->category,
                'lead_time_days' => $product->lead_time_days,
                'current_stock' => (float) $product->current_stock,
                'safety_stock' => (float) $product->safety_stock,
                'reorder_point' => (float) $product->reorder_point,
                'purchase_price' => (float) $product->purchase_price,
                'status' => $product->status,
                'optimal_alpha' => (float) ($product->optimal_alpha ?? 0.35),
            ],
            'alpha' => $alpha,
            'mape' => $avgMape,
            'mape_category' => $mapeCategory,
            'mape_badge_color' => $mapeBadgeColor,
            'next_period_label' => $nextPeriodLabel,
            'next_forecast_qty' => round($nextForecastVal, 1),
            'chart' => [
                'labels' => $labels,
                'actual' => $actualSeries,
                'forecast' => $forecastSeries,
            ],
            'has_active_order' => (bool) $activeRestockOrder,
            'active_order_status' => $activeRestockOrder?->status,
        ];
    }

    /**
     * Format a RestockOrder model for sneak peek cards.
     */
    protected function formatSneakPeekCard(RestockOrder $order): array
    {
        $product = $order->product;
        $price = (float) ($product?->purchase_price ?? 0);
        $totalEst = (float) $order->qty_order * $price;

        $badgeLabel = match ($order->status) {
            'to_order' => 'Critical • Alert Sent',
            'purchased' => 'Auto-ROP',
            'received' => 'Auto-ROP',
        };

        if ($order->trigger_type === 'manual') {
            $badgeLabel = 'Order Manual';
        }

        return [
            'id' => $order->id,
            'sku' => $product?->sku ?? '-',
            'name' => $product?->name ?? 'Produk',
            'qty' => (float) $order->qty_order,
            'unit' => $product?->unit ?? 'unit',
            'price_est' => $totalEst,
            'status' => $order->status,
            'badge_label' => $badgeLabel,
        ];
    }
}
