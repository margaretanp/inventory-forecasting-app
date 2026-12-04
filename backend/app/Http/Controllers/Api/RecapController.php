<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecapController extends Controller
{
    private const INDONESIAN_MONTHS_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    private const INDONESIAN_MONTHS_FULL = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /**
     * Get weekly recap summary, week-by-week list, and product breakdown.
     */
    public function weekly(Request $request): JsonResponse
    {
        $data = $this->buildWeeklyRecapData($request);

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    /**
     * Export weekly recap as downloadable CSV.
     */
    public function exportWeekly(Request $request): StreamedResponse
    {
        $data = $this->buildWeeklyRecapData($request);
        $weeklyList = $data['weekly_list'] ?? [];
        $monthFilter = $data['filters']['month'] ?? null;
        $suffix = $monthFilter ? str_replace('-', '', $monthFilter) : '4Minggu';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="SweetBrew_Rekap_Mingguan_' . $suffix . '_' . date('Ymd_His') . '.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($weeklyList) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM for Excel compatibility
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                'Minggu',
                'Rentang Tanggal',
                'SKU',
                'Nama Bahan Baku',
                'Kategori',
                'Satuan',
                'Qty Masuk',
                'Qty Terpakai (Keluar)',
                'Stok Saat Ini',
                'Harga Beli Satuan (Rp)',
                'Nilai Pembelian (Rp)',
                'Estimasi Biaya Pemakaian (Rp)',
                'Jumlah Transaksi',
            ]);

            foreach ($weeklyList as $week) {
                $dateRange = $week['start_date'] . ' s/d ' . $week['end_date'];

                if (empty($week['items'])) {
                    fputcsv($handle, [
                        $week['label'],
                        $dateRange,
                        '-',
                        'Tidak ada mutasi stok',
                        '-',
                        '-',
                        0,
                        0,
                        0,
                        0,
                        0,
                        0,
                        0,
                    ]);
                    continue;
                }

                foreach ($week['items'] as $item) {
                    fputcsv($handle, [
                        $week['label'],
                        $dateRange,
                        $item['sku'],
                        $item['name'],
                        $item['category'] ?? '-',
                        $item['unit'],
                        $item['total_in'],
                        $item['total_out'],
                        $item['current_stock'],
                        $item['purchase_price'],
                        round($item['in_value'], 2),
                        round($item['out_value'], 2),
                        $item['transaction_count'],
                    ]);
                }
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Build complete weekly recap payload for API and CSV export.
     */
    protected function buildWeeklyRecapData(Request $request): array
    {
        $productId = $request->filled('product_id') ? (int) $request->query('product_id') : null;
        $requestedWeek = $request->filled('week') ? trim((string) $request->query('week')) : null;
        $weeksCount = max(1, min(12, (int) $request->query('weeks', 4)));

        // Determine mode: specific month (YYYY-MM, default current month if omitted) vs trailing N weeks when month=''
        $hasMonthParam = $request->query->has('month');
        $rawMonth = $request->query('month');

        if (!$hasMonthParam && $request->query->has('weeks')) {
            $month = null;
        } elseif (!$hasMonthParam) {
            $month = Carbon::now()->format('Y-m');
        } elseif ($rawMonth === null || trim((string) $rawMonth) === '') {
            $month = null;
        } else {
            $month = trim((string) $rawMonth);
        }

        // Validate month format cleanly (fallback to current month if malformed)
        $mode = 'weeks';
        $monthStart = null;
        $monthEnd = null;
        if ($month !== null && preg_match('/^\d{4}-\d{2}$/', $month)) {
            try {
                $monthStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
                $monthEnd = $monthStart->copy()->endOfMonth();
                $mode = 'month';
            } catch (\Throwable $e) {
                $month = null;
            }
        } else {
            $month = null;
        }

        if ($mode === 'month') {
            $weekBuckets = $this->buildMonthWeekBuckets($monthStart, $monthEnd);
            $queryStart = $monthStart->copy();
            $queryEnd = $monthEnd->copy();
            $periodLabel = self::INDONESIAN_MONTHS_FULL[(int) $monthStart->month] . ' ' . $monthStart->year;
        } else {
            $weekBuckets = $this->buildTrailingWeekBuckets($weeksCount);
            $queryStart = Carbon::parse($weekBuckets[0]['start_date'])->startOfDay();
            $queryEnd = Carbon::parse($weekBuckets[count($weekBuckets) - 1]['end_date'])->endOfDay();
            $periodLabel = $weeksCount . ' Minggu Terakhir';
        }

        // Fetch movements within the active period
        $movementsQuery = StockMovement::with(['product'])
            ->whereBetween('transaction_date', [$queryStart->toDateString(), $queryEnd->toDateString()])
            ->orderBy('transaction_date', 'asc')
            ->orderBy('id', 'asc');

        if ($productId) {
            $movementsQuery->where('product_id', $productId);
        }

        $movements = $movementsQuery->get();

        // Group movements into Monday-Sunday week buckets
        $groupedByWeek = [];
        foreach ($movements as $movement) {
            $txDate = Carbon::parse($movement->transaction_date);
            $weekStartKey = $txDate->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $groupedByWeek[$weekStartKey][] = $movement;
        }

        $weeklyList = [];
        foreach ($weekBuckets as $bucket) {
            $weekKey = $bucket['week_key'];
            $weekMovements = collect($groupedByWeek[$weekKey] ?? []);
            $compiled = $this->compileWeekBucket($bucket, $weekMovements);
            $weeklyList[] = $compiled;
        }

        // Determine focus/selected week:
        // 1) explicit ?week=YYYY-MM-DD if present in list
        // 2) current week if in list and has data
        // 3) latest week in list that has transactions
        // 4) current week if in list, else latest week in list
        $selectedWeekKey = null;
        $bucketKeys = array_column($weeklyList, 'week_key');

        if ($requestedWeek && in_array($requestedWeek, $bucketKeys, true)) {
            $selectedWeekKey = $requestedWeek;
        } else {
            $currentWeekKey = Carbon::now()->startOfWeek(Carbon::MONDAY)->toDateString();
            $weeksWithActivity = array_values(array_filter($weeklyList, fn (array $w) => $w['transaction_count'] > 0));

            $currentWeekObj = collect($weeklyList)->firstWhere('week_key', $currentWeekKey);
            if ($currentWeekObj && $currentWeekObj['transaction_count'] > 0) {
                $selectedWeekKey = $currentWeekKey;
            } elseif (!empty($weeksWithActivity)) {
                $selectedWeekKey = $weeksWithActivity[count($weeksWithActivity) - 1]['week_key'];
            } elseif ($currentWeekObj) {
                $selectedWeekKey = $currentWeekKey;
            } elseif (!empty($weeklyList)) {
                $selectedWeekKey = $weeklyList[count($weeklyList) - 1]['week_key'];
            }
        }

        $selectedWeekData = collect($weeklyList)->firstWhere('week_key', $selectedWeekKey);

        // Calculate previous week comparison for summary KPI
        $summary = $this->buildSummary($selectedWeekData, $weeklyList, $productId);

        // Product breakdown for the selected week
        $productBreakdown = $selectedWeekData['items'] ?? [];

        return [
            'filters' => [
                'mode' => $mode,
                'month' => $month,
                'weeks' => $weeksCount,
                'product_id' => $productId,
                'selected_week' => $selectedWeekKey,
                'period_label' => $periodLabel,
            ],
            'summary' => $summary,
            'weekly_list' => $weeklyList,
            'product_breakdown' => $productBreakdown,
        ];
    }

    /**
     * Build Monday-Sunday week buckets covering a specific calendar month.
     */
    protected function buildMonthWeekBuckets(Carbon $monthStart, Carbon $monthEnd): array
    {
        $cursor = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
        $lastMonday = $monthEnd->copy()->startOfWeek(Carbon::MONDAY);

        $buckets = [];
        $index = 1;

        while ($cursor->lte($lastMonday)) {
            $weekStart = $cursor->copy();
            $weekEnd = $cursor->copy()->endOfWeek(Carbon::SUNDAY);

            $buckets[] = [
                'week_key' => $weekStart->toDateString(),
                'week_number' => $index,
                'label' => 'Minggu ' . $index,
                'date_range_label' => $this->formatDateRangeShort($weekStart, $weekEnd),
                'start_date' => $weekStart->toDateString(),
                'end_date' => $weekEnd->toDateString(),
            ];

            $cursor->addWeek();
            $index++;
        }

        return $buckets;
    }

    /**
     * Build the last N Monday-Sunday weeks ending on the current week.
     */
    protected function buildTrailingWeekBuckets(int $weeksCount): array
    {
        $currentMonday = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $startMonday = $currentMonday->copy()->subWeeks($weeksCount - 1);

        $buckets = [];
        for ($i = 0; $i < $weeksCount; $i++) {
            $weekStart = $startMonday->copy()->addWeeks($i);
            $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
            $weekNum = $i + 1;

            $buckets[] = [
                'week_key' => $weekStart->toDateString(),
                'week_number' => $weekNum,
                'label' => 'Minggu ' . $weekNum,
                'date_range_label' => $this->formatDateRangeShort($weekStart, $weekEnd),
                'start_date' => $weekStart->toDateString(),
                'end_date' => $weekEnd->toDateString(),
            ];
        }

        return $buckets;
    }

    /**
     * Aggregate metrics and product items for a single Monday-Sunday bucket.
     */
    protected function compileWeekBucket(array $bucket, Collection $movements): array
    {
        $totalOutQty = 0.0;
        $totalInQty = 0.0;
        $totalOutValue = 0.0;
        $totalInValue = 0.0;
        $outTxCount = 0;
        $inTxCount = 0;

        $itemsMap = [];

        foreach ($movements as $movement) {
            $product = $movement->product;
            if (!$product) {
                continue;
            }

            $pid = $product->id;
            $qty = (float) $movement->quantity;
            $unitPrice = (float) ($product->purchase_price ?? 0);
            $value = $qty * $unitPrice;

            if (!isset($itemsMap[$pid])) {
                $itemsMap[$pid] = [
                    'product_id' => $pid,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'category' => $product->category,
                    'unit' => $product->unit,
                    'current_stock' => (float) $product->current_stock,
                    'purchase_price' => $unitPrice,
                    'total_in' => 0.0,
                    'total_out' => 0.0,
                    'in_value' => 0.0,
                    'out_value' => 0.0,
                    'transaction_count' => 0,
                ];
            }

            $itemsMap[$pid]['transaction_count'] += 1;

            if ($movement->type === 'out') {
                $totalOutQty += $qty;
                $totalOutValue += $value;
                $outTxCount += 1;

                $itemsMap[$pid]['total_out'] += $qty;
                $itemsMap[$pid]['out_value'] += $value;
            } else {
                $totalInQty += $qty;
                $totalInValue += $value;
                $inTxCount += 1;

                $itemsMap[$pid]['total_in'] += $qty;
                $itemsMap[$pid]['in_value'] += $value;
            }
        }

        $items = array_values(array_map(function (array $item) {
            $item['total_in'] = round($item['total_in'], 2);
            $item['total_out'] = round($item['total_out'], 2);
            $item['in_value'] = round($item['in_value'], 2);
            $item['out_value'] = round($item['out_value'], 2);
            return $item;
        }, $itemsMap));

        // Sort items by highest usage cost (out_value), then total_out, then total_in
        usort($items, function (array $a, array $b) {
            if ($b['out_value'] !== $a['out_value']) {
                return $b['out_value'] <=> $a['out_value'];
            }
            if ($b['total_out'] !== $a['total_out']) {
                return $b['total_out'] <=> $a['total_out'];
            }
            return $b['total_in'] <=> $a['total_in'];
        });

        $usedItems = array_values(array_filter($items, fn (array $item) => $item['total_out'] > 0));
        $topItem = $usedItems[0] ?? null;

        return array_merge($bucket, [
            'total_out_qty' => round($totalOutQty, 2),
            'total_in_qty' => round($totalInQty, 2),
            'total_out_value' => round($totalOutValue, 2),
            'total_in_value' => round($totalInValue, 2),
            'transaction_count' => $movements->count(),
            'out_transaction_count' => $outTxCount,
            'in_transaction_count' => $inTxCount,
            'used_products_count' => count($usedItems),
            'top_product' => $topItem ? [
                'product_id' => $topItem['product_id'],
                'name' => $topItem['name'],
                'sku' => $topItem['sku'],
                'unit' => $topItem['unit'],
                'total_out' => $topItem['total_out'],
                'out_value' => $topItem['out_value'],
            ] : null,
            'items' => $items,
        ]);
    }

    /**
     * Build KPI summary for the focused week including previous-week comparison.
     */
    protected function buildSummary(?array $selectedWeekData, array $weeklyList, ?int $productId): array
    {
        $currentOutValue = (float) ($selectedWeekData['total_out_value'] ?? 0);
        $currentInValue = (float) ($selectedWeekData['total_in_value'] ?? 0);
        $currentOutQty = (float) ($selectedWeekData['total_out_qty'] ?? 0);
        $currentInQty = (float) ($selectedWeekData['total_in_qty'] ?? 0);

        $previousOutValue = 0.0;
        if ($selectedWeekData) {
            $prevMonday = Carbon::parse($selectedWeekData['week_key'])->subWeek();
            $prevSunday = $prevMonday->copy()->endOfWeek(Carbon::SUNDAY);

            // Reuse value from weeklyList when available for exact table consistency, otherwise query DB
            $prevInList = collect($weeklyList)->firstWhere('week_key', $prevMonday->toDateString());
            if ($prevInList) {
                $previousOutValue = (float) $prevInList['total_out_value'];
            } else {
                $prevQuery = StockMovement::with(['product'])
                    ->where('type', 'out')
                    ->whereBetween('transaction_date', [$prevMonday->toDateString(), $prevSunday->toDateString()]);

                if ($productId) {
                    $prevQuery->where('product_id', $productId);
                }

                $previousOutValue = (float) $prevQuery->get()->sum(function (StockMovement $m) {
                    return (float) $m->quantity * (float) ($m->product?->purchase_price ?? 0);
                });
            }
        }

        $changePercent = 0.0;
        $hasPreviousBaseline = $previousOutValue > 0;
        if ($previousOutValue > 0) {
            $changePercent = round((($currentOutValue - $previousOutValue) / $previousOutValue) * 100, 1);
        } elseif ($currentOutValue > 0) {
            $changePercent = 100.0;
        }

        $periodTotalOutValue = round(array_sum(array_column($weeklyList, 'total_out_value')), 2);
        $periodTotalInValue = round(array_sum(array_column($weeklyList, 'total_in_value')), 2);

        return [
            'focus_week_key' => $selectedWeekData['week_key'] ?? null,
            'focus_week_label' => $selectedWeekData['label'] ?? '-',
            'focus_date_range' => $selectedWeekData['date_range_label'] ?? '-',
            'total_usage_value' => round($currentOutValue, 2),
            'total_usage_qty' => round($currentOutQty, 2),
            'previous_usage_value' => round($previousOutValue, 2),
            'usage_change_percent' => $changePercent,
            'has_previous_baseline' => $hasPreviousBaseline,
            'total_purchase_value' => round($currentInValue, 2),
            'total_purchase_qty' => round($currentInQty, 2),
            'in_transaction_count' => (int) ($selectedWeekData['in_transaction_count'] ?? 0),
            'out_transaction_count' => (int) ($selectedWeekData['out_transaction_count'] ?? 0),
            'top_used_product' => $selectedWeekData['top_product'] ?? null,
            'period_total_usage_value' => $periodTotalOutValue,
            'period_total_purchase_value' => $periodTotalInValue,
        ];
    }

    /**
     * Format date range concisely in Indonesian (e.g. "30 Nov - 6 Des").
     */
    protected function formatDateRangeShort(Carbon $start, Carbon $end): string
    {
        $startMonth = self::INDONESIAN_MONTHS_SHORT[(int) $start->month];
        $endMonth = self::INDONESIAN_MONTHS_SHORT[(int) $end->month];

        if ($start->month === $end->month && $start->year === $end->year) {
            return $start->day . ' - ' . $end->day . ' ' . $endMonth;
        }

        return $start->day . ' ' . $startMonth . ' - ' . $end->day . ' ' . $endMonth;
    }
}
