<?php

namespace App\Http\Requests\Meeting;

use App\Enums\MeetingType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMeetingRequest extends FormRequest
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

        if ($this->has('participantIds') && is_array($this->input('participantIds'))) {
            $normalized['participantIds'] = array_values(array_unique(array_map(
                static fn (mixed $id): string => is_string($id) ? trim($id) : (string) $id,
                $this->input('participantIds'),
            )));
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
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'agenda' => ['nullable', 'string', 'max:5000'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date'],
            'timezone' => ['required', 'string', 'timezone'],
            'meetingType' => ['required', Rule::enum(MeetingType::class)],
            'location' => ['nullable', 'string', 'max:255'],
            'dealId' => ['nullable', 'string', 'exists:deals,public_id'],
            'participantIds' => ['required', 'array', 'min:1', 'max:20'],
            'participantIds.*' => ['required', 'string', 'distinct', 'exists:users,public_id'],
        ];
    }
}
