<?php

namespace App\Actions;

use App\Http\Requests\TradeImportRequest;
use App\Jobs\ImportCsvJob;
use App\Models\ImportProcess;
use App\Services\Csv\TradeCsvImportValidator;
use App\Services\TradeImportProgress;
use Illuminate\Bus\Batch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ImportTradesAction
{
    public function __construct(
        private TradeCsvImportValidator $validator
    ) {}

    public function execute(TradeImportRequest $request): ImportProcess
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $this->validateHeaders($file);

        $disk = config('filesystems.default', 'local');

        if (! is_string($disk) || $disk === '') {
            throw new RuntimeException('Default filesystem disk must be a non-empty string');
        }

        $filePath = Storage::disk($disk)->putFileAs(
            'imports',
            $file,
            Str::uuid().'.csv',
        );

        if ($filePath === false) {
            throw new RuntimeException('Unable to store the CSV file');
        }

        $importProcess = ImportProcess::create([
            'user_id' => $request->user()?->getKey(),
            'disk' => $disk,
            'status' => 'pending',
            'file_path' => $filePath,
        ]);

        try {
            $this->dispatchBatch($importProcess);
        } catch (Throwable $exception) {
            $importProcess->update(['status' => 'failed']);
            Storage::disk($disk)->delete($filePath);

            throw $exception;
        }

        return $importProcess->refresh();
    }

    private function validateHeaders(UploadedFile $file): void
    {
        $headers = $this->readHeaders($file);

        try {
            $this->validator->validateHeaders($headers);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'file' => $exception->getMessage(),
            ]);
        }
    }

    /** @return list<string|null> */
    private function readHeaders(UploadedFile $file): array
    {
        $stream = fopen($file->getRealPath(), 'r');

        if ($stream === false) {
            throw new RuntimeException('Unable to read the CSV file');
        }

        try {
            $headers = fgetcsv($stream, null, ',', '"', '');

            if ($headers === false) {
                throw new RuntimeException('CSV file is empty');
            }

            return $headers;
        } finally {
            fclose($stream);
        }
    }

    private function dispatchBatch(ImportProcess $importProcess): void
    {
        $importProcessId = $importProcess->id;
        $queue = config('imports.trade_csv.queue', 'trade-imports');

        if (! is_string($queue) || $queue === '') {
            throw new RuntimeException('Trade import queue must be a non-empty string');
        }

        Bus::batch([
            new ImportCsvJob($importProcessId),
        ])
            ->name("Trade CSV import {$importProcessId}")
            ->onQueue($queue)
            ->then(function (Batch $batch) use ($importProcessId): void {
                $process = ImportProcess::find($importProcessId);

                if ($process === null) {
                    return;
                }

                app(TradeImportProgress::class)->complete($process);
            })
            ->catch(function (Batch $batch, Throwable $exception) use ($importProcessId): void {
                $process = ImportProcess::find($importProcessId);

                if ($process !== null) {
                    app(TradeImportProgress::class)->fail($process);
                }
            })
            ->finally(function (Batch $batch) use ($importProcessId): void {
                $process = ImportProcess::find($importProcessId);

                if ($process !== null) {
                    Storage::disk($process->disk)->delete($process->file_path);
                }
            })
            ->dispatch();
    }
}
