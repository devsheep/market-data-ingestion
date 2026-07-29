<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use App\DTO\InstrumentStatsFilter;
use Carbon\Carbon;
use App\Enums\Resolution;

class InstrumentsStatsRequest extends FormRequest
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
     * @return array
     */
    public function rules(): array
    {
        return [

            'from' => [
                'nullable',
                'date'
            ],

            'to' => [
                'nullable',
                'date',
                'after_or_equal:from'
            ],

            'group_by' => [
                'nullable',
                'in:day,month,hour'
            ],
        ];
    }
    
    public function toDto(): InstrumentStatsFilter
    {
        return new InstrumentStatsFilter(
            from: $this->from
                ? Carbon::parse($this->from)
                : null,

            to: $this->to
                ? Carbon::parse($this->to)
                : null,

            groupBy: Resolution::from(
                $this->group('group_by') ?? 'day'
            )
        );
    }
}
