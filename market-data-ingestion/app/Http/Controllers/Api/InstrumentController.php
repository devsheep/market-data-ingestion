<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstrumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'TODO: return paginated list of instruments with filtering and ordering',
            'filters' => $request->query(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'TODO: create a new instrument',
            'payload' => $request->all(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json([
            'message' => 'TODO: return instrument detail',
            'id' => $id,
        ]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return response()->json([
            'message' => 'TODO: update instrument',
            'id' => $id,
            'payload' => $request->all(),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        return response()->json([
            'message' => 'TODO: delete instrument',
            'id' => $id,
        ]);
    }
}
