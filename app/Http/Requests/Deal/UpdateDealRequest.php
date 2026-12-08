<?php

namespace App\Http\Requests\Deal;

use App\Enums\DealCurrency;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class UpdateDealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['title', 'description', 'currency'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }

        if ($this->has('proposedAmount') && $this->input('proposedAmount') !== null) {
            $normalized['proposedAmount'] = trim((string) $this->input('proposedAmount'));
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'proposedAmount' => ['sometimes', 'required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'currency' => ['sometimes', 'required', 'string', Rule::enum(DealCurrency::class)],
            'expectedCloseDate' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasAny(['title', 'description', 'proposedAmount', 'currency', 'expectedCloseDate'])) {
                $validator->errors()->add('title', 'At least one deal field must be provided.');

                return;
            }

            $amount = $this->input('proposedAmount');

            if (! is_string($amount) || $amount === '') {
                return;
            }

            try {
                if (Money::toMinorUnits($amount) <= 0) {
                    $validator->errors()->add('proposedAmount', 'The proposed amount must be greater than zero.');
                }
            } catch (InvalidArgumentException) {
                $validator->errors()->add('proposedAmount', 'The proposed amount is not a valid money value.');
            }
        });
    }
}
