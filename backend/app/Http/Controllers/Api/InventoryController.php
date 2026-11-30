<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\InventoryForecastService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function __construct(
        protected InventoryForecastService $forecastService
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $alpha = (float) $request->query('alpha', 0.3);

        $hasRecommendations = Product::whereHas('latestRecommendation')->count() === Product::count();
        if (!$hasRecommendations || $request->boolean('recalculate')) {
            $this->forecastService->calculateAll($alpha);
        }

        $products = Product::with(['latestRecommendation', 'forecasts' => function ($q) {
            $q->orderBy('period_month', 'asc');
        }])->get();

        $summary = [
            'total_products' => $products->count(),
            'critical_count' => $products->filter(fn($p) => $p->latestRecommendation?->status === 'critical')->count(),
            'warning_count' => $products->filter(fn($p) => $p->latestRecommendation?->status === 'warning')->count(),
            'safe_count' => $products->filter(fn($p) => $p->latestRecommendation?->status === 'safe')->count(),
        ];

        return response()->json([
            'status' => 'success',
            'alpha' => $alpha,
            'summary' => $summary,
            'products' => $products,
        ]);
    }

    public function showForecast(Request $request, Product $product): JsonResponse
    {
        $alpha = (float) $request->query('alpha', 0.3);
        $result = $this->forecastService->calculateForProduct($product, $alpha);

        return response()->json([
            'status' => 'success',
            'data' => $result,
        ]);
    }

    public function storeMovement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'type' => 'required|in:in,out',
            'quantity' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
        ]);

        $product = Product::findOrFail($validated['product_id']);

        if ($validated['type'] === 'out' && $product->current_stock < $validated['quantity']) {
            return response()->json([
                'status' => 'error',
                'message' => 'Stok saat ini tidak mencukupi untuk pengeluaran tersebut.',
            ], 422);
        }

        $movement = StockMovement::create($validated);

        if ($validated['type'] === 'in') {
            $product->increment('current_stock', $validated['quantity']);
        } else {
            $product->decrement('current_stock', $validated['quantity']);
        }

        $updatedAnalytics = $this->forecastService->calculateForProduct($product->fresh());

        return response()->json([
            'status' => 'success',
            'message' => 'Transaksi stok berhasil dicatat.',
            'movement' => $movement,
            'analytics' => $updatedAnalytics,
        ], 201);
    }

    /**
     * Preview CSV / Excel upload with smart auto-detect column mapping.
     */
    public function previewImport(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|max:5120',
        ]);

        $file = $request->file('file');
        $parsed = $this->parseCsvData($file, 3);

        if (!$parsed['success']) {
            return response()->json(['message' => $parsed['message']], 422);
        }

        $headers = $parsed['headers'];
        $sampleRows = $parsed['sample_rows'];
        $suggestedMapping = $this->guessColumnMapping($headers);

        return response()->json([
            'status' => 'success',
            'headers' => $headers,
            'sample_rows' => $sampleRows,
            'suggested_mapping' => $suggestedMapping,
        ]);
    }

    /**
     * Process CSV / Excel import with flexible column mapping and auto-cleaning.
     */
    public function importCsv(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|max:5120',
            'replace_existing' => 'nullable',
            'mapping' => 'nullable',
        ]);

        $file = $request->file('file');
        $parsed = $this->parseCsvData($file);

        if (!$parsed['success']) {
            return response()->json(['message' => $parsed['message']], 422);
        }

        $headers = $parsed['headers'];
        $rows = $parsed['rows'];

        if (empty($rows)) {
            return response()->json(['message' => 'Tidak ada baris data yang terbaca dari berkas.'], 422);
        }

        // Determine Mapping: if not provided or empty, use smart auto-detect
        $mapping = [];
        if ($request->filled('mapping')) {
            $rawMapping = $request->input('mapping');
            $mapping = is_array($rawMapping) ? $rawMapping : json_decode($rawMapping, true);
        }

        if (empty($mapping)) {
            $mapping = $this->guessColumnMapping($headers);
        }

        // Ensure required fields ('name' and 'qty_out') are mapped to existing headers
        $nameCol = $mapping['name'] ?? null;
        $qtyOutCol = $mapping['qty_out'] ?? null;

        if (!$nameCol || !in_array($nameCol, $headers)) {
            return response()->json([
                'status' => 'error',
                'message' => "Kolom wajib 'Nama Bahan Baku' belum dipetakan.",
            ], 422);
        }

        if (!$qtyOutCol || !in_array($qtyOutCol, $headers)) {
            return response()->json([
                'status' => 'error',
                'message' => "Kolom wajib 'Pemakaian / Qty Out' belum dipetakan.",
            ], 422);
        }

        $skuCol = $mapping['sku'] ?? null;
        $unitCol = $mapping['unit'] ?? null;
        $stockCol = $mapping['current_stock'] ?? null;
        $leadTimeCol = $mapping['lead_time_days'] ?? null;
        $priceCol = $mapping['purchase_price'] ?? null;
        $periodCol = $mapping['period_month'] ?? null;

        // Truncate existing data if replace_existing is selected
        if ($request->boolean('replace_existing', true)) {
            $driver = DB::getDriverName();
            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = OFF;');
            } else {
                DB::statement('SET FOREIGN_KEY_CHECKS=0;');
            }

            \App\Models\RestockRecommendation::truncate();
            \App\Models\Forecast::truncate();
            \App\Models\StockMovement::truncate();
            \App\Models\RestockOrder::truncate();
            Product::truncate();

            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON;');
            } else {
                DB::statement('SET FOREIGN_KEY_CHECKS=1;');
            }
        }

        $importedRowCount = 0;
        $affectedProducts = [];

        DB::beginTransaction();
        try {
            $index = 1;
            foreach ($rows as $row) {
                $name = trim((string) ($row[$nameCol] ?? ''));
                if ($name === '') {
                    continue;
                }

                $qtyOut = self::cleanNumber($row[$qtyOutCol] ?? 0, 0);

                // SKU: Use mapped column or auto-generate
                $sku = $skuCol && isset($row[$skuCol]) ? trim((string) $row[$skuCol]) : '';
                if ($sku === '') {
                    $existingProd = Product::where('name', $name)->first();
                    if ($existingProd) {
                        $sku = $existingProd->sku;
                    } else {
                        $sku = self::generateUniqueSku($name, $index);
                    }
                }

                // Unit: default 'pcs'
                $unit = $unitCol && isset($row[$unitCol]) && trim((string) $row[$unitCol]) !== ''
                    ? trim((string) $row[$unitCol])
                    : 'pcs';

                // Current stock: default 0
                $currentStock = $stockCol && isset($row[$stockCol])
                    ? self::cleanNumber($row[$stockCol], 0)
                    : 0.0;

                // Lead time: default 3
                $leadTime = $leadTimeCol && isset($row[$leadTimeCol])
                    ? (int) self::cleanNumber($row[$leadTimeCol], 3)
                    : 3;
                if ($leadTime <= 0) {
                    $leadTime = 3;
                }

                // Purchase price: default 0
                $purchasePrice = $priceCol && isset($row[$priceCol])
                    ? self::cleanNumber($row[$priceCol], 0)
                    : 0.0;

                // Period month: default current month
                $periodMonth = $periodCol && isset($row[$periodCol])
                    ? self::cleanPeriodMonth($row[$periodCol])
                    : date('Y-m');

                // 1. Simpan atau perbarui master produk
                $product = Product::where('sku', $sku)->first();
                if (!$product) {
                    $product = Product::create([
                        'sku' => $sku,
                        'name' => $name,
                        'unit' => $unit,
                        'current_stock' => $currentStock,
                        'lead_time_days' => $leadTime,
                        'purchase_price' => $purchasePrice,
                    ]);
                } else {
                    $updateData = [
                        'name' => $name,
                        'unit' => $unit,
                    ];
                    if ($stockCol && isset($row[$stockCol]) && $currentStock > 0) {
                        $updateData['current_stock'] = $currentStock;
                    }
                    if ($leadTimeCol && isset($row[$leadTimeCol]) && $leadTime > 0) {
                        $updateData['lead_time_days'] = $leadTime;
                    }
                    if ($priceCol && isset($row[$priceCol]) && $purchasePrice > 0) {
                        $updateData['purchase_price'] = $purchasePrice;
                    }
                    $product->update($updateData);
                }

                // 2. Simpan riwayat pemakaian bulanan
                $transactionDate = $periodMonth . '-15';

                StockMovement::updateOrCreate(
                    [
                        'product_id' => $product->id,
                        'type' => 'out',
                        'transaction_date' => $transactionDate,
                    ],
                    [
                        'quantity' => $qtyOut,
                        'source' => 'csv_import',
                        'notes' => 'Import data pemakaian periode ' . $periodMonth,
                    ]
                );

                $affectedProducts[$product->id] = $product;
                $importedRowCount++;
                $index++;
            }

            // 3. Jalankan kalkulasi SES, Safety Stock, ROP, dan status persediaan untuk seluruh produk terkait
            foreach ($affectedProducts as $product) {
                $product->refresh();
                $this->forecastService->calculateForProduct($product);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Import data inventaris berhasil & seluruh peramalan stok telah diperbarui.',
            'total_rows_imported' => $importedRowCount,
            'total_products' => Product::count(),
        ]);
    }

    /**
     * Parse CSV file with auto delimiter detection and encoding cleanup.
     */
    private function parseCsvData(UploadedFile $file, ?int $limitRows = null): array
    {
        $path = $file->getRealPath();
        $handle = fopen($path, 'r');
        if (!$handle) {
            return ['success' => false, 'message' => 'Tidak dapat membuka berkas yang diunggah.'];
        }

        // Auto-detect delimiter (, ; \t |)
        $firstLine = fgets($handle);
        if (!$firstLine) {
            fclose($handle);
            return ['success' => false, 'message' => 'Berkas CSV kosong.'];
        }

        $delimiters = [',', ';', "\t", '|'];
        $delimiter = ',';
        $maxCount = 0;
        foreach ($delimiters as $delim) {
            $count = substr_count($firstLine, $delim);
            if ($count > $maxCount) {
                $maxCount = $count;
                $delimiter = $delim;
            }
        }

        rewind($handle);
        $headerRaw = fgetcsv($handle, 0, $delimiter);
        if (!$headerRaw || empty(array_filter($headerRaw))) {
            fclose($handle);
            return ['success' => false, 'message' => 'Baris judul (header) berkas CSV tidak valid.'];
        }

        // Clean UTF-8 BOM and whitespace from headers
        $headers = array_map(function ($col) {
            return trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $col));
        }, $headerRaw);

        $rows = [];
        $sampleRows = [];

        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            // Skip empty rows
            if (empty(array_filter($data))) {
                continue;
            }

            $rowAssoc = [];
            foreach ($headers as $i => $h) {
                $rowAssoc[$h] = isset($data[$i]) ? trim((string) $data[$i]) : '';
            }

            if ($limitRows !== null) {
                $sampleRows[] = $rowAssoc;
                if (count($sampleRows) >= $limitRows) {
                    break;
                }
            } else {
                $rows[] = $rowAssoc;
            }
        }
        fclose($handle);

        return [
            'success' => true,
            'delimiter' => $delimiter,
            'headers' => $headers,
            'sample_rows' => $sampleRows,
            'rows' => $rows,
        ];
    }

    /**
     * Guess mapping of CSV headers to SweetBrew fields using case-insensitive fuzzy matching.
     */
    private function guessColumnMapping(array $headers): array
    {
        $synonyms = [
            'name' => [
                'name',
                'nama',
                'nama bahan',
                'nama barang',
                'produk',
                'item',
                'bahan baku',
                'nama_bahan',
                'nama_barang',
                'bahan_baku',
                'product_name',
                'item_name',
                'nama produk',
                'product'
            ],
            'qty_out' => [
                'qty_out',
                'keluar',
                'pemakaian',
                'terjual',
                'usage',
                'pemakaian/hari',
                'jumlah keluar',
                'qty keluar',
                'qty_keluar',
                'out',
                'jumlah',
                'quantity_out',
                'pemakaian harian',
                'total keluar',
                'qty'
            ],
            'period_month' => [
                'period_month',
                'bulan',
                'periode',
                'tanggal',
                'date',
                'month',
                'period',
                'tgl',
                'waktu',
                'periode bulan',
                'tahun bulan'
            ],
            'current_stock' => [
                'current_stock',
                'stok',
                'stok saat ini',
                'sisa',
                'saldo',
                'stock',
                'stok_saat_ini',
                'sisa stok',
                'saldo stok',
                'stock saat ini'
            ],
            'sku' => [
                'sku',
                'kode',
                'kode barang',
                'kode bahan',
                'id',
                'kode_barang',
                'kode_bahan',
                'item code',
                'product code',
                'kode produk'
            ],
            'unit' => [
                'unit',
                'satuan',
                'uom',
                'satuan barang',
                'satuan bahan'
            ],
            'lead_time_days' => [
                'lead_time_days',
                'lead time',
                'waktu kirim',
                'lt',
                'leadtime',
                'lead_time',
                'hari kirim',
                'estimasi kirim',
                'lead time (hari)',
                'lead_time_day'
            ],
            'purchase_price' => [
                'purchase_price',
                'harga',
                'harga beli',
                'price',
                'harga_beli',
                'harga satuan',
                'cost',
                'buy price',
                'harga beli satuan',
                'harga beli satuan (rp)'
            ],
        ];

        $mapping = [
            'name' => '',
            'qty_out' => '',
            'period_month' => '',
            'current_stock' => '',
            'sku' => '',
            'unit' => '',
            'lead_time_days' => '',
            'purchase_price' => '',
        ];

        $usedHeaders = [];

        // Normalize each header for comparison
        $cleanHeaders = [];
        foreach ($headers as $h) {
            $cleanHeaders[$h] = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $h)));
        }

        // 1st pass: Exact synonym match
        foreach ($synonyms as $field => $synonymList) {
            foreach ($synonymList as $syn) {
                $cleanSyn = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $syn)));
                foreach ($cleanHeaders as $originalHeader => $cleanedHeader) {
                    if (in_array($originalHeader, $usedHeaders, true)) {
                        continue;
                    }
                    if ($cleanedHeader === $cleanSyn) {
                        $mapping[$field] = $originalHeader;
                        $usedHeaders[] = $originalHeader;
                        break 2;
                    }
                }
            }
        }

        // 2nd pass: Substring match for unmapped fields
        foreach ($synonyms as $field => $synonymList) {
            if ($mapping[$field] !== '') {
                continue;
            }
            foreach ($synonymList as $syn) {
                $cleanSyn = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $syn)));
                if (strlen($cleanSyn) < 3) {
                    continue;
                }
                foreach ($cleanHeaders as $originalHeader => $cleanedHeader) {
                    if (in_array($originalHeader, $usedHeaders, true)) {
                        continue;
                    }
                    if (str_contains($cleanedHeader, $cleanSyn) || str_contains($cleanSyn, $cleanedHeader)) {
                        $mapping[$field] = $originalHeader;
                        $usedHeaders[] = $originalHeader;
                        break 2;
                    }
                }
            }
        }

        return $mapping;
    }

    /**
     * Clean and normalize dirty numeric strings.
     */
    public static function cleanNumber(mixed $val, float $default = 0.0): float
    {
        if ($val === null || $val === '') {
            return $default;
        }
        if (is_numeric($val)) {
            return (float) $val;
        }

        $str = (string) $val;
        // Strip common prefixes/suffixes like "Rp", "Rp.", units, spaces
        $str = preg_replace('/[^\d.,-]/', '', $str);
        if ($str === '' || $str === '-') {
            return $default;
        }

        // Handle both dot and comma
        if (str_contains($str, '.') && str_contains($str, ',')) {
            if (strrpos($str, ',') > strrpos($str, '.')) {
                // Indonesian/European style: 1.000,50 -> 1000.50
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            } else {
                // US style: 1,000.50 -> 1000.50
                $str = str_replace(',', '', $str);
            }
        } elseif (str_contains($str, ',')) {
            // Check if comma is thousand separator (e.g. 195,000)
            if (preg_match('/^\d+,\d{3}$/', $str)) {
                $str = str_replace(',', '', $str);
            } else {
                $str = str_replace(',', '.', $str);
            }
        } elseif (str_contains($str, '.')) {
            // Check if dot is thousand separator (e.g. 195.000 or 1.532.052)
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $str)) {
                $str = str_replace('.', '', $str);
            }
        }

        return is_numeric($str) ? (float) $str : $default;
    }

    /**
     * Clean and normalize period / date strings to YYYY-MM.
     */
    public static function cleanPeriodMonth(mixed $val): string
    {
        if (empty($val)) {
            return date('Y-m');
        }

        $val = trim((string) $val);

        // YYYY-MM format
        if (preg_match('/^(\d{4})-(\d{2})/', $val, $m)) {
            return "{$m[1]}-{$m[2]}";
        }

        // DD/MM/YYYY or DD-MM-YYYY
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/', $val, $m)) {
            $month = str_pad($m[2], 2, '0', STR_PAD_LEFT);
            return "{$m[3]}-{$month}";
        }

        // Carbon parse
        try {
            $parsed = Carbon::parse($val);
            return $parsed->format('Y-m');
        } catch (\Throwable) {
            // Indonesian month names fallback
            $idMonths = [
                'januari' => '01',
                'jan' => '01',
                'februari' => '02',
                'feb' => '02',
                'maret' => '03',
                'mar' => '03',
                'april' => '04',
                'apr' => '04',
                'mei' => '05',
                'juni' => '06',
                'jun' => '06',
                'juli' => '07',
                'jul' => '07',
                'agustus' => '08',
                'agu' => '08',
                'agt' => '08',
                'september' => '09',
                'sep' => '09',
                'oktober' => '10',
                'okt' => '10',
                'november' => '11',
                'nov' => '11',
                'desember' => '12',
                'des' => '12',
            ];
            $lower = strtolower($val);
            foreach ($idMonths as $mName => $mNum) {
                if (str_contains($lower, $mName)) {
                    if (preg_match('/\b(20\d{2})\b/', $lower, $ym)) {
                        return "{$ym[1]}-{$mNum}";
                    }
                    return date('Y') . "-{$mNum}";
                }
            }
            return date('Y-m');
        }
    }

    /**
     * Auto-generate a unique SKU based on product name.
     */
    public static function generateUniqueSku(string $name, int $index): string
    {
        $words = preg_split('/\s+/', trim($name));
        $prefix = '';
        foreach (array_slice($words, 0, 2) as $w) {
            $clean = preg_replace('/[^A-Za-z0-9]/', '', $w);
            if ($clean !== '') {
                $prefix .= strtoupper(substr($clean, 0, 3));
            }
        }
        if ($prefix === '') {
            $prefix = 'ITEM';
        }

        $base = 'SB-' . $prefix . '-' . str_pad((string) $index, 3, '0', STR_PAD_LEFT);
        $sku = $base;
        $counter = 1;

        while (Product::where('sku', $sku)->exists()) {
            $sku = $base . '-' . $counter;
            $counter++;
        }

        return $sku;
    }
}
