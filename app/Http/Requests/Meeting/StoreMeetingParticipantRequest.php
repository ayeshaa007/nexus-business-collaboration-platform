<?php

namespace App\Http\Requests\Meeting;

use Illuminate\Foundation\Http\FormRequest;

class StoreMeetingParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('participantIds') && is_array($this->input('participantIds'))) {
            $this->merge([
                'participantIds' => array_values(array_unique(array_map(
                    static fn (mixed $id): string => is_string($id) ? trim($id) : (string) $id,
                    $this->input('participantIds'),
                ))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'participantIds' => ['required', 'array', 'min:1', 'max:20'],
            'participantIds.*' => ['required', 'string', 'distinct', 'exists:users,public_id'],
        ];
    }
}
