<?php

namespace App\Http\Requests\Wallet;

use App\Enums\WalletCurrency;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class WithdrawRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['amount', 'currency', 'note', 'idempotencyKey'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }

        if ($this->has('currency') && is_string($this->input('currency'))) {
            $normalized['currency'] = strtoupper($this->input('currency'));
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
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'currency' => ['required', 'string', Rule::enum(WalletCurrency::class)],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotencyKey' => ['required', 'string', 'min:8', 'max:120'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $amount = $this->input('amount');

            if (! is_string($amount) || $amount === '') {
                return;
            }

            try {
                if (Money::toMinorUnits($amount) <= 0) {
                    $validator->errors()->add('amount', 'The simulated withdrawal amount must be greater than zero.');
                }
            } catch (InvalidArgumentException) {
                $validator->errors()->add('amount', 'The simulated withdrawal amount is not a valid money value.');
            }
        });
    }
}
