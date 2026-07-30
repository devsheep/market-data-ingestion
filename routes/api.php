<?php

use App\Http\Controllers\Api\InstrumentController;
use App\Http\Controllers\Api\InstrumentStatsController;
use App\Http\Controllers\Api\TradeImportController;
use Illuminate\Support\Facades\Route;

Route::apiResource('instruments', InstrumentController::class);

Route::post('/trades/import', [TradeImportController::class, 'store'])
    ->middleware('throttle:5,1');
Route::get('/trades/demo-csv', [TradeImportController::class, 'demo']);
Route::get('/trade-imports/{importProcess}/errors', [TradeImportController::class, 'errors']);
Route::get('/trade-imports/{importProcess}', [TradeImportController::class, 'show']);
Route::get('/instruments/{instrument}/stats', [InstrumentStatsController::class, 'show']);
