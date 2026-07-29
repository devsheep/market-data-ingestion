<?php

namespace App\Actions;

use App\Jobs\ImportCsvJob;
use App\Models\ImportProcess;
use App\Http\Requests\TradeImportRequest;
use App\Services\Csv\TradeCsvImportValidator;
use Dotenv\Store\File\Reader;
use Illuminate\Container\Attributes\Storage;
use Str;

class ImportTradesAction
{
    public function __construct(
        private TradeCsvImportValidator $validator
    ) { }

    public function execute(TradeImportRequest $request): array
    {
        $disk = config('filesystems.default', 'local');
        $filePath = 'imports/' . Str::uuid() . '.csv';
        Storage::disk($disk)->putFileAs(
            '',
            $request->file('file')->getClientOriginalName(),
            $filePath
        );
        
        $importProcess = ImportProcess::create([
            'id' => uniqid(),
            'user_id' => $request->user()->id,
            'disk' => $disk,
            'status' => 'pending',
            'file_path' => $filePath,
        ]);

        $reader = Reader::createFromPath($request->file('file')->getRealPath(), 'r');
        
        $reader->setHeaderOffset(0); // Assuming the first row contains headers
        
        $this->validator->validateHeaders(
            $reader,
            [
                'instrument_id',
                'price',
                'quantity',
                'executed_at'
            ]
        );

        ImportCsvJob::dispatch($importProcess);
        
        return [
            'status' => 'pending',
            'imported' => 0,
        ];
    }
}
