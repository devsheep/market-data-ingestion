<?php

namespace App\Http\Controllers\Api;

use App\Actions\ImportTradesAction;
use App\Actions\ListTradeImportErrorsAction;
use App\Actions\ShowTradeImportStatusAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\TradeImportErrorsRequest;
use App\Http\Requests\TradeImportRequest;
use App\Models\ImportProcess;
use App\Models\Instrument;
use App\Services\Csv\TradeDemoCsvWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TradeImportController extends Controller
{
    public function demo(Request $request, TradeDemoCsvWriter $writer): StreamedResponse
    {
        $validated = $request->validate([
            'rows' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ]);
        $rows = (int) ($validated['rows'] ?? 100000);
        /** @var list<int> $instrumentIds */
        $instrumentIds = Instrument::query()
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        abort_if(
            $instrumentIds === [],
            409,
            'No instruments are available. Run the instrument seeder first.',
        );

        return response()->streamDownload(
            static function () use ($writer, $instrumentIds, $rows): void {
                $stream = fopen('php://output', 'wb');

                if ($stream === false) {
                    throw new \RuntimeException('Unable to open the response stream');
                }

                try {
                    $writer->write($stream, $instrumentIds, $rows);
                } finally {
                    fclose($stream);
                }
            },
            'trades-demo.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function show(
        ImportProcess $importProcess,
        ShowTradeImportStatusAction $action
    ): JsonResponse {
        return response()->json($action->execute($importProcess));
    }

    public function errors(
        TradeImportErrorsRequest $request,
        ImportProcess $importProcess,
        ListTradeImportErrorsAction $action
    ): JsonResponse {
        return response()->json($action->execute(
            $importProcess,
            $request->pageNumber(),
            $request->perPage(),
        ));
    }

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
