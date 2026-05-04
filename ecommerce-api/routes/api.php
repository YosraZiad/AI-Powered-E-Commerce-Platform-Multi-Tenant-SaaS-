<?php

use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\TenantController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware(['tenant', 'auth:sanctum'])->prefix('auth')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
});

Route::middleware(['tenant', 'auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/users', [AuthController::class, 'users']);
});

Route::middleware('tenant')->prefix('products')->group(function () {
    Route::get('/', [ProductController::class, 'index']);
    Route::get('/{id}', [ProductController::class, 'show'])->whereNumber('id');
});
Route::middleware(['tenant', 'auth:sanctum', 'role:admin'])->prefix('products')->group(function () {
    Route::post('/', [ProductController::class, 'store']);
    Route::patch('/{id}', [ProductController::class, 'update'])->whereNumber('id');
    Route::delete('/{id}', [ProductController::class, 'destroy'])->whereNumber('id');
});

Route::middleware('tenant')->prefix('categories')->group(function () {
    Route::get('/', [CategoryController::class, 'index']);
    Route::get('/{id}', [CategoryController::class, 'show'])->whereNumber('id');
});
Route::middleware(['tenant', 'auth:sanctum', 'role:admin'])->prefix('categories')->group(function () {
    Route::post('/', [CategoryController::class, 'store']);
});

Route::middleware('tenant')->get('/tenant/current', [TenantController::class, 'current']);

Route::middleware('tenant')->prefix('ai')->group(function () {
    Route::get('/recommendations', [AiController::class, 'recommendations']);
    Route::post('/chat', [AiController::class, 'chat']);
});

Route::middleware(['tenant', 'auth:sanctum'])->prefix('carts')->group(function () {
    Route::get('/me', [CartController::class, 'show']);
    Route::post('/me/items', [CartController::class, 'addItem']);
    Route::patch('/me/items/{itemId}', [CartController::class, 'updateItem'])->whereNumber('itemId');
    Route::delete('/me/items/{itemId}', [CartController::class, 'removeItem'])->whereNumber('itemId');
});

Route::middleware(['tenant', 'auth:sanctum'])->prefix('orders')->group(function () {
    Route::get('/', [OrderController::class, 'index']);
    Route::get('/export', [OrderController::class, 'exportCsv']);
    Route::get('/summary', [OrderController::class, 'summary']);
    Route::get('/{id}', [OrderController::class, 'show'])->whereNumber('id');
    Route::post('/checkout', [OrderController::class, 'checkout']);
});

Route::middleware(['tenant', 'auth:sanctum'])->prefix('payments')->group(function () {
    Route::post('/intent', [PaymentController::class, 'createIntent']);
    Route::post('/confirm', [PaymentController::class, 'confirm']);
});

Route::post('/payments/webhook', [PaymentController::class, 'webhook']);

Route::middleware(['tenant', 'auth:sanctum', 'role:admin'])->prefix('orders')->group(function () {
    Route::patch('/{id}/status', [OrderController::class, 'updateStatus'])->whereNumber('id');
});