<?php

namespace App\Actions;

use Illuminate\Http\Request;

class ImportTradesAction
{
    public function execute(Request $request): array
    {
        
        ImportCsvJob::dispatch($request->file('file')->store('imports'));
        return [
            'status' => 'pending',
            'imported' => 0,
        ];
    }
}
