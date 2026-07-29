<?php

namespace App\Actions;

use App\DTO\InstrumentsStatsFilter;
use App\Models\Instrument;
use App\Services\InstrumentsStatsService;
use Illuminate\Support\Facades\Cache;

class InstrumentsStatsAction
{
    public function __construct(
        private InstrumentsStatsService $statsService
    ) {}

    public function execute(
        Instrument $instrument,
        InstrumentsStatsFilter $filter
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

                return $this->statsService
                    ->get(
                        $instrument,
                        $filter
                    );
            }
        );
    }

    private function cacheKey(
        Instrument $instrument,
        InstrumentsStatsFilter $filter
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

