<?php

namespace App\Models;

use App\Models\Instrument;
use App\Enums\Resolution;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
    use HasFactory;

    protected $casts = [
        'price_volume_sum' => 'decimal:4',
        'period' => 'datetime'
    ];

    public function instrument()
    {
        return $this->belongsTo(
            Instrument::class
        );
    }
}