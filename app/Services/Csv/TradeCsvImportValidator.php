<?php

namespace App\Services\Csv;

use Carbon\CarbonImmutable;
use RuntimeException;
use Throwable;

class TradeCsvImportValidator
{
    /** @var list<string> */
    public const HEADERS = [
        'instrument_id',
        'price',
        'quantity',
        'executed_at',
    ];

    /**
     * @param  list<string|null>  $headers
     * @param  list<string>  $expectedHeaders
     */
    public function validateHeaders(
        array $headers,
        array $expectedHeaders = self::HEADERS
    ): void {
        $normalizedHeaders = array_map(
            static fn (?string $header): string => trim((string) $header),
            $headers,
        );

        if (isset($normalizedHeaders[0])) {
            $normalizedHeaders[0] = ltrim($normalizedHeaders[0], "\xEF\xBB\xBF");
        }

        if ($normalizedHeaders !== $expectedHeaders) {
            throw new RuntimeException('CSV headers are not valid');
        }
    }

    /**
     * @param  list<string|null>  $row
     * @return array{instrument_id: int, price: int, quantity: int, executed_at: string}
     */
    public function normalizeRow(array $row, int $line): array
    {
        if (count($row) !== count(self::HEADERS)) {
            throw new RuntimeException("Invalid column count at line {$line}");
        }

        $values = array_map(
            static fn (?string $value): string => trim((string) $value),
            $row,
        );

        foreach ($values as $index => $value) {
            if ($value === '') {
                throw new RuntimeException(
                    sprintf('Empty value for %s at line %d', self::HEADERS[$index], $line)
                );
            }
        }

        return [
            'instrument_id' => $this->positiveInteger($values[0], 'instrument_id', $line),
            'price' => $this->positiveInteger($values[1], 'price', $line),
            'quantity' => $this->positiveInteger($values[2], 'quantity', $line),
            'executed_at' => $this->dateTime($values[3], $line),
        ];
    }

    private function positiveInteger(string $value, string $field, int $line): int
    {
        $parsed = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if ($parsed === false) {
            throw new RuntimeException("Invalid {$field} at line {$line}");
        }

        return $parsed;
    }

    private function dateTime(string $value, int $line): string
    {
        try {
            return CarbonImmutable::parse($value)->format('Y-m-d H:i:s');
        } catch (Throwable) {
            throw new RuntimeException("Invalid executed_at at line {$line}");
        }
    }
}
