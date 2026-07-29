<?php

namespace App\Http\Controllers\Api;

use App\Actions\ImportTradesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\TradeImportRequest;
use Illuminate\Http\JsonResponse;

class TradeImportController extends Controller
{
    public function store(
        TradeImportRequest $request,
        ImportTradesAction $action
    ): JsonResponse {
        $importProcess = $action->execute($request);

        return response()->json([
            'id' => $importProcess->id,
            'status' => $importProcess->status,
            'message' => 'Trade import initiated successfully',
        ], 202);
    }
}
