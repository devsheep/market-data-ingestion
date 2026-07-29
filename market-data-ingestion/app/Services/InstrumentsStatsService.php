<?php

namespace App\Services;

use App\DTO\InstrumentStatsFilter;
use App\Models\Instrument;

class InstrumentStatsService
{
    public function getStats(
        Instrument $instrument,
        InstrumentStatsFilter $filter
    ): array {

        $query = $instrument
            ->trades()
            ->when(
                $filter->from,
                fn($q) =>
                    $q->where(
                        'executed_at',
                        '>=',
                        $filter->from
                    )
            )
            ->when(
                $filter->to,
                fn($q) =>
                    $q->where(
                        'executed_at',
                        '<=',
                        $filter->to
                    )
            );


        if ($filter->groupBy) {
            return $this->grouped(
                $query,
                $filter->groupBy
            );
        }

        return [
            $this->aggregate($query)
        ];
    }



    private function aggregate($query)
    {
        return $query
            ->selectRaw('

                COUNT(*) as trades,

                SUM(quantity)
                    as total_volume,

                MIN(price)
                    as min_price,

                MAX(price)
                    as max_price,

                AVG(price)
                    as avg_price,

                SUM(price * quantity)
                    /
                NULLIF(SUM(quantity),0)
                    as vwap

            ')
            ->first();
    }

    private function grouped(
        $query,
        string $group
    ) {

        $dateExpression = match($group) {

            'day' =>
                "DATE(executed_at)",

            'month' =>
                "DATE_FORMAT(
                    executed_at,
                    '%Y-%m'
                )",

            'hour' =>
                "DATE_FORMAT(
                    executed_at,
                    '%Y-%m-%d %H:00:00'
                )",
        };

        return $query->selectRaw("
                {$dateExpression}
                as period,

                COUNT(*) as trades,

                SUM(quantity)
                    as total_volume,

                MIN(price)
                    as min_price,

                MAX(price)
                    as max_price,

                AVG(price)
                    as avg_price,

                SUM(price * quantity)
                /
                NULLIF(SUM(quantity),0)
                    as vwap
            ")

            ->groupByRaw($dateExpression)

            ->orderBy('period')

            ->get();
    }
}