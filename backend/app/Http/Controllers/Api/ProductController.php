<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\InventoryForecastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function __construct(
        protected InventoryForecastService $forecastService
    ) {}
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Product::with(['supplier', 'latestRecommendation']);

        if ($request->filled('search')) {
            $search = trim($request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->query('supplier_id'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->boolean('all')) {
            return response()->json([
                'status' => 'success',
                'data' => $query->orderBy('name', 'asc')->get(),
            ]);
        }

        $perPage = $request->integer('per_page', 10);
        $products = $query->orderBy('name', 'asc')->paginate($perPage);

        return response()->json($products);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'sku' => ['required', 'string', 'max:50', 'unique:products,sku'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:30'],
            'current_stock' => ['nullable', 'numeric', 'min:0'],
            'lead_time_days' => ['nullable', 'integer', 'min:1'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'optimal_alpha' => ['nullable', 'numeric', 'between:0.01,0.99'],
            'safety_stock' => ['nullable', 'numeric', 'min:0'],
            'reorder_point' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['safe', 'warning', 'critical'])],
        ]);

        $validated['current_stock'] = $validated['current_stock'] ?? 0;
        $validated['lead_time_days'] = $validated['lead_time_days'] ?? 1;
        $validated['purchase_price'] = $validated['purchase_price'] ?? 0;
        $validated['optimal_alpha'] = $validated['optimal_alpha'] ?? 0.30;
        $validated['safety_stock'] = $validated['safety_stock'] ?? 0;
        $validated['reorder_point'] = $validated['reorder_point'] ?? 0;
        $validated['status'] = $validated['status'] ?? 'safe';

        $product = Product::create($validated);
        $this->forecastService->calculateForProduct($product->fresh());

        return response()->json([
            'status' => 'success',
            'message' => 'Produk bahan baku berhasil ditambahkan.',
            'data' => $product->fresh()->load('supplier'),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Product $product): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $product->load(['supplier', 'latestRecommendation']),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'sku' => ['required', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($product->id)],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:30'],
            'current_stock' => ['nullable', 'numeric', 'min:0'],
            'lead_time_days' => ['nullable', 'integer', 'min:1'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'optimal_alpha' => ['nullable', 'numeric', 'between:0.01,0.99'],
            'safety_stock' => ['nullable', 'numeric', 'min:0'],
            'reorder_point' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['safe', 'warning', 'critical'])],
        ]);

        $product->update($validated);
        $this->forecastService->calculateForProduct($product->fresh());

        return response()->json([
            'status' => 'success',
            'message' => 'Data bahan baku berhasil diperbarui.',
            'data' => $product->fresh()->load('supplier'),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Produk bahan baku berhasil dihapus.',
        ]);
    }
}
