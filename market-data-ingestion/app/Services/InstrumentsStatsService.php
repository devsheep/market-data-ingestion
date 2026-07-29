<?php

namespace App\Services;

use App\DTO\InstrumentsStatsFilter;
use App\Models\Instrument;
use Illuminate\Support\Facades\Cache;

class InstrumentsStatsService
{
    public function get(
        Instrument $instrument,
        InstrumentsStatsFilter $filter
    ): array {

        $cacheKey =
            "instrument:"
            .$instrument->id
            .":stats:"
            . $filter->groupBy->value;


        $statistics = Cache::remember(
            $cacheKey,
            now()->addHours(6),
            function () use (
                $instrument,
                $filter
            ) {

                return $instrument
                    ->statistics()
                    ->where(
                        'resolution',
                        $filter->groupBy->value
                    )
                    ->orderBy('period')
                    ->get();
            }
        );

        return $statistics

            ->when(
                $filter->from,
                fn($collection) =>
                    $collection->where(
                        'period',
                        '>=',
                        $filter->from
                    )
            )

            ->when(
                $filter->to,
                fn($collection) =>
                    $collection->where(
                        'period',
                        '<=',
                        $filter->to
                    )
            )

            ->map(function ($row) {

                return [

                    'period' =>
                        $row->period,

                    'trades' =>
                        $row->trades,

                    'volume' =>
                        $row->total_volume,

                    'min_price' =>
                        $row->min_price,

                    'max_price' =>
                        $row->max_price,

                    'vwap' => $row->total_volume > 0
                        ? $row->price_volume_sum / $row->total_volume
                        : null,
                ];

            })
            ->values()
            
            ->all();
    }
}