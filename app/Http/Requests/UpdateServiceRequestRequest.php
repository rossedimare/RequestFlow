<?php

namespace App\Http\Requests;

use App\Concerns\ServiceRequestValidationRules;
use App\Models\ServiceRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceRequestRequest extends FormRequest
{
    use ServiceRequestValidationRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $serviceRequest = $this->route('service_request');

        return $serviceRequest instanceof ServiceRequest
            && ($this->user()?->can('update', $serviceRequest) ?? false);
    }

    /**
     * Prepare partial budget updates for validation.
     */
    protected function prepareForValidation(): void
    {
        $serviceRequest = $this->route('service_request');

        if (! $serviceRequest instanceof ServiceRequest) {
            return;
        }

        $data = $this->all();

        $hasAmount = array_key_exists('amount_usd', $data);
        $hasCurrency = array_key_exists('target_currency', $data);

        if ($hasAmount && ! $hasCurrency) {
            $amount = $this->input('amount_usd');

            $this->merge([
                'target_currency' => $amount === null
                    || (is_numeric($amount) && (float) $amount === 0.0)
                    ? null
                    : $serviceRequest->target_currency,
            ]);
        }

        if ($hasCurrency && ! $hasAmount) {
            $this->merge([
                'amount_usd' => $serviceRequest->amount_usd,
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $serviceRequest = $this->route('service_request');

        return [
            'title' => $this->titleRules(),
            'description' => $this->descriptionRules(),
            'status' => $this->statusRules(),
            'priority' => $this->priorityRules(),
            'amount_usd' => $this->amountUsdRules(),
            'target_currency' => $this->targetCurrencyRules(
                $serviceRequest instanceof ServiceRequest
                    ? $serviceRequest->target_currency
                    : null
            ),
        ];
    }
}
