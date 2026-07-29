<?php

namespace App\Http\Requests;

use App\DTO\InstrumentFilter;
use Illuminate\Foundation\Http\FormRequest;

class InstrumentIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'search' => [
                'nullable',
                'string',
                'max:100',
            ],

            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],

            'order_by' => [
                'nullable',
                'in:id,symbol,name,created_at',
            ],

            'direction' => [
                'nullable',
                'in:asc,desc',
            ],
        ];
    }

    public function toDto(): InstrumentFilter
    {
        $data = $this->validated();

        $perPage = isset($data['per_page']) ? (int) $data['per_page'] : 15;
        $perPage = max(1, min($perPage, 100));

        return new InstrumentFilter(
            $data['search'] ?? null,
            $perPage,
            $data['order_by'] ?? null,
            $data['direction'] ?? null
        );
    }
}
