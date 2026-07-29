<?php

namespace App\Queries;

use App\DTO\InstrumentFilter;
use App\Models\Instrument;
use Illuminate\Database\Eloquent\Builder;

class InstrumentQuery
{
    /** @return Builder<Instrument> */
    public function build(InstrumentFilter $filters): Builder
    {
        $query = Instrument::query();

        if ($filters->search) {
            $search = $filters->search;
            $query->where(function (Builder $q) use ($search) {
                $q->where('symbol', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        if ($filters->orderBy) {
            $direction = $filters->direction === 'desc' ? 'desc' : 'asc';
            $query->orderBy($filters->orderBy, $direction);
        }

        return $query;
    }
}
