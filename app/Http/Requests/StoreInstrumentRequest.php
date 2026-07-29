<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInstrumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule>> */
    public function rules(): array
    {
        return [
            'symbol' => ['required', 'string', 'max:32', Rule::unique('instruments', 'symbol')],
            'name' => ['required', 'string', 'max:191'],
            'currency' => ['required', 'string', 'max:8'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'symbol' => strtoupper((string) $this->input('symbol')),
            'currency' => strtoupper((string) $this->input('currency')),
        ]);
    }
}
