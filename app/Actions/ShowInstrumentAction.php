<?php

namespace App\Actions;

use App\Models\Instrument;

class ShowInstrumentAction
{
    /**
     * @return array{
     *     id: int,
     *     symbol: string,
     *     name: string,
     *     currency: string,
     *     created_at: string|null,
     *     updated_at: string|null
     * }
     */
    public function execute(Instrument $instrument): array
    {
        return [
            'id' => $instrument->id,
            'symbol' => $instrument->symbol,
            'name' => $instrument->name,
            'currency' => $instrument->currency,
            'created_at' => $instrument->created_at?->toIsoString(),
            'updated_at' => $instrument->updated_at?->toIsoString(),
        ];
    }
}
