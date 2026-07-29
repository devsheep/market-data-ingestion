<?php

namespace App\Actions;

use App\DTO\InstrumentStatsFilter;
use App\Models\Instrument;
use App\Services\InstrumentStatsService;
use Illuminate\Support\Facades\Cache;

class InstrumentsStatsAction
{
    public function __construct(
        private InstrumentStatsService $statsService
    ) {}

    public function execute(
        Instrument $instrument,
        InstrumentStatsFilter $filter
    ): array {
        $key = $this->cacheKey(
            $instrument,
            $filter
        );


        return Cache::remember(
            $key,
            now()->addMinutes(10),
            function () use (
                $instrument,
                $filter
            ) {

                return $this->calculator
                    ->calculate(
                        $instrument,
                        $filter
                    );
            }
        );
    }

    private function cacheKey(
        Instrument $instrument,
        InstrumentStatsFilter $filter
    ): string {

        return implode(':', [

            'instrument_stats',

            $instrument->id,

            $filter->from?->format('Y-m-d')
                ?? 'none',

            $filter->to?->format('Y-m-d')
                ?? 'none',

            $filter->groupBy
                ?? 'none'

        ]);
    }
}

