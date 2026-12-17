<?php

namespace App\Http\Requests\Profile;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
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
        $rules = [
            'name' => ['sometimes', 'string', 'max:255'],
            'avatar_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];

        $user = $this->user();

        if ($user?->role === UserRole::Entrepreneur) {
            $rules += [
                'startup_name' => ['sometimes', 'nullable', 'string', 'max:255'],
                'pitch_summary' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'funding_needed' => ['sometimes', 'nullable', 'string', 'max:100'],
                'industry' => ['sometimes', 'nullable', 'string', 'max:100'],
                'location' => ['sometimes', 'nullable', 'string', 'max:255'],
                'founded_year' => ['sometimes', 'nullable', 'integer', 'between:1900,'.(now()->year + 1)],
                'team_size' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            ];
        }

        if ($user?->role === UserRole::Investor) {
            $rules += [
                'investment_interests' => ['sometimes', 'array', 'max:20'],
                'investment_interests.*' => ['string', 'max:100'],
                'investment_stage' => ['sometimes', 'array', 'max:20'],
                'investment_stage.*' => ['string', Rule::in(['Pre-seed', 'Seed', 'Series A', 'Series B', 'Series C', 'Growth'])],
                'portfolio_companies' => ['sometimes', 'array', 'max:50'],
                'portfolio_companies.*' => ['string', 'max:255'],
                'total_investments' => ['sometimes', 'integer', 'min:0', 'max:100000'],
                'minimum_investment' => ['sometimes', 'nullable', 'string', 'max:100'],
                'maximum_investment' => ['sometimes', 'nullable', 'string', 'max:100'],
                'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            ];
        }

        return $rules;
    }
}
