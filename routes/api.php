<?php

use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\OrderController;
use Illuminate\Support\Facades\Route;

Route::apiResource('customers', CustomerController::class);

Route::apiResource('orders', OrderController::class)->only(['index', 'store', 'show']);
Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status.update');
