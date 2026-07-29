<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

class InstrumentStatsCacheVersion
{
    public function current(int $instrumentId): int
    {
        $version = Cache::get($this->key($instrumentId), 0);

        if (is_int($version)) {
            return $version;
        }

        if (is_string($version) && ctype_digit($version)) {
            return intval($version);
        }

        throw new RuntimeException('Instrument statistics cache version must be an integer');
    }

    /** @param list<int> $instrumentIds */
    public function invalidate(array $instrumentIds): void
    {
        foreach (array_unique($instrumentIds) as $instrumentId) {
            Cache::increment($this->key($instrumentId));
        }
    }

    private function key(int $instrumentId): string
    {
        return "instrument_stats_version:{$instrumentId}";
    }
}
