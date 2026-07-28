<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ImportCsvJob implements ShouldQueue
{
     use Dispatchable, Queueable;

    public function __construct(public string $path ) {}

    public function handle()
    {
        $file = fopen(storage_path('app/' . $this->path), 'r');

        $jobs = [];
        $chunk = [];

        while (($row = fgetcsv($file)) !== false) {

            $chunk[] = $row;

            if (count($chunk) === 1000) {

                $jobs[] = new ProcessCsvChunkJob($chunk);

                $chunk = [];
            }
        }

        if (!empty($chunk)) {
            $jobs[] = new ProcessCsvChunkJob($chunk);
        }

        fclose($file);

        Bus::batch($jobs)
            ->name('Import CSV')
            ->dispatch();
    }
}
