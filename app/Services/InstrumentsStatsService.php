<?php

namespace App\Services;

use App\DTO\InstrumentsStatsFilter;
use App\Models\Instrument;
use App\Models\InstrumentStatistics;
use Carbon\Carbon;

class InstrumentsStatsService
{
    /**
     * @return list<array{
     *     period: \Illuminate\Support\Carbon,
     *     trades: int,
     *     volume: int,
     *     min_price: int,
     *     max_price: int,
     *     vwap: float|null
     * }>
     */
    public function get(
        Instrument $instrument,
        InstrumentsStatsFilter $filter
    ): array {
        $statistics = $instrument
            ->statistics()
            ->where('resolution', $filter->groupBy->value)
            ->when(
                $filter->from,
                fn ($query, Carbon $from) => $query->where('period', '>=', $from),
            )
            ->when(
                $filter->to,
                fn ($query, Carbon $to) => $query->where('period', '<=', $to),
            )
            ->orderBy('period')
            ->get()
            ->map(
                /** @return array{period: \Illuminate\Support\Carbon, trades: int, volume: int, min_price: int, max_price: int, vwap: float|null} */
                function (InstrumentStatistics $row): array {
                    return [
                        'period' => $row->period,
                        'trades' => $row->trades,
                        'volume' => $row->total_volume,
                        'min_price' => $row->min_price,
                        'max_price' => $row->max_price,
                        'vwap' => $row->total_volume > 0
                            ? (float) $row->price_volume_sum / $row->total_volume
                            : null,
                    ];
                }
            )
            ->values()
            ->all();

        return array_values($statistics);
    }
}
