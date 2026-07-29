<?php

namespace App\Services;

use App\Queries\InstrumentQuery;
use App\DTO\InstrumentFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class InstrumentService
{
    public function __construct(
        private InstrumentQuery $query
    ){}

    /**
     * Search instruments using provided filters and return a paginator.
     *
     * @param InstrumentFilter $filters
     * @return LengthAwarePaginator
     */
    public function search(InstrumentFilter $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) $filters->perPage, 100));

        return $this->query
            ->build($filters)
            ->paginate($perPage);
    }
}