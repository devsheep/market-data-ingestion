<?php

namespace App\Queries;

use App\Models\Instrument;
use App\DTO\InstrumentFilter;
use Illuminate\Database\Eloquent\Builder;

class InstrumentQuery
{
    /**
     * Build the query for instruments based on filters.
     *
     * @param InstrumentFilter $filters
     * @return Builder
     */
    public function build(InstrumentFilter $filters): Builder
    {
        $query = Instrument::query();

        if ($filters->search) {
            $search = $filters->search;
            $query->where(function(Builder $q) use ($search) {
                $q->where('symbol','like',"%{$search}%")
                  ->orWhere('name','like',"%{$search}%");
            });
        }

        if ($filters->orderBy) {
            $query->orderBy($filters->orderBy, $filters->direction ?? 'asc');
        }

        return $query;
    }
}