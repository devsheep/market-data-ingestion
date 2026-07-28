<?php

namespace App\Actions;

use Illuminate\Http\Request;

class ImportTradesAction
{
    public function execute(Request $request): array
    {
        // TODO: implement massive CSV import logic here.
        // The controller will delegate the import request to this action.

        return [
            'status' => 'pending',
            'imported' => 0,
        ];
    }
}
