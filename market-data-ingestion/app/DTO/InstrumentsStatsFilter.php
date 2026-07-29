<?php

namespace App\DTO;

use Carbon\Carbon;
use App\Enums\Resolution;

class InstrumentsStatsFilter
{
    public function __construct(
        public ?Carbon $from,
        public ?Carbon $to,
        public Resolution $groupBy
    ) {}
}