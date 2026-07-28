<?php

namespace App\Http\Controllers\Api;

use App\Actions\ImportTradesAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TradeImportController extends Controller
{
    public function store(Request $request, ImportTradesAction $importTradesAction): JsonResponse
    {
        $result = $importTradesAction->execute($request);

        return response()->json([
            'message' => 'TODO: process trade import via action',
            'result' => $result,
        ]);
    }
}
