<?php

use App\Enums\Resolution;
use App\Jobs\ProcessCsvChunkJob;
use App\Models\ImportChunk;
use App\Models\ImportError;
use App\Models\ImportProcess;
use App\Models\Instrument;
use App\Models\InstrumentStatistics;
use App\Services\Csv\TradeCsvImportValidator;
use App\Services\InstrumentStatisticsUpdater;
use App\Services\InstrumentStatsCacheVersion;
use App\Services\TradeImportProgress;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config([
        'filesystems.default' => 'test-imports',
        'filesystems.disks.test-imports' => [
            'driver' => 'local',
            'root' => sys_get_temp_dir().'/market-data-ingestion-tests',
            'throw' => true,
        ],
    ]);
});

it('imports valid rows and records invalid rows asynchronously', function () {
    $instrument = Instrument::factory()->create();
    $csv = implode("\n", [
        'instrument_id,price,quantity,executed_at',
        "{$instrument->id},18950,25,2026-07-29 10:30:00",
        '999999,19000,10,2026-07-29 10:31:00',
        "{$instrument->id},19000,-1,2026-07-29 10:32:00",
    ]);

    $response = $this->post('/api/trades/import', [
        'file' => UploadedFile::fake()->createWithContent('trades.csv', $csv),
    ]);

    $response
        ->assertAccepted()
        ->assertJsonPath('status', 'completed_with_errors');

    $process = ImportProcess::query()->findOrFail($response->json('id'));

    expect($process->total_rows)->toBe(3)
        ->and($process->processed_rows)->toBe(1)
        ->and($process->failed_rows)->toBe(2)
        ->and($process->errors)->toHaveCount(2);

    $this->getJson("/api/trade-imports/{$process->id}")
        ->assertOk()
        ->assertJson([
            'id' => $process->id,
            'status' => 'completed_with_errors',
            'total_rows' => 3,
            'processed_rows' => 1,
            'failed_rows' => 2,
            'handled_rows' => 3,
            'progress' => 100,
            'is_terminal' => true,
            'completed_chunks' => 1,
            'errors_truncated' => false,
        ])
        ->assertJsonPath('errors.0.row_number', 3)
        ->assertJsonPath('errors.1.row_number', 4);

    $this->assertDatabaseCount('trades', 1);
    Storage::disk('test-imports')->assertMissing($process->file_path);
});

it('reports indeterminate and partial progress while an import is processing', function () {
    $process = ImportProcess::query()->create([
        'disk' => 'test-imports',
        'file_path' => 'imports/in-progress.csv',
        'status' => 'processing',
    ]);

    $this->getJson("/api/trade-imports/{$process->id}")
        ->assertOk()
        ->assertJsonPath('progress', null)
        ->assertJsonPath('is_terminal', false);

    $process->update(['total_rows' => 100]);
    ImportChunk::query()->create([
        'import_process_id' => $process->id,
        'start_offset' => 50,
        'end_offset' => 500,
        'start_line' => 2,
        'total_rows' => 35,
        'processed_rows' => 30,
        'failed_rows' => 5,
        'instrument_ids' => [],
        'completed_at' => now(),
    ]);

    $this->getJson("/api/trade-imports/{$process->id}")
        ->assertOk()
        ->assertJson([
            'id' => $process->id,
            'status' => 'processing',
            'total_rows' => 100,
            'processed_rows' => 30,
            'failed_rows' => 5,
            'handled_rows' => 35,
            'progress' => 35,
            'is_terminal' => false,
            'completed_chunks' => 1,
            'errors' => [],
            'errors_truncated' => true,
        ]);
});

it('paginates the rejected rows of an import', function () {
    $process = ImportProcess::query()->create([
        'disk' => 'test-imports',
        'file_path' => 'imports/with-many-errors.csv',
        'status' => 'completed_with_errors',
        'total_rows' => 45,
        'failed_rows' => 45,
    ]);

    foreach (range(2, 46) as $rowNumber) {
        ImportError::query()->create([
            'import_process_id' => $process->id,
            'row_number' => $rowNumber,
            'errors' => ["Invalid row {$rowNumber}"],
            'raw_data' => [(string) $rowNumber],
        ]);
    }

    $this->getJson("/api/trade-imports/{$process->id}/errors?page=2&per_page=10")
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('data.0.row_number', 12)
        ->assertJsonPath('data.9.row_number', 21)
        ->assertJson([
            'meta' => [
                'current_page' => 2,
                'last_page' => 5,
                'per_page' => 10,
                'total' => 45,
                'from' => 11,
                'to' => 20,
            ],
        ]);
});

it('validates rejected-row pagination parameters', function () {
    $process = ImportProcess::query()->create([
        'disk' => 'test-imports',
        'file_path' => 'imports/errors.csv',
    ]);

    $this->getJson("/api/trade-imports/{$process->id}/errors?page=0&per_page=101")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['page', 'per_page']);
});

it('consolidates committed chunk totals when an import fails technically', function () {
    $process = ImportProcess::query()->create([
        'disk' => 'test-imports',
        'file_path' => 'imports/failed.csv',
        'status' => 'processing',
        'total_rows' => 100,
    ]);
    ImportChunk::query()->create([
        'import_process_id' => $process->id,
        'start_offset' => 50,
        'end_offset' => 500,
        'start_line' => 2,
        'total_rows' => 35,
        'processed_rows' => 30,
        'failed_rows' => 5,
        'instrument_ids' => [],
        'completed_at' => now(),
    ]);

    app(TradeImportProgress::class)->fail($process);

    expect($process->refresh()->status)->toBe('failed')
        ->and($process->processed_rows)->toBe(30)
        ->and($process->failed_rows)->toBe(5);
});

it('generates the demo CSV from the instrument IDs currently stored in the database', function () {
    $firstInstrument = Instrument::factory()->create();
    $secondInstrument = Instrument::factory()->create();

    $response = $this->get('/api/trades/demo-csv?rows=4');

    $response
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=trades-demo.csv');

    $lines = array_values(array_filter(explode("\n", trim($response->streamedContent()))));

    expect($lines)->toHaveCount(5)
        ->and($lines[0])->toBe('instrument_id,price,quantity,executed_at')
        ->and(array_column(array_map('str_getcsv', array_slice($lines, 1)), 0))
        ->toBe([
            (string) $firstInstrument->id,
            (string) $secondInstrument->id,
            (string) $firstInstrument->id,
            (string) $secondInstrument->id,
        ]);
});

it('rejects a CSV with invalid headers before creating an import', function () {
    $response = $this->post('/api/trades/import', [
        'file' => UploadedFile::fake()->createWithContent(
            'trades.csv',
            "symbol,price,quantity,executed_at\nAAPL,100,1,2026-07-29 10:00:00"
        ),
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    $this->assertDatabaseCount('import_processes', 0);
});

it('streams rows across multiple queue chunks', function () {
    $instrument = Instrument::factory()->create();
    $rows = ['instrument_id,price,quantity,executed_at'];

    for ($index = 0; $index < 1001; $index++) {
        $rows[] = "{$instrument->id},100,2,2026-07-29 10:30:00";
    }

    $response = $this->post('/api/trades/import', [
        'file' => UploadedFile::fake()->createWithContent(
            'large-trades.csv',
            implode("\n", $rows),
        ),
    ]);

    $response
        ->assertAccepted()
        ->assertJsonPath('status', 'completed');

    $process = ImportProcess::query()->findOrFail($response->json('id'));

    expect($process->total_rows)->toBe(1001)
        ->and($process->processed_rows)->toBe(1001)
        ->and($process->failed_rows)->toBe(0)
        ->and($process->chunks)->toHaveCount(2);

    $this->assertDatabaseCount('trades', 1001);

    $hour = InstrumentStatistics::query()
        ->whereBelongsTo($instrument)
        ->where('resolution', Resolution::HOUR)
        ->sole();

    expect($hour->trades)->toBe(1001)
        ->and($hour->total_volume)->toBe(2002)
        ->and($hour->price_volume_sum)->toBe('200200');
});

it('preserves CSV row numbers across offset-based chunks and blank lines', function () {
    config(['imports.trade_csv.chunk_size' => 1]);

    $instrument = Instrument::factory()->create();
    $csv = implode("\n", [
        'instrument_id,price,quantity,executed_at',
        "{$instrument->id},100,2,2026-07-29 10:30:00",
        '',
        "{$instrument->id},100,-1,2026-07-29 10:31:00",
    ]);

    $response = $this->post('/api/trades/import', [
        'file' => UploadedFile::fake()->createWithContent('offsets.csv', $csv),
    ]);

    $response
        ->assertAccepted()
        ->assertJsonPath('status', 'completed_with_errors');

    $process = ImportProcess::query()->findOrFail($response->json('id'));

    expect($process->total_rows)->toBe(2)
        ->and($process->processed_rows)->toBe(1)
        ->and($process->failed_rows)->toBe(1)
        ->and($process->errors)->toHaveCount(1)
        ->and($process->errors->first()?->row_number)->toBe(4);
});

it('does not duplicate a committed chunk when Redis delivers it again', function () {
    $instrument = Instrument::factory()->create();
    $csv = implode("\n", [
        'instrument_id,price,quantity,executed_at',
        "{$instrument->id},100,2,2026-07-29 10:30:00",
        "{$instrument->id},100,-1,2026-07-29 10:31:00",
    ]);

    $response = $this->post('/api/trades/import', [
        'file' => UploadedFile::fake()->createWithContent('idempotent.csv', $csv),
    ]);

    $response
        ->assertAccepted()
        ->assertJsonPath('status', 'completed_with_errors');

    $process = ImportProcess::query()->findOrFail($response->json('id'));
    $chunk = ImportChunk::query()->sole();

    expect($chunk->total_rows)->toBe(2)
        ->and($chunk->processed_rows)->toBe(1)
        ->and($chunk->failed_rows)->toBe(1)
        ->and($chunk->instrument_ids)->toBe([$instrument->id])
        ->and($chunk->cache_invalidated_at)->not->toBeNull();

    Storage::disk('test-imports')->assertMissing($process->file_path);

    $cacheVersion = app(InstrumentStatsCacheVersion::class);
    $versionBeforeRecovery = $cacheVersion->current((int) $instrument->id);
    $chunk->update(['cache_invalidated_at' => null]);

    $redeliveredJob = new ProcessCsvChunkJob(
        (int) $process->getKey(),
        $chunk->start_offset,
        $chunk->end_offset,
        $chunk->start_line,
    );

    app()->call([$redeliveredJob, 'handle']);

    expect($process->refresh()->processed_rows)->toBe(1)
        ->and($process->failed_rows)->toBe(1)
        ->and($process->errors)->toHaveCount(1)
        ->and($chunk->refresh()->cache_invalidated_at)->not->toBeNull()
        ->and($cacheVersion->current((int) $instrument->id))
        ->toBe($versionBeforeRecovery + 1);

    $this->assertDatabaseCount('import_chunks', 1);
    $this->assertDatabaseCount('trades', 1);
    $this->assertDatabaseCount('import_errors', 1);

    $hour = InstrumentStatistics::query()
        ->whereBelongsTo($instrument)
        ->where('resolution', Resolution::HOUR)
        ->sole();

    expect($hour->trades)->toBe(1)
        ->and($hour->total_volume)->toBe(2)
        ->and($hour->price_volume_sum)->toBe('200');

    app()->call([$redeliveredJob, 'handle']);

    expect($cacheVersion->current((int) $instrument->id))
        ->toBe($versionBeforeRecovery + 1);
});

it('rolls back the chunk receipt and data before retrying a failed transaction', function () {
    $instrument = Instrument::factory()->create();
    $headers = 'instrument_id,price,quantity,executed_at';
    $content = $headers."\n"
        ."{$instrument->id},100,2,2026-07-29 10:30:00";
    $filePath = 'imports/transaction-retry.csv';

    Storage::disk('test-imports')->put($filePath, $content);

    $process = ImportProcess::query()->create([
        'disk' => 'test-imports',
        'file_path' => $filePath,
        'status' => 'processing',
        'total_rows' => 1,
    ]);

    $job = new ProcessCsvChunkJob(
        (int) $process->getKey(),
        strlen($headers."\n"),
        strlen($content),
        2,
    );

    $failingUpdater = Mockery::mock(InstrumentStatisticsUpdater::class);
    $failingUpdater
        ->shouldReceive('update')
        ->once()
        ->andThrow(new RuntimeException('Simulated statistics failure'));

    expect(fn () => $job->handle(
        app(TradeCsvImportValidator::class),
        $failingUpdater,
        app(InstrumentStatsCacheVersion::class),
    ))->toThrow(RuntimeException::class, 'Simulated statistics failure');

    expect($process->refresh()->processed_rows)->toBe(0)
        ->and($process->failed_rows)->toBe(0);

    $this->assertDatabaseCount('import_chunks', 0);
    $this->assertDatabaseCount('trades', 0);
    $this->assertDatabaseCount('instrument_statistics', 0);

    $job->handle(
        app(TradeCsvImportValidator::class),
        app(InstrumentStatisticsUpdater::class),
        app(InstrumentStatsCacheVersion::class),
    );

    expect($process->refresh()->processed_rows)->toBe(0)
        ->and($process->failed_rows)->toBe(0);

    $this->getJson("/api/trade-imports/{$process->id}")
        ->assertOk()
        ->assertJson([
            'processed_rows' => 1,
            'failed_rows' => 0,
            'handled_rows' => 1,
            'completed_chunks' => 1,
        ]);

    $this->assertDatabaseCount('import_chunks', 1);
    $this->assertDatabaseCount('trades', 1);
    $this->assertDatabaseCount('instrument_statistics', 3);
});

it('updates every statistics resolution and invalidates cached analytics', function () {
    $instrument = Instrument::factory()->create();
    $statsUrl = "/api/instruments/{$instrument->id}/stats?group_by=hour";

    $this->getJson($statsUrl)
        ->assertOk()
        ->assertJsonCount(0, 'statistics');

    $firstCsv = implode("\n", [
        'instrument_id,price,quantity,executed_at',
        "{$instrument->id},100,2,2026-07-29 10:15:00",
        "{$instrument->id},200,3,2026-07-29 10:45:00",
    ]);

    $this->post('/api/trades/import', [
        'file' => UploadedFile::fake()->createWithContent('first.csv', $firstCsv),
    ])
        ->assertAccepted()
        ->assertJsonPath('status', 'completed');

    expect(InstrumentStatistics::query()->count())->toBe(3);

    foreach (Resolution::cases() as $resolution) {
        $statistics = InstrumentStatistics::query()
            ->whereBelongsTo($instrument)
            ->where('resolution', $resolution)
            ->sole();

        expect($statistics->trades)->toBe(2)
            ->and($statistics->total_volume)->toBe(5)
            ->and($statistics->price_volume_sum)->toBe('800')
            ->and($statistics->min_price)->toBe(100)
            ->and($statistics->max_price)->toBe(200);
    }

    $this->getJson($statsUrl)
        ->assertOk()
        ->assertJsonPath('statistics.0.trades', 2)
        ->assertJsonPath('statistics.0.vwap', 160);

    $secondCsv = implode("\n", [
        'instrument_id,price,quantity,executed_at',
        "{$instrument->id},50,5,2026-07-29 10:30:00",
    ]);

    $this->post('/api/trades/import', [
        'file' => UploadedFile::fake()->createWithContent('second.csv', $secondCsv),
    ])
        ->assertAccepted()
        ->assertJsonPath('status', 'completed');

    expect(InstrumentStatistics::query()->count())->toBe(3);

    $hour = InstrumentStatistics::query()
        ->whereBelongsTo($instrument)
        ->where('resolution', Resolution::HOUR)
        ->sole();

    expect($hour->trades)->toBe(3)
        ->and($hour->total_volume)->toBe(10)
        ->and($hour->price_volume_sum)->toBe('1050')
        ->and($hour->min_price)->toBe(50)
        ->and($hour->max_price)->toBe(200);

    $this->getJson($statsUrl)
        ->assertOk()
        ->assertJsonPath('statistics.0.trades', 3)
        ->assertJsonPath('statistics.0.vwap', 105);
});
