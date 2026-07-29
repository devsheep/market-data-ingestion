<?php

namespace App\Jobs;

use App\Models\ImportProcess;
use App\Services\Csv\TradeCsvImportValidator;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ImportCsvJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public int $importProcessId) {}

    public function handle(TradeCsvImportValidator $validator): void
    {
        $process = ImportProcess::findOrFail($this->importProcessId);
        $process->update(['status' => 'processing']);

        $stream = Storage::disk($process->disk)->readStream($process->file_path);

        if (! is_resource($stream)) {
            throw new RuntimeException('Unable to read the stored CSV file');
        }

        try {
            $headers = fgetcsv($stream, null, ',', '"', '');

            if ($headers === false) {
                throw new RuntimeException('CSV file is empty');
            }

            $validator->validateHeaders($headers);
            $this->queueChunks($stream, $process);
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream */
    private function queueChunks($stream, ImportProcess $process): void
    {
        $batch = $this->batch();

        if ($batch === null) {
            throw new RuntimeException('CSV loader must run inside a batch');
        }

        $chunk = [];
        $line = 1;
        $totalRows = 0;

        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $line++;

            if ($row === [null]) {
                continue;
            }

            $chunk[] = [
                'line' => $line,
                'data' => $row,
            ];
            $totalRows++;

            if (count($chunk) === 1000) {
                $batch->add(new ProcessCsvChunkJob((int) $process->getKey(), $chunk));
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            $batch->add(new ProcessCsvChunkJob((int) $process->getKey(), $chunk));
        }

        $process->update(['total_rows' => $totalRows]);
    }
}
