<?php

namespace App\Http\Controllers\Api;

use App\Actions\InstrumentsStatsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\InstrumentsStatsRequest;
use App\Models\Instrument;
use Illuminate\Http\JsonResponse;

class InstrumentStatsController extends Controller
{
     public function show(
        InstrumentsStatsRequest $request,
        Instrument $instrument,
        InstrumentsStatsAction $action
    ): JsonResponse {

        $stats = $action->execute(
            $instrument,
            $request->toDto()
        );

        return response()->json([
            'id' => $instrument->id,
            'instrument' => $instrument->symbol,
            'statistics' => $stats,
        ]);
    }
}
