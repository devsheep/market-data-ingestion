<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Events\Dispatchable;

use App\Models\Trade;

class ProcessCsvChunkJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public array $trades) {}

    public function handle()
    {
        $trades = [];

        foreach ($this->trades as $trade) {

            $trades[] = [
                'instrument_id' => $trade[0],
                'price' => $trade[1],
                'quantity' => $trade[2],
                'executed_at' => $trade[3],
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        Trade::insert($trades);
    }
}