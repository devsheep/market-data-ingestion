<?php

namespace App\Services;

use App\Enums\Resolution;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InstrumentStatisticsUpdater
{
    private const UPSERT_CHUNK_SIZE = 50;

    /**
     * @param  list<array{
     *     instrument_id: int,
     *     price: int,
     *     quantity: int,
     *     executed_at: string,
     *     created_at: string,
     *     updated_at: string
     * }>  $trades
     */
    public function update(array $trades): void
    {
        if ($trades === []) {
            return;
        }

        foreach (array_chunk($this->aggregate($trades), self::UPSERT_CHUNK_SIZE) as $rows) {
            DB::table('instrument_statistics')->upsert(
                $rows,
                ['instrument_id', 'period', 'resolution'],
                $this->updateExpressions(),
            );
        }
    }

    /**
     * @param  list<array{
     *     instrument_id: int,
     *     price: int,
     *     quantity: int,
     *     executed_at: string,
     *     created_at: string,
     *     updated_at: string
     * }>  $trades
     * @return list<array{
     *     instrument_id: int,
     *     period: string,
     *     resolution: string,
     *     trades: int,
     *     total_volume: int,
     *     price_volume_sum: numeric-string,
     *     min_price: int,
     *     max_price: int,
     *     created_at: string,
     *     updated_at: string
     * }>
     */
    private function aggregate(array $trades): array
    {
        /** @var array<string, array{
         *     instrument_id: int,
         *     period: string,
         *     resolution: string,
         *     trades: int,
         *     total_volume: int,
         *     price_volume_sum: numeric-string,
         *     min_price: int,
         *     max_price: int,
         *     created_at: string,
         *     updated_at: string
         * }> $aggregates
         */
        $aggregates = [];
        $now = now()->toDateTimeString();

        foreach ($trades as $trade) {
            $executedAt = CarbonImmutable::createFromFormat(
                'Y-m-d H:i:s',
                $trade['executed_at'],
            );

            if ($executedAt === null) {
                throw new RuntimeException('Unable to aggregate an invalid trade datetime');
            }

            $priceVolume = bcmul(
                (string) $trade['price'],
                (string) $trade['quantity'],
                0,
            );

            foreach (Resolution::cases() as $resolution) {
                $period = $this->period($executedAt, $resolution);
                $key = implode(':', [
                    (string) $trade['instrument_id'],
                    $resolution->value,
                    $period,
                ]);

                if (! isset($aggregates[$key])) {
                    $aggregates[$key] = [
                        'instrument_id' => $trade['instrument_id'],
                        'period' => $period,
                        'resolution' => $resolution->value,
                        'trades' => 1,
                        'total_volume' => $trade['quantity'],
                        'price_volume_sum' => $priceVolume,
                        'min_price' => $trade['price'],
                        'max_price' => $trade['price'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    continue;
                }

                $aggregates[$key]['trades']++;
                $aggregates[$key]['total_volume'] += $trade['quantity'];
                $aggregates[$key]['price_volume_sum'] = bcadd(
                    $aggregates[$key]['price_volume_sum'],
                    $priceVolume,
                    0,
                );
                $aggregates[$key]['min_price'] = min(
                    $aggregates[$key]['min_price'],
                    $trade['price'],
                );
                $aggregates[$key]['max_price'] = max(
                    $aggregates[$key]['max_price'],
                    $trade['price'],
                );
            }
        }

        ksort($aggregates);

        return array_values($aggregates);
    }

    private function period(
        CarbonImmutable $executedAt,
        Resolution $resolution
    ): string {
        return (match ($resolution) {
            Resolution::HOUR => $executedAt->startOfHour(),
            Resolution::DAY => $executedAt->startOfDay(),
            Resolution::MONTH => $executedAt->startOfMonth(),
        })->format('Y-m-d H:i:s');
    }

    /** @return array<string, Expression> */
    private function updateExpressions(): array
    {
        $connection = DB::connection();

        return match ($connection->getDriverName()) {
            'mysql' => [
                'trades' => $connection->raw(
                    '`instrument_statistics`.`trades` + values(`trades`)'
                ),
                'total_volume' => $connection->raw(
                    '`instrument_statistics`.`total_volume` + values(`total_volume`)'
                ),
                'price_volume_sum' => $connection->raw(
                    '`instrument_statistics`.`price_volume_sum` + values(`price_volume_sum`)'
                ),
                'min_price' => $connection->raw(
                    'least(`instrument_statistics`.`min_price`, values(`min_price`))'
                ),
                'max_price' => $connection->raw(
                    'greatest(`instrument_statistics`.`max_price`, values(`max_price`))'
                ),
                'updated_at' => $connection->raw('values(`updated_at`)'),
            ],
            'sqlite' => [
                'trades' => $connection->raw(
                    '"instrument_statistics"."trades" + "excluded"."trades"'
                ),
                'total_volume' => $connection->raw(
                    '"instrument_statistics"."total_volume" + "excluded"."total_volume"'
                ),
                'price_volume_sum' => $connection->raw(
                    '"instrument_statistics"."price_volume_sum" + "excluded"."price_volume_sum"'
                ),
                'min_price' => $connection->raw(
                    'min("instrument_statistics"."min_price", "excluded"."min_price")'
                ),
                'max_price' => $connection->raw(
                    'max("instrument_statistics"."max_price", "excluded"."max_price")'
                ),
                'updated_at' => $connection->raw('"excluded"."updated_at"'),
            ],
            default => throw new RuntimeException(
                'Instrument statistics updates require MySQL or SQLite'
            ),
        };
    }
}
