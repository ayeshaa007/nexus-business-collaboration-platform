<?php

namespace App\Http\Requests\Directory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DiscoverUsersRequest extends FormRequest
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
            'role' => ['sometimes', 'string', Rule::in(['entrepreneur', 'investor'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'industry' => ['sometimes', 'nullable', 'string', 'max:255'],
            'stage' => ['sometimes', 'nullable', 'string', 'max:255'],
            'interest' => ['sometimes', 'nullable', 'string', 'max:255'],
            'fundingRange' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $allowed = ['under_500k', '500k_1m', '1m_5m', 'over_5m'];

                    foreach (explode(',', (string) $value) as $range) {
                        if (! in_array(trim($range), $allowed, true)) {
                            $fail('The selected funding range is invalid.');
                        }
                    }
                },
            ],
            'sort' => ['sometimes', 'string', Rule::in(['name', 'created_at'])],
            'direction' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
