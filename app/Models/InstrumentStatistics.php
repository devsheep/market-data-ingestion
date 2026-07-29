<?php

namespace App\Models;

use App\Enums\Resolution;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $instrument_id
 * @property Carbon $period
 * @property Resolution $resolution
 * @property int $trades
 * @property int $total_volume
 * @property string $price_volume_sum
 * @property int $min_price
 * @property int $max_price
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['instrument_id', 'period', 'resolution', 'trades', 'total_volume', 'price_volume_sum', 'min_price', 'max_price'])]
class InstrumentStatistics extends Model
{
    /** @return BelongsTo<Instrument, $this> */
    public function instrument(): BelongsTo
    {
        return $this->belongsTo(
            Instrument::class
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'instrument_id' => 'integer',
            'period' => 'datetime',
            'resolution' => Resolution::class,
            'trades' => 'integer',
            'total_volume' => 'integer',
            'price_volume_sum' => 'decimal:0',
            'min_price' => 'integer',
            'max_price' => 'integer',
        ];
    }
}
