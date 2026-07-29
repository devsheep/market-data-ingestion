<?php

namespace App\DTO;

class InstrumentFilter
{
    public function __construct(
        public ?string $search,
        public int $perPage = 15,
        public ?string $orderBy = null,
        public ?string $direction = null
    ) {}
}
