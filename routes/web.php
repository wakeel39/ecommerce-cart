<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => 'E-Commerce Cart API',
        'docs' => '/api/products, /api/cart, /api/checkout',
        'health' => '/up',
    ]);
});
