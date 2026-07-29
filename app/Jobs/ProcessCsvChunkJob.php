<?php

namespace App\Jobs;

use App\Models\ImportChunk;
use App\Models\ImportError;
use App\Models\ImportProcess;
use App\Models\Instrument;
use App\Models\Trade;
use App\Services\Csv\TradeCsvImportValidator;
use App\Services\InstrumentStatisticsUpdater;
use App\Services\InstrumentStatsCacheVersion;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProcessCsvChunkJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(
        public int $importProcessId,
        public int $startOffset,
        public int $endOffset,
        public int $startLine,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(
        TradeCsvImportValidator $validator,
        InstrumentStatisticsUpdater $statisticsUpdater,
        InstrumentStatsCacheVersion $statsCacheVersion,
    ): void {
        $process = ImportProcess::query()->findOrFail($this->importProcessId);
        $completedChunk = $this->completedChunk();

        if ($completedChunk !== null) {
            $this->completeCacheInvalidation($completedChunk, $statsCacheVersion);

            return;
        }

        if ($this->batch()?->cancelled() === true) {
            return;
        }

        $normalized = [];
        $errors = [];

        foreach ($this->readRows($process) as $row) {
            try {
                $normalized[] = [
                    'line' => $row['line'],
                    'raw_data' => $row['data'],
                    'trade' => $validator->normalizeRow($row['data'], $row['line']),
                ];
            } catch (RuntimeException $exception) {
                $errors[] = $this->errorRow(
                    $row['line'],
                    $row['data'],
                    $exception->getMessage(),
                );
            }
        }

        $instrumentIds = array_values(array_unique(array_map(
            static fn (array $row): int => $row['trade']['instrument_id'],
            $normalized,
        )));

        /** @var array<int, true> $existingInstruments */
        $existingInstruments = Instrument::query()
            ->whereKey($instrumentIds)
            ->get(['id'])
            ->mapWithKeys(
                static fn (Instrument $instrument): array => [$instrument->id => true]
            )
            ->all();

        $trades = [];
        $now = now()->toDateTimeString();

        foreach ($normalized as $row) {
            $trade = $row['trade'];

            if (! isset($existingInstruments[$trade['instrument_id']])) {
                $errors[] = $this->errorRow(
                    $row['line'],
                    $row['raw_data'],
                    "Instrument {$trade['instrument_id']} does not exist",
                );

                continue;
            }

            $trades[] = [
                ...$trade,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $affectedInstrumentIds = array_values(array_unique(array_column(
            $trades,
            'instrument_id',
        )));
        sort($affectedInstrumentIds);

        $chunk = DB::transaction(function () use (
            $trades,
            $errors,
            $affectedInstrumentIds,
            $statisticsUpdater,
        ): ImportChunk {
            $chunk = ImportChunk::query()->firstOrCreate(
                [
                    'import_process_id' => $this->importProcessId,
                    'start_offset' => $this->startOffset,
                    'end_offset' => $this->endOffset,
                ],
                [
                    'start_line' => $this->startLine,
                    'total_rows' => count($trades) + count($errors),
                    'processed_rows' => count($trades),
                    'failed_rows' => count($errors),
                    'instrument_ids' => $affectedInstrumentIds,
                    'completed_at' => now(),
                ],
            );

            if (! $chunk->wasRecentlyCreated) {
                return $chunk;
            }

            if ($trades !== []) {
                Trade::insert($trades);
                $statisticsUpdater->update($trades);
            }

            if ($errors !== []) {
                ImportError::insert($errors);
            }

            ImportProcess::whereKey($this->importProcessId)
                ->increment('processed_rows', count($trades));
            ImportProcess::whereKey($this->importProcessId)
                ->increment('failed_rows', count($errors));

            return $chunk;
        });

        $this->completeCacheInvalidation($chunk, $statsCacheVersion);
    }

    /**
     * @return list<array{line: int, data: list<string|null>}>
     */
    private function readRows(ImportProcess $process): array
    {
        $stream = Storage::disk($process->disk)->readStream($process->file_path);

        if (! is_resource($stream)) {
            throw new RuntimeException('Unable to read the stored CSV file');
        }

        try {
            $metadata = stream_get_meta_data($stream);

            if ($metadata['seekable'] !== true) {
                throw new RuntimeException('The stored CSV stream must be seekable');
            }

            if (fseek($stream, $this->startOffset) !== 0) {
                throw new RuntimeException('Unable to seek to the CSV chunk');
            }

            $rows = [];
            $line = $this->startLine;

            while (true) {
                $position = ftell($stream);

                if ($position === false) {
                    throw new RuntimeException('Unable to read the CSV stream offset');
                }

                if ($position >= $this->endOffset) {
                    break;
                }

                $row = fgetcsv($stream, null, ',', '"', '');

                if ($row === false) {
                    throw new RuntimeException('CSV file ended before the chunk boundary');
                }

                $currentLine = $line;
                $line++;

                if ($row === [null]) {
                    continue;
                }

                $rows[] = [
                    'line' => $currentLine,
                    'data' => $row,
                ];
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private function completedChunk(): ?ImportChunk
    {
        return ImportChunk::query()
            ->where('import_process_id', $this->importProcessId)
            ->where('start_offset', $this->startOffset)
            ->where('end_offset', $this->endOffset)
            ->first();
    }

    private function completeCacheInvalidation(
        ImportChunk $chunk,
        InstrumentStatsCacheVersion $statsCacheVersion
    ): void {
        if ($chunk->cache_invalidated_at !== null) {
            return;
        }

        try {
            if ($chunk->instrument_ids !== []) {
                $statsCacheVersion->invalidate($chunk->instrument_ids);
            }

            ImportChunk::query()
                ->whereKey($chunk->id)
                ->whereNull('cache_invalidated_at')
                ->update(['cache_invalidated_at' => now()]);
        } catch (Throwable $exception) {
            Log::warning('Unable to invalidate instrument statistics cache', [
                'import_process_id' => $this->importProcessId,
                'import_chunk_id' => $chunk->id,
                'instrument_ids' => $chunk->instrument_ids,
                'exception' => $exception,
            ]);

            throw $exception;
        }
    }

    /**
     * @param  list<string|null>  $rawData
     * @return array{
     *     import_process_id: int,
     *     row_number: int,
     *     errors: string,
     *     raw_data: string,
     *     created_at: string,
     *     updated_at: string
     * }
     */
    private function errorRow(int $line, array $rawData, string $message): array
    {
        $now = now()->toDateTimeString();

        return [
            'import_process_id' => $this->importProcessId,
            'row_number' => $line,
            'errors' => json_encode([$message], JSON_THROW_ON_ERROR),
            'raw_data' => json_encode($rawData, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
