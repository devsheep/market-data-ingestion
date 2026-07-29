<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class InstrumentStatsCacheVersion
{
    public function current(int $instrumentId): int
    {
        return (int) Cache::get($this->key($instrumentId), 0);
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
