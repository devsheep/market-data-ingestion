<?php

use App\Models\ImportProcess;
use App\Models\Instrument;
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

    $this->assertDatabaseCount('trades', 1);
    Storage::disk('test-imports')->assertMissing($process->file_path);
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
