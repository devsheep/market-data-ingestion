<?php

namespace App\Services\Csv;

use InvalidArgumentException;
use RuntimeException;

class TradeDemoCsvWriter
{
    /**
     * @param  resource  $stream
     * @param  list<int>  $instrumentIds
     * @return array{invalid_instruments: int, invalid_quantities: int}
     */
    public function write($stream, array $instrumentIds, int $rows): array
    {
        if ($instrumentIds === []) {
            throw new InvalidArgumentException('At least one instrument ID is required');
        }

        if ($rows < 1) {
            throw new InvalidArgumentException('The row count must be positive');
        }

        if (fputcsv(
            $stream,
            ['instrument_id', 'price', 'quantity', 'executed_at'],
            ',',
            '"',
            '',
        ) === false) {
            throw new RuntimeException('Unable to write the CSV header');
        }

        $invalidInstrumentRows = 0;
        $invalidQuantityRows = 0;
        $startTimestamp = gmmktime(0, 0, 0, 7, 1, 2026);
        $invalidInstrumentId = max($instrumentIds) + 1;
        $instrumentCount = count($instrumentIds);

        for ($index = 1; $index <= $rows; $index++) {
            $instrumentId = $instrumentIds[($index - 1) % $instrumentCount];
            $quantity = (($index - 1) % 75) + 1;

            if ($index % 997 === 0) {
                $instrumentId = $invalidInstrumentId;
                $invalidInstrumentRows++;
            }

            if ($index % 1499 === 0) {
                $quantity *= -1;
                $invalidQuantityRows++;
            }

            if (fputcsv(
                $stream,
                [
                    $instrumentId,
                    10000 + (($index * 37) % 25000),
                    $quantity,
                    gmdate('Y-m-d H:i:s', $startTimestamp + (($index - 1) * 60)),
                ],
                ',',
                '"',
                '',
            ) === false) {
                throw new RuntimeException("Unable to write CSV row {$index}");
            }
        }

        return [
            'invalid_instruments' => $invalidInstrumentRows,
            'invalid_quantities' => $invalidQuantityRows,
        ];
    }
}
