<?php

namespace App\Jobs;

use Bus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Events\Dispatchable;

use App\Models\ImportProcess;

class ImportCsvJob implements ShouldQueue
{
     use Dispatchable, Queueable;

    public function __construct(public ImportProcess $importProcess) {}

    public function handle()
    {
        $file = fopen(storage_path('app/' . $this->importProcess->file_path), 'r');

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
