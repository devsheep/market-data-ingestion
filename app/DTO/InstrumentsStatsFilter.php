<?php

namespace App\DTO;

use App\Enums\Resolution;
use Carbon\Carbon;

class InstrumentsStatsFilter
{
    public function __construct(
        public ?Carbon $from,
        public ?Carbon $to,
        public Resolution $groupBy
    ) {}
}
