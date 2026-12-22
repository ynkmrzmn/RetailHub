<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SaleController;
use Illuminate\Support\Facades\Route;

/*
| RetailHub REST API (all routes are prefixed with /api).
|
| Every route except login needs a Sanctum bearer token. "active" rejects
| deactivated staff; "throttle" limits requests per user.
*/

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/branches', [BranchController::class, 'index']);
    Route::get('/categories', [BranchController::class, 'categories']);
    Route::get('/dashboard', DashboardController::class);

    Route::get('/products/lookup', [ProductController::class, 'lookup']);
    Route::apiResource('products', ProductController::class)->only(['index', 'show', 'store', 'update']);

    Route::get('/inventory', [InventoryController::class, 'index']);
    Route::get('/inventory/{stock}/movements', [InventoryController::class, 'movements']);
    Route::post('/inventory/{stock}/restock', [InventoryController::class, 'restock']);
    Route::post('/inventory/{stock}/adjust', [InventoryController::class, 'adjust']);

    Route::get('/members/lookup', [MemberController::class, 'lookup']);
    Route::apiResource('members', MemberController::class)->only(['index', 'show', 'store']);

    Route::get('/sales', [SaleController::class, 'index']);
    Route::post('/sales', [SaleController::class, 'store']);
    Route::get('/sales/{sale}', [SaleController::class, 'show']);
    Route::post('/sales/{sale}/void', [SaleController::class, 'void']);

    Route::get('/audit-logs', [AuditLogController::class, 'index']);
});
