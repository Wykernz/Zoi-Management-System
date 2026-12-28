<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'app' => config('app.name', 'Patisserie de Zoi'),
    'api' => '/api/health',
    'status' => 'ok',
]));
