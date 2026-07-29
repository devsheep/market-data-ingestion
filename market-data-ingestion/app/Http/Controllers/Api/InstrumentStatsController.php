<?php

namespace App\Http\Controllers\Api;

use App\Services\InstrumentsStatsService;
use App\Models\Instrument;
use App\Http\Controllers\Controller;
use App\Http\Requests\InstrumentsStatsRequest;
use Illuminate\Http\JsonResponse;

class InstrumentStatsController extends Controller
{
     public function show(
        InstrumentsStatsRequest $request,
        Instrument $instrument,
        InstrumentsStatsService $service
    ): JsonResponse {

        $stats = $service->get(
            $instrument,
            $request->toDto()
        );

        return response()->json([
            'id' => $instrument->id,
            'instrument' =>
                $instrument->symbol,

            'statistics' =>
                $stats
        ]);
    }
}
