<?php

namespace App\Http\Requests;

use App\DTO\InstrumentsStatsFilter;
use App\Enums\Resolution;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InstrumentsStatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule>> */
    public function rules(): array
    {
        return [
            'from' => [
                'nullable',
                'date',
            ],
            'to' => [
                'nullable',
                'date',
                'after_or_equal:from',
            ],
            'group_by' => [
                'nullable',
                Rule::enum(Resolution::class),
            ],
        ];
    }

    public function toDto(): InstrumentsStatsFilter
    {
        $data = $this->validated();

        return new InstrumentsStatsFilter(
            from: isset($data['from'])
                ? $this->parseBoundary((string) $data['from'])
                : null,
            to: isset($data['to'])
                ? $this->parseBoundary((string) $data['to'], endOfDay: true)
                : null,
            groupBy: Resolution::from(
                $data['group_by'] ?? Resolution::DAY->value
            ),
        );
    }

    private function parseBoundary(string $value, bool $endOfDay = false): Carbon
    {
        $date = Carbon::parse($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $endOfDay ? $date->endOfDay() : $date->startOfDay();
        }

        return $date;
    }
}
