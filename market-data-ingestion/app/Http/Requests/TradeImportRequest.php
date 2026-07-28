<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class TradeImportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules for the request.
     * 
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:csv,txt',
                'max:51200', // 50 MB
            ],
        ];
    }

    /**
     * Messages on validation failure for the request.
     * 
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'CSV file is required',
            'file.mimes' => 'File must be a CSV',
            'file.max' => 'CSV cannot exceed 50MB',
        ];
    }
}
