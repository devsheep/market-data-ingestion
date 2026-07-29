<?php

namespace App\Services\Csv;

use Illuminate\Support\Facades\Log;
use RuntimeException;

class TradeCsvImportValidator
{
    public function validateHeaders(
        $reader,
        array $expectedHeaders
    ): void {

        $headersFromFile = array_keys(
            $reader->fetchOne()
        );


        if ($expectedHeaders !== $headersFromFile) {

            Log::error('CSV header mismatch', [
                'expected' => $expectedHeaders,
                'actual' => $headersFromFile,
            ]);


            throw new RuntimeException(
                'CSV headers are not valid'
            );
        }
    }


    public function validateRow(
        array $row,
        int $line
    ): void {

        $this->validateRequiredFields(
            $row,
            $line
        );


        $this->validateInstrumentId(
            $row,
            $line
        );


        $this->validatePrice(
            $row,
            $line
        );


        $this->validateQuantity(
            $row,
            $line
        );


        $this->validateExecutedAt(
            $row,
            $line
        );
    }


    private function validateRequiredFields(
        array $row,
        int $line
    ): void {

        foreach ($row as $field => $value) {

            if ($value === null || $value === '') {

                throw new RuntimeException(
                    "Empty value for {$field} at line {$line}"
                );
            }
        }
    }


    private function validateInstrumentId(
        array $row,
        int $line
    ): void {

        if (!is_numeric($row['instrument_id'])) {

            throw new RuntimeException(
                "Invalid instrument_id at line {$line}"
            );
        }
    }


    private function validatePrice(
        array $row,
        int $line
    ): void {

        if (!is_numeric($row['price'])) {

            throw new RuntimeException(
                "Invalid price at line {$line}"
            );
        }
    }


    private function validateQuantity(
        array $row,
        int $line
    ): void {

        if (
            !is_numeric($row['quantity']) ||
            $row['quantity'] < 0
        ) {

            throw new RuntimeException(
                "Invalid quantity at line {$line}"
            );
        }
    }


    private function validateExecutedAt(
        array $row,
        int $line
    ): void {

        if (!strtotime($row['executed_at'])) {

            throw new RuntimeException(
                "Invalid executed_at at line {$line}"
            );
        }
    }
}