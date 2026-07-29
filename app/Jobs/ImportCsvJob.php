<?php

namespace App\Jobs;

use App\Models\ImportProcess;
use App\Services\Csv\TradeCsvImportValidator;
use Generator;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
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

        $totalRows = 0;
        $configuredChunkSize = config('imports.trade_csv.chunk_size', 1000);

        if (! is_int($configuredChunkSize)) {
            throw new RuntimeException('CSV chunk size must be an integer');
        }

        $chunkSize = max(1, $configuredChunkSize);

        $this->rows($stream)
            ->chunk($chunkSize)
            ->each(function (LazyCollection $rows) use ($batch, $process, &$totalRows): bool {
                if ($batch->cancelled()) {
                    return false;
                }

                /** @var array{line: int, start_offset: int, end_offset: int}|null $first */
                $first = $rows->first();
                /** @var array{line: int, start_offset: int, end_offset: int}|null $last */
                $last = $rows->last();

                if ($first === null || $last === null) {
                    return true;
                }

                $totalRows += $rows->count();
                $batch->add(new ProcessCsvChunkJob(
                    $process->id,
                    $first['start_offset'],
                    $last['end_offset'],
                    $first['line'],
                ));

                return true;
            });

        $process->update(['total_rows' => $totalRows]);
    }

    /**
     * @param  resource  $stream
     * @return LazyCollection<int, array{
     *     line: int,
     *     start_offset: int,
     *     end_offset: int
     * }>
     */
    private function rows($stream): LazyCollection
    {
        return LazyCollection::make(function () use ($stream): Generator {
            $line = 1;

            while (true) {
                $startOffset = ftell($stream);

                if ($startOffset === false) {
                    throw new RuntimeException('Unable to read the CSV stream offset');
                }

                $row = fgetcsv($stream, null, ',', '"', '');

                if ($row === false) {
                    break;
                }

                $line++;
                $endOffset = ftell($stream);

                if ($endOffset === false) {
                    throw new RuntimeException('Unable to read the CSV stream offset');
                }

                if ($row === [null]) {
                    continue;
                }

                yield [
                    'line' => $line,
                    'start_offset' => $startOffset,
                    'end_offset' => $endOffset,
                ];
            }
        });
    }
}
