<?php

namespace App\Actions;

use App\Models\ImportError;
use App\Models\ImportProcess;
use App\Services\TradeImportProgress;

class ShowTradeImportStatusAction
{
    private const ERROR_PREVIEW_LIMIT = 25;

    public function __construct(
        private TradeImportProgress $progress
    ) {}

    /**
     * @return array{
     *     id: int,
     *     status: string,
     *     total_rows: int,
     *     processed_rows: int,
     *     failed_rows: int,
     *     handled_rows: int,
     *     progress: float|null,
     *     is_terminal: bool,
     *     completed_chunks: int,
     *     errors: list<array{
     *         row_number: int,
     *         errors: list<string>,
     *         raw_data: list<string|null>|null
     *     }>,
     *     errors_truncated: bool,
     *     created_at: string|null,
     *     updated_at: string|null
     * }
     */
    public function execute(ImportProcess $process): array
    {
        $summary = $this->progress->summarize($process);
        $isTerminal = in_array($process->status, [
            'completed',
            'completed_with_errors',
            'failed',
        ], true);

        $errors = $process->errors()
            ->orderBy('row_number')
            ->limit(self::ERROR_PREVIEW_LIMIT)
            ->get()
            ->map(
                /** @return array{row_number: int, errors: list<string>, raw_data: list<string|null>|null} */
                static fn (ImportError $error): array => [
                    'row_number' => $error->row_number,
                    'errors' => $error->errors,
                    'raw_data' => $error->raw_data,
                ],
            )
            ->values()
            ->all();

        return [
            'id' => $process->id,
            'status' => $process->status,
            'total_rows' => $process->total_rows,
            'processed_rows' => $summary['processed_rows'],
            'failed_rows' => $summary['failed_rows'],
            'handled_rows' => $summary['handled_rows'],
            'progress' => $this->progress($process, $summary['handled_rows']),
            'is_terminal' => $isTerminal,
            'completed_chunks' => $summary['completed_chunks'],
            'errors' => array_values($errors),
            'errors_truncated' => $summary['failed_rows'] > count($errors),
            'created_at' => $process->created_at?->toISOString(),
            'updated_at' => $process->updated_at?->toISOString(),
        ];
    }

    private function progress(ImportProcess $process, int $handledRows): ?float
    {
        if (in_array($process->status, ['completed', 'completed_with_errors'], true)) {
            return 100.0;
        }

        if ($process->status === 'pending') {
            return 0.0;
        }

        if ($process->total_rows === 0) {
            return null;
        }

        return min(
            100.0,
            round(($handledRows / $process->total_rows) * 100, 2),
        );
    }
}
