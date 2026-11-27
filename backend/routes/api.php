<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\StockMovementController;
use App\Http\Controllers\Api\SupplierController;
use Illuminate\Support\Facades\Route;

Route::prefix('inventory')->group(function () {
    Route::get('/dashboard', [InventoryController::class, 'dashboard']);
    Route::get('/products/{product}/forecast', [InventoryController::class, 'showForecast']);
    Route::post('/movements', [InventoryController::class, 'storeMovement']);
    Route::post('/import', [InventoryController::class, 'importCsv']);
});

// Public Auth Routes
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Master Data Resources
    Route::apiResource('suppliers', SupplierController::class);
    Route::apiResource('products', ProductController::class);

    // Stock Movement Routes
    Route::get('/stock-movements', [StockMovementController::class, 'index']);
    Route::post('/stock-movements', [StockMovementController::class, 'store']);
});
