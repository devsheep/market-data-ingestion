<?php

namespace App\Http\Controllers\Api;

use App\Actions\ImportTradesAction;
use App\Http\Requests\TradeImportRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class TradeImportController extends Controller
{
    public function store(
        TradeImportRequest $request, 
        ImportTradesAction $importTradesAction
    ): JsonResponse {

        $importProcess = $importTradesAction->execute($request);

        return response()->json([
            'status' => 202,
            'result' => $importProcess->id,
            'message' => 'Trade import initiated successfully',
        ]);
    }
}
