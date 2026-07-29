<?php

namespace App\DTO;

class InstrumentStatsFilter
{
    public function __construct(
        public readonly $from,
        public readonly $to,
        public readonly $groupBy
    ) {}
}