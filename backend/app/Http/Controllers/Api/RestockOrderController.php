<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\RestockOrder;
use App\Models\StockMovement;
use App\Services\InventoryForecastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RestockOrderController extends Controller
{
    public function __construct(
        protected InventoryForecastService $forecastService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $query = RestockOrder::with(['product.supplier', 'supplier'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        // Optional filter by status ('to_order', 'purchased', 'received')
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        // Optional filter by search (product name, sku, or supplier name)
        if ($request->filled('search')) {
            $search = trim($request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->whereHas('product', function ($pQuery) use ($search) {
                    $pQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                })->orWhereHas('supplier', function ($sQuery) use ($search) {
                    $sQuery->where('name', 'like', "%{$search}%");
                });
            });
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->query('supplier_id'));
        }

        $orders = $query->get();

        return response()->json([
            'status' => 'success',
            'data' => $orders,
        ]);
    }

    /**
     * Store a newly created restock order in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'qty_order' => ['nullable', 'numeric', 'gt:0'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'status' => ['nullable', Rule::in(['to_order', 'purchased', 'received'])],
            'trigger_type' => ['nullable', Rule::in(['auto', 'manual'])],
        ]);

        $product = Product::findOrFail($validated['product_id']);

        $qtyOrder = $validated['qty_order'] ?? $validated['quantity'] ?? null;
        if (! $qtyOrder || $qtyOrder <= 0) {
            throw ValidationException::withMessages([
                'qty_order' => ['Jumlah pesanan restock harus lebih besar dari 0.'],
            ]);
        }

        $supplierId = $validated['supplier_id'] ?? $product->supplier_id;
        $status = $validated['status'] ?? 'to_order';
        $triggerType = $validated['trigger_type'] ?? 'manual';

        // If created directly as 'received', execute stock reception automation
        if ($status === 'received') {
            $order = DB::transaction(function () use ($product, $supplierId, $qtyOrder, $triggerType) {
                $lockedProduct = Product::lockForUpdate()->findOrFail($product->id);

                $createdOrder = RestockOrder::create([
                    'product_id' => $lockedProduct->id,
                    'supplier_id' => $supplierId,
                    'qty_order' => (float) $qtyOrder,
                    'status' => 'received',
                    'trigger_type' => $triggerType,
                    'is_synced' => true,
                    'synced_at' => now(),
                ]);

                // Create stock movement
                StockMovement::create([
                    'product_id' => $lockedProduct->id,
                    'supplier_id' => $supplierId,
                    'type' => 'in',
                    'source' => 'kanban_sync',
                    'quantity' => (float) $qtyOrder,
                    'transaction_date' => now()->toDateString(),
                    'notes' => "Penerimaan pesanan restock #{$createdOrder->id} ({$qtyOrder} {$lockedProduct->unit})",
                ]);

                // Update product stock and status
                $newStock = (float) $lockedProduct->current_stock + (float) $qtyOrder;
                if ($newStock <= $lockedProduct->safety_stock) {
                    $newStatus = 'critical';
                } elseif ($newStock <= $lockedProduct->reorder_point) {
                    $newStatus = 'warning';
                } else {
                    $newStatus = 'safe';
                }

                $lockedProduct->update([
                    'current_stock' => $newStock,
                    'status' => $newStatus,
                ]);

                $this->forecastService->calculateForProduct($lockedProduct->fresh());

                return $createdOrder;
            });

            return response()->json([
                'status' => 'success',
                'message' => 'Pesanan restock berhasil dibuat dan stok langsung ditambahkan ke gudang.',
                'data' => $order->load(['product.supplier', 'supplier']),
            ], 201);
        }

        $order = RestockOrder::create([
            'product_id' => $product->id,
            'supplier_id' => $supplierId,
            'qty_order' => (float) $qtyOrder,
            'status' => $status,
            'trigger_type' => $triggerType,
            'is_synced' => false,
            'synced_at' => null,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Pesanan restock berhasil ditambahkan ke antrean.',
            'data' => $order->load(['product.supplier', 'supplier']),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(RestockOrder $restockOrder): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $restockOrder->load(['product.supplier', 'supplier']),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, RestockOrder $restockOrder): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['sometimes', 'required', 'exists:products,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'qty_order' => ['nullable', 'numeric', 'gt:0'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'status' => ['sometimes', 'required', Rule::in(['to_order', 'purchased', 'received'])],
        ]);

        if (isset($validated['status']) && $validated['status'] !== $restockOrder->status) {
            return $this->processStatusChange($restockOrder, $validated['status']);
        }

        if ($restockOrder->status === 'received') {
            return response()->json([
                'status' => 'error',
                'message' => 'Pesanan restock yang sudah diterima tidak dapat diubah.',
            ], 422);
        }

        if (isset($validated['quantity']) && !isset($validated['qty_order'])) {
            $validated['qty_order'] = $validated['quantity'];
        }
        unset($validated['quantity']);

        $restockOrder->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Data pesanan restock berhasil diperbarui.',
            'data' => $restockOrder->fresh(['product.supplier', 'supplier']),
        ]);
    }

    /**
     * Update order status across Kanban stages with stock sync automation on 'received'.
     */
    public function updateStatus(Request $request, RestockOrder $restockOrder): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['to_order', 'purchased', 'received'])],
        ]);

        return $this->processStatusChange($restockOrder, $validated['status']);
    }

    /**
     * Internal handler for status transitions.
     */
    protected function processStatusChange(RestockOrder $restockOrder, string $targetStatus): JsonResponse
    {
        // 1. If order is already received, prevent any status rollback or re-sync
        if ($restockOrder->status === 'received' || $restockOrder->is_synced) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pesanan restock ini sudah berstatus diterima dan stok telah masuk ke gudang sebelumnya.',
            ], 422);
        }

        // 2. If moving to 'received', execute atomic stock receiving transaction
        if ($targetStatus === 'received') {
            try {
                $result = DB::transaction(function () use ($restockOrder) {
                    $order = RestockOrder::lockForUpdate()->findOrFail($restockOrder->id);

                    if ($order->status === 'received' || $order->is_synced) {
                        throw ValidationException::withMessages([
                            'status' => ['Pesanan restock ini sudah pernah diterima dan disinkronkan.'],
                        ]);
                    }

                    $product = Product::lockForUpdate()->findOrFail($order->product_id);
                    $supplierId = $order->supplier_id ?? $product->supplier_id;
                    $qtyReceived = (float) $order->qty_order;

                    // Automatically create incoming stock movement
                    $movement = StockMovement::create([
                        'product_id' => $product->id,
                        'supplier_id' => $supplierId,
                        'type' => 'in',
                        'source' => 'kanban_sync',
                        'quantity' => $qtyReceived,
                        'transaction_date' => now()->toDateString(),
                        'notes' => "Penerimaan pesanan restock #{$order->id} ({$qtyReceived} {$product->unit})",
                    ]);

                    // Add current stock to product
                    $newStock = (float) $product->current_stock + $qtyReceived;

                    // Recalculate status threshold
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

                    // Update restock order state
                    $order->update([
                        'status' => 'received',
                        'is_synced' => true,
                        'synced_at' => now(),
                    ]);

                    // Trigger forecast recalculation to keep pipeline fresh
                    $this->forecastService->calculateForProduct($product->fresh());

                    return [
                        'order' => $order->fresh(['product.supplier', 'supplier']),
                        'movement' => $movement,
                        'product' => $product->fresh(),
                    ];
                });

                return response()->json([
                    'status' => 'success',
                    'message' => 'Barang berhasil diterima! Stok otomatis ditambahkan ke inventaris dan tercatat pada Mutasi Stok.',
                    'data' => $result['order'],
                ]);
            } catch (ValidationException $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], 422);
            }
        }

        // 3. Normal transition between 'to_order' and 'purchased'
        $restockOrder->update([
            'status' => $targetStatus,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Status pesanan restock berhasil diperbarui.',
            'data' => $restockOrder->fresh(['product.supplier', 'supplier']),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(RestockOrder $restockOrder): JsonResponse
    {
        if ($restockOrder->status === 'received' || $restockOrder->is_synced) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pesanan restock yang sudah diterima tidak dapat dihapus karena stok telah tercatat di inventaris.',
            ], 422);
        }

        $restockOrder->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Pesanan restock berhasil dihapus.',
        ]);
    }
}
