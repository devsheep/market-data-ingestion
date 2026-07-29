<?php

use App\Models\Instrument;

it('returns paginated instruments and respects per_page cap', function () {
    Instrument::factory()->count(30)->create();

    $response = $this->getJson('/api/instruments?per_page=10');

    $response->assertStatus(200);
    $json = $response->json();

    expect($json['per_page'] ?? $json['meta']['per_page'] ?? null)->toBe(10)->or->toBeNull();
    // ensure items returned count is 10
    $items = $json['data'] ?? $json['items'] ?? null;
    expect(is_array($items) ? count($items) : null)->toBe(10);
});

it('can search instruments by symbol or name', function () {
    Instrument::factory()->create(['symbol' => 'ZZZ', 'name' => 'UniqueName']);
    Instrument::factory()->count(5)->create();

    $response = $this->getJson('/api/instruments?search=UniqueName');

    $response->assertStatus(200);
    $json = $response->json();

    $items = $json['data'] ?? $json['items'] ?? null;
    expect(is_array($items) ? count($items) : null)->toBe(1);
});
