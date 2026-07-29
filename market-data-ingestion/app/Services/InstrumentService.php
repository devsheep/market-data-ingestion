<?php

namespace App\Services;

use App\Queries\InstrumentQuery;
use App\DTO\InstrumentFilter;

class InstrumentService
{
    public function __construct(
        private InstrumentQuery $query
    ){}

    /**
     * Search instruments using provided filters and return a paginator.
     *
     * @param array $filters
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function search(InstrumentFilter $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $perPage = max(1, min((int) $filters->perPage, 100));

        return $this->query
            ->build($filters)
            ->paginate($perPage);
    }
}