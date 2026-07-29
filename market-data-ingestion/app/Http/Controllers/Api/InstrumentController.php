<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Instrument;
use App\Actions\ShowInstrumentAction;
use App\Http\Requests\StoreInstrumentRequest;
use App\Http\Requests\UpdateInstrumentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\InstrumentService;
use App\Http\Requests\InstrumentIndexRequest;

class InstrumentController extends Controller
{
    public function __construct(
        private InstrumentService $instrumentService
    ) {}

    public function index(InstrumentIndexRequest $request): JsonResponse
    {
        $instruments = $this->instrumentService->search(
            $request->toDto()
        );

        return response()->json($instruments);
    }

    public function store(StoreInstrumentRequest $request): JsonResponse
    {
        $instrument = Instrument::create($request->validated());

        return response()->json($instrument, 201);
    }

    public function show(Instrument $instrument, ShowInstrumentAction $action): JsonResponse
    {
        $payload = $action->execute($instrument);

        return response()->json($payload);
    }

    public function update(UpdateInstrumentRequest $request, string $id): JsonResponse
    {
        $instrument = Instrument::findOrFail($id);

        $instrument->update($request->validated());

        return response()->json($instrument);
    }

    public function destroy(string $id): JsonResponse
    {
        $instrument = Instrument::findOrFail($id);

        $instrument->delete();

        return response()->json(null, 204);
    }
}
