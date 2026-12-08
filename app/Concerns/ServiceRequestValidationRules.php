<?php

namespace App\Concerns;

use App\Enums\RequestPriority;
use App\Enums\RequestStatus;
use App\Services\FrankfurterService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

trait ServiceRequestValidationRules
{
    /**
     * Get the validation rules used to validate a service request title.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function titleRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Get the validation rules used to validate a service request description.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function descriptionRules(): array
    {
        return ['required', 'string', 'max:5000'];
    }

    /**
     * Get the validation rules used to validate a service request status.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function statusRules(): array
    {
        return ['required', Rule::enum(RequestStatus::class)];
    }

    /**
     * Get the validation rules used to validate a service request priority.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function priorityRules(): array
    {
        return ['required', Rule::enum(RequestPriority::class)];
    }

    /**
     * Get the validation rules used to validate a service request amount.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function amountUsdRules(): array
    {
        return [
            'bail',
            'nullable',
            'required_with:target_currency',
            'numeric',
            'decimal:0,2',
            'min:0',
            'max:999999999.99',
        ];
    }

    /**
     * Get the validation rules used to validate a service request target currency.
     *
     * @return array<int, ValidationRule|Closure|array<mixed>|string>
     */
    protected function targetCurrencyRules(?string $existingCurrency = null): array
    {
        return [
            'bail',
            'nullable',
            'string',
            'size:3',
            function (string $attribute, mixed $value, Closure $fail) use ($existingCurrency): void {
                // Allow previously saved currencies without requiring
                // an external API request to validate them again.
                if ($value === $existingCurrency) {
                    return;
                }

                try {
                    if (! app(FrankfurterService::class)->isSupportedCurrency($value)) {
                        $fail('The selected currency is not supported.');
                    }
                } catch (ConnectionException|RequestException|UnexpectedValueException $e) {
                    $fail('Unable to validate the currency at this time. Please try again later.');
                }
            },
        ];
    }
}
