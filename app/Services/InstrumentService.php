<?php

namespace App\Services;

use App\DTO\InstrumentFilter;
use App\Models\Instrument;
use App\Queries\InstrumentQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class InstrumentService
{
    public function __construct(
        private InstrumentQuery $query
    ) {}

    /** @return LengthAwarePaginator<int, Instrument> */
    public function search(InstrumentFilter $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) $filters->perPage, 100));

        return $this->query
            ->build($filters)
            ->paginate($perPage);
    }
}
