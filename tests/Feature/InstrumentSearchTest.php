<?php

use App\Models\Instrument;

it('returns paginated instruments and respects per_page cap', function () {
    Instrument::factory()->count(30)->create();

    $response = $this->getJson('/api/instruments?per_page=10');

    $response->assertStatus(200);
    $json = $response->json();

    expect($json['per_page'])->toBe(10)
        ->and($json['data'])->toHaveCount(10);
});

it('can search instruments by symbol or name', function () {
    Instrument::factory()->create(['symbol' => 'ZZZ', 'name' => 'UniqueName']);
    Instrument::factory()->count(5)->create();

    $response = $this->getJson('/api/instruments?search=UniqueName');

    $response->assertStatus(200);
    $json = $response->json();

    expect($json['data'])->toHaveCount(1)
        ->and($json['data'][0]['symbol'])->toBe('ZZZ');
});
