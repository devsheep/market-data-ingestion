<?php

namespace App\Http\Requests;

use App\Models\Instrument;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInstrumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule>> */
    public function rules(): array
    {
        /** @var Instrument $instrument */
        $instrument = $this->route('instrument');

        return [
            'symbol' => [
                'sometimes',
                'required',
                'string',
                'max:32',
                Rule::unique('instruments', 'symbol')->ignore($instrument),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:191'],
            'currency' => ['sometimes', 'required', 'string', 'max:8'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('symbol')) {
            $normalized['symbol'] = strtoupper((string) $this->input('symbol'));
        }

        if ($this->has('currency')) {
            $normalized['currency'] = strtoupper((string) $this->input('currency'));
        }

        $this->merge($normalized);
    }
}
