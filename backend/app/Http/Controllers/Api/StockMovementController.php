<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\InventoryForecastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockMovementController extends Controller
{
    public function __construct(
        protected InventoryForecastService $forecastService
    ) {}

    /**
     * Display a listing of stock movements with filters and pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $query = StockMovement::with(['product', 'supplier'])
            ->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc');

        // Filter search (product name, sku, or notes)
        if ($request->filled('search')) {
            $search = trim($request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->whereHas('product', function ($pQuery) use ($search) {
                    $pQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                })->orWhere('notes', 'like', "%{$search}%");
            });
        }

        // Filter by movement type ('in' or 'out')
        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }

        // Filter by product_id
        if ($request->filled('product_id')) {
            $query->where('product_id', $request->query('product_id'));
        }

        // Filter by date range
        if ($request->filled('start_date')) {
            $query->whereDate('transaction_date', '>=', $request->query('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->whereDate('transaction_date', '<=', $request->query('end_date'));
        }

        $perPage = $request->integer('per_page', 10);
        $movements = $query->paginate($perPage);

        return response()->json($movements);
    }

    /**
     * Store a newly created stock movement in storage and update product stock & status.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'type' => ['required', 'in:in,out'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'transaction_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', 'in:manual,kanban_sync,csv_import'],
        ]);

        $validated['source'] = $validated['source'] ?? 'manual';
        $quantity = (float) $validated['quantity'];

        try {
            $result = DB::transaction(function () use ($validated, $quantity) {
                // Lock product row for safe concurrent stock calculation
                $product = Product::lockForUpdate()->findOrFail($validated['product_id']);

                if ($validated['type'] === 'out') {
                    if ($product->current_stock < $quantity) {
                        throw ValidationException::withMessages([
                            'quantity' => [
                                "Stok saat ini tidak mencukupi untuk pengeluaran tersebut. Stok tersedia: {$product->current_stock} {$product->unit}."
                            ],
                        ]);
                    }
                    $newStock = (float) $product->current_stock - $quantity;
                } else {
                    $newStock = (float) $product->current_stock + $quantity;
                }

                // Update product status according to safety stock and reorder point thresholds
                if ($newStock <= $product->safety_stock) {
                    $newStatus = 'critical';
                } elseif ($newStock <= $product->reorder_point) {
                    $newStatus = 'warning';
                } else {
                    $newStatus = 'safe';
                }

                $product->update([
                    'current_stock' => $newStock,
                    'status' => $newStatus,
                ]);

                // Create stock movement record
                $movement = StockMovement::create($validated);

                // Update forecasting metrics & recommendation
                $this->forecastService->calculateForProduct($product->fresh());

                return [
                    'movement' => $movement->load('product'),
                    'product' => $product->fresh(),
                ];
            });

            return response()->json([
                'status' => 'success',
                'message' => 'Mutasi stok berhasil dicatat dan persediaan telah diperbarui.',
                'data' => $result['movement'],
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        }
    }
}
