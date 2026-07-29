<?php

namespace App\Jobs;

use App\Models\ImportError;
use App\Models\ImportProcess;
use App\Models\Instrument;
use App\Models\Trade;
use App\Services\Csv\TradeCsvImportValidator;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProcessCsvChunkJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  list<array{line: int, data: list<string|null>}>  $rows
     */
    public function __construct(
        public int $importProcessId,
        public array $rows
    ) {}

    public function handle(TradeCsvImportValidator $validator): void
    {
        $normalized = [];
        $errors = [];

        foreach ($this->rows as $row) {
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
            ->pluck('id')
            ->mapWithKeys(static fn (int $id): array => [$id => true])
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

        DB::transaction(function () use ($trades, $errors): void {
            if ($trades !== []) {
                Trade::insert($trades);
            }

            if ($errors !== []) {
                ImportError::insert($errors);
            }

            ImportProcess::whereKey($this->importProcessId)
                ->increment('processed_rows', count($trades));
            ImportProcess::whereKey($this->importProcessId)
                ->increment('failed_rows', count($errors));
        });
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
