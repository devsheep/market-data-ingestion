<?php

use Illuminate\Support\Facades\Route;

Route::get('/instruments', [\App\Http\Controllers\Api\InstrumentController::class, 'index']);
Route::post('/instruments', [\App\Http\Controllers\Api\InstrumentController::class, 'store']);
Route::get('/instruments/{id}', [\App\Http\Controllers\Api\InstrumentController::class, 'show']);
Route::match(['put', 'patch'], '/instruments/{id}', [\App\Http\Controllers\Api\InstrumentController::class, 'update']);
Route::delete('/instruments/{id}', [\App\Http\Controllers\Api\InstrumentController::class, 'destroy']);

Route::post('/trades/import', [\App\Http\Controllers\Api\TradeImportController::class, 'store']);
Route::get('/instruments/{id}/stats', [\App\Http\Controllers\Api\InstrumentStatsController::class, 'show']);
