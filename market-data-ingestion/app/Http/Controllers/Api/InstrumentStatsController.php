<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class InstrumentStatsController extends Controller
{
    public function show(string $id): JsonResponse
    {
        return response()->json([
            'message' => 'TODO: return analytics on trades for the instrument',
            'id' => $id,
        ]);
    }
}
