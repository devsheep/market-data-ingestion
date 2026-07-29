<?php

namespace App\Actions;

use App\DTO\InstrumentsStatsFilter;
use App\Models\Instrument;
use App\Services\InstrumentsStatsService;
use App\Services\InstrumentStatsCacheVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class InstrumentsStatsAction
{
    public function __construct(
        private InstrumentsStatsService $statsService,
        private InstrumentStatsCacheVersion $cacheVersion,
    ) {}

    /**
     * @return list<array{
     *     period: Carbon,
     *     trades: int,
     *     volume: int,
     *     min_price: int,
     *     max_price: int,
     *     vwap: float|null
     * }>
     */
    public function execute(
        Instrument $instrument,
        InstrumentsStatsFilter $filter
    ): array {
        return Cache::remember(
            $this->cacheKey($instrument, $filter),
            now()->addMinutes(10),
            fn (): array => $this->statsService->get($instrument, $filter),
        );
    }

    private function cacheKey(
        Instrument $instrument,
        InstrumentsStatsFilter $filter
    ): string {
        return implode(':', [
            'instrument_stats',
            (string) $instrument->getKey(),
            (string) $this->cacheVersion->current((int) $instrument->getKey()),
            $filter->from?->toISOString() ?? 'none',
            $filter->to?->toISOString() ?? 'none',
            $filter->groupBy->value,
        ]);
    }
}
