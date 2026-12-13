<?php

namespace App\Http\Requests\Meeting;

use App\Enums\MeetingType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['title', 'description', 'agenda', 'startsAt', 'endsAt', 'timezone', 'meetingType', 'location', 'dealId'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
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
            'agenda' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'startsAt' => ['sometimes', 'date'],
            'endsAt' => ['sometimes', 'date'],
            'timezone' => ['sometimes', 'string', 'timezone'],
            'meetingType' => ['sometimes', Rule::enum(MeetingType::class)],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'dealId' => ['sometimes', 'nullable', 'string', 'exists:deals,public_id'],
        ];
    }
}
