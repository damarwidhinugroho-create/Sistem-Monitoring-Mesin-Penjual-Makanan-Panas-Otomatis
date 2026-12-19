<?php

namespace App\Http\Requests;

use App\Enums\SalesPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalesPeriodRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $period = $this->query->get('period');

        if (! is_string($period) || trim($period) === '') {
            $this->merge(['period' => SalesPeriod::Hari->value]);

            return;
        }

        $period = match (strtolower(trim($period))) {
            'daily' => SalesPeriod::Hari->value,
            'weekly' => SalesPeriod::Minggu->value,
            default => $period,
        };

        $this->merge(['period' => $period]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period' => [
                'required',
                'string',
                Rule::in([
                    SalesPeriod::Hari->value,
                    SalesPeriod::Minggu->value,
                ]),
            ],
            'order_code' => ['nullable', 'string', 'max:100'],
        ];
    }
}
