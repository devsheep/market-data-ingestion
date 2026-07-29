<?php

use Illuminate\Support\Facades\DB;

test('uses the isolated SQLite database', function () {
    expect(DB::getDefaultConnection())->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))->toBe(':memory:');
});

test('returns a successful response', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
});
