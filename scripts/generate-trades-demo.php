#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Models\Instrument;
use App\Services\Csv\TradeDemoCsvWriter;
use Illuminate\Contracts\Console\Kernel;

$outputPath = $argv[1] ?? null;
$requestedRows = $argv[2] ?? null;

if ($outputPath === null || $requestedRows === null) {
    fwrite(STDERR, "Usage: php scripts/generate-trades-demo.php <output.csv> <rows>\n");

    exit(1);
}

$rows = filter_var($requestedRows, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if (! is_int($rows)) {
    fwrite(STDERR, "The row count must be a positive integer.\n");

    exit(1);
}

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$instrumentIds = Instrument::query()
    ->orderBy('id')
    ->pluck('id')
    ->map(static fn (mixed $id): int => (int) $id)
    ->values()
    ->all();

if ($instrumentIds === []) {
    fwrite(STDERR, "No instruments found. Run the instrument seeder first.\n");

    exit(1);
}

$outputDirectory = dirname($outputPath);

if (! is_dir($outputDirectory)
    && ! mkdir($outputDirectory, 0755, true)
    && ! is_dir($outputDirectory)) {
    fwrite(STDERR, "Unable to create output directory {$outputDirectory}.\n");

    exit(1);
}

$stream = fopen($outputPath, 'wb');

if ($stream === false) {
    fwrite(STDERR, "Unable to open {$outputPath} for writing.\n");

    exit(1);
}

try {
    $summary = $app->make(TradeDemoCsvWriter::class)
        ->write($stream, $instrumentIds, $rows);
} finally {
    fclose($stream);
}

fwrite(
    STDOUT,
    implode(PHP_EOL, [
        "Generated {$rows} trade rows in {$outputPath}.",
        'Instrument IDs: '.implode(', ', $instrumentIds).'.',
        "Invalid instruments: {$summary['invalid_instruments']}.",
        "Invalid quantities: {$summary['invalid_quantities']}.",
    ]).PHP_EOL,
);
