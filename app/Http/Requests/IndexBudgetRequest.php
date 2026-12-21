<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class IndexBudgetRequest extends IndexServiceRequestRequest
{
    /**
     * Get the validation rules for budget filters.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),

            'date_from' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'date_to' => [
                'nullable',
                'date_format:Y-m-d',
                ...($this->filled('date_from')
                    ? ['after_or_equal:date_from']
                    : []),
            ],

            'min_amount' => [
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:999999999.99',
            ],

            'max_amount' => [
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:999999999.99',
                ...($this->filled('min_amount')
                    ? ['gte:min_amount']
                    : []),
            ],

            'sort' => [
                'nullable',
                Rule::in([
                    'title',
                    'status',
                    'priority',
                    'amount_usd',
                    'created_at',
                ]),
            ],
        ];
    }
}
