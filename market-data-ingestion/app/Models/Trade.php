<?php

namespace App\Models;

use Database\Factories\TradeFactory;
use Illuminate\Database\Eloquent\Attributes\CastWith;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $instrument_id
 * @property int $price
 * @property int $quantity
 * @property Carbon $executed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['instrument_id', 'price', 'quantity', 'executed_at'])]
class Trade extends Model
{
    /** @use HasFactory<TradeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'instrument_id' => 'integer',
            'price' => 'integer',
            'quantity' => 'integer',
            'executed_at' => 'datetime',
        ];
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }
}
