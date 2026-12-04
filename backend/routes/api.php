<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\RecapController;
use App\Http\Controllers\Api\RestockOrderController;
use App\Http\Controllers\Api\StockMovementController;
use App\Http\Controllers\Api\SupplierController;
use Illuminate\Support\Facades\Route;

Route::prefix('inventory')->group(function () {
    Route::get('/dashboard', [InventoryController::class, 'dashboard']);
    Route::get('/products/{product}/forecast', [InventoryController::class, 'showForecast']);
    Route::post('/movements', [InventoryController::class, 'storeMovement']);
    Route::post('/import', [InventoryController::class, 'importCsv']);
    Route::post('/import/preview', [InventoryController::class, 'previewImport']);
});

// Public Auth Routes
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);

// Direct Import Routes for convenience
Route::post('/import/preview', [InventoryController::class, 'previewImport']);
Route::post('/import', [InventoryController::class, 'importCsv']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Master Data Resources
    Route::apiResource('suppliers', SupplierController::class);
    Route::apiResource('products', ProductController::class);

    // Stock Movement Routes
    Route::get('/stock-movements', [StockMovementController::class, 'index']);
    Route::post('/stock-movements', [StockMovementController::class, 'store']);

    // Restock Pipeline / Orders Routes
    Route::patch('restock-orders/{restockOrder}/status', [RestockOrderController::class, 'updateStatus']);
    Route::apiResource('restock-orders', RestockOrderController::class);

    // Dashboard & Forecasting Analytics Routes
    Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
    Route::get('/dashboard/forecast', [DashboardController::class, 'forecast']);
    Route::post('/dashboard/forecast/auto-alpha', [DashboardController::class, 'autoAlpha']);
    Route::get('/dashboard/export', [DashboardController::class, 'export']);
    Route::post('/dashboard/import', [InventoryController::class, 'importCsv']);
    Route::post('/dashboard/import/preview', [InventoryController::class, 'previewImport']);

    // Weekly Recap Routes
    Route::get('/recaps/weekly', [RecapController::class, 'weekly']);
    Route::get('/recaps/weekly/export', [RecapController::class, 'exportWeekly']);
});
