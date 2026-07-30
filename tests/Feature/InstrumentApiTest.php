<?php

use App\Enums\Resolution;
use App\Models\Instrument;
use App\Models\InstrumentStatistics;

it('supports instrument CRUD through model-bound routes', function () {
    $createResponse = $this->postJson('/api/instruments', [
        'symbol' => 'aapl',
        'name' => 'Apple Inc.',
        'currency' => 'usd',
    ]);

    $createResponse
        ->assertCreated()
        ->assertJsonPath('symbol', 'AAPL')
        ->assertJsonPath('currency', 'USD');

    $instrumentId = $createResponse->json('id');

    $this->getJson("/api/instruments/{$instrumentId}")
        ->assertOk()
        ->assertJsonPath('symbol', 'AAPL');

    $this->patchJson("/api/instruments/{$instrumentId}", [
        'name' => 'Apple',
    ])
        ->assertOk()
        ->assertJsonPath('name', 'Apple');

    $this->deleteJson("/api/instruments/{$instrumentId}")
        ->assertNoContent();

    $this->getJson("/api/instruments/{$instrumentId}")
        ->assertNotFound();
});

it('returns a validation error for duplicate symbols', function () {
    Instrument::factory()->create(['symbol' => 'AAPL']);

    $this->postJson('/api/instruments', [
        'symbol' => 'aapl',
        'name' => 'Duplicate Apple',
        'currency' => 'usd',
    ])->assertUnprocessable();
});

it('returns cached pre-aggregated statistics with filters', function () {
    $instrument = Instrument::factory()->create();

    InstrumentStatistics::create([
        'instrument_id' => $instrument->id,
        'period' => '2026-07-29 10:00:00',
        'resolution' => Resolution::HOUR,
        'trades' => 2,
        'total_volume' => 10,
        'price_volume_sum' => 2000,
        'min_price' => 150,
        'max_price' => 250,
    ]);

    $this->getJson(
        "/api/instruments/{$instrument->id}/stats?group_by=hour&from=2026-07-29%2009:00:00&to=2026-07-29%2011:00:00"
    )
        ->assertOk()
        ->assertJsonPath('instrument', $instrument->symbol)
        ->assertJsonPath(
            'statistics.0.period',
            '2026-07-29T10:00:00+00:00',
        )
        ->assertJsonPath('statistics.0.trades', 2)
        ->assertJsonPath('statistics.0.vwap', 200);
});

it('treats a date-only upper bound as the end of that day', function () {
    $instrument = Instrument::factory()->create();

    InstrumentStatistics::create([
        'instrument_id' => $instrument->id,
        'period' => '2026-07-29 23:00:00',
        'resolution' => Resolution::HOUR,
        'trades' => 1,
        'total_volume' => 1,
        'price_volume_sum' => 100,
        'min_price' => 100,
        'max_price' => 100,
    ]);

    $this->getJson(
        "/api/instruments/{$instrument->id}/stats?group_by=hour&to=2026-07-29"
    )
        ->assertOk()
        ->assertJsonCount(1, 'statistics');
});

it('rejects unsupported statistics resolutions', function () {
    $instrument = Instrument::factory()->create();

    $this->getJson("/api/instruments/{$instrument->id}/stats?group_by=minute")
        ->assertUnprocessable();
});
