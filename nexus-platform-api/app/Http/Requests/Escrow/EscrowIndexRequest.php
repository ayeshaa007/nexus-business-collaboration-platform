<?php

namespace App\Http\Requests\Escrow;

use App\Enums\EscrowStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class EscrowIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'nullable', 'string', 'max:120'],
            'dealId' => ['sometimes', 'nullable', 'string', 'exists:deals,public_id'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $statuses = $this->input('status');

            if (! is_string($statuses) || trim($statuses) === '') {
                return;
            }

            foreach (explode(',', $statuses) as $status) {
                if (EscrowStatus::tryFrom(trim($status)) === null) {
                    $validator->errors()->add('status', 'One or more escrow statuses are invalid.');
                    break;
                }
            }
        });
    }
}
