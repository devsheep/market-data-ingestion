<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreInstrumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'symbol' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:191'],
            'currency' => ['required', 'string', 'max:8'],
        ];
    }
}
