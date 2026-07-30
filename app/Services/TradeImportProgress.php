<?php

namespace App\Services;

use App\Models\ImportProcess;
use Illuminate\Support\Facades\DB;

class TradeImportProgress
{
    /**
     * @return array{
     *     processed_rows: int,
     *     failed_rows: int,
     *     handled_rows: int,
     *     completed_chunks: int
     * }
     */
    public function summarize(ImportProcess $process): array
    {
        $summary = DB::table('import_chunks')
            ->where('import_process_id', $process->getKey())
            ->selectRaw('COALESCE(SUM(processed_rows), 0) AS processed_rows')
            ->selectRaw('COALESCE(SUM(failed_rows), 0) AS failed_rows')
            ->selectRaw('COUNT(*) AS completed_chunks')
            ->first();

        $processedRows = (int) $summary->processed_rows;
        $failedRows = (int) $summary->failed_rows;

        return [
            'processed_rows' => $processedRows,
            'failed_rows' => $failedRows,
            'handled_rows' => $processedRows + $failedRows,
            'completed_chunks' => (int) $summary->completed_chunks,
        ];
    }

    public function complete(ImportProcess $process): void
    {
        $summary = $this->summarize($process);

        $process->update([
            'processed_rows' => $summary['processed_rows'],
            'failed_rows' => $summary['failed_rows'],
            'status' => $summary['failed_rows'] > 0
                ? 'completed_with_errors'
                : 'completed',
        ]);
    }

    public function fail(ImportProcess $process): void
    {
        $summary = $this->summarize($process);

        $process->update([
            'processed_rows' => $summary['processed_rows'],
            'failed_rows' => $summary['failed_rows'],
            'status' => 'failed',
        ]);
    }
}
