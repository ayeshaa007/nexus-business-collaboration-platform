<?php

namespace App\Http\Requests\Meeting;

use App\Enums\MeetingSignalType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMeetingSignalRequest extends FormRequest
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
            'type' => ['required', 'string', Rule::in(MeetingSignalType::clientValues())],
            'targetId' => [
                Rule::requiredIf(fn (): bool => in_array(
                    $this->input('type'),
                    [MeetingSignalType::Offer->value, MeetingSignalType::Answer->value, MeetingSignalType::Ice->value],
                    true,
                )),
                'nullable',
                'string',
                'exists:users,public_id',
            ],
            'payload' => ['required', 'array'],
        ];
    }

    /**
     * Bound the negotiation payload so a client cannot store arbitrarily large
     * blobs in the transient signaling table.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $encoded = json_encode($this->input('payload'));

            if ($encoded === false || strlen($encoded) > (int) config('meeting.signal_max_payload_bytes')) {
                $validator->errors()->add('payload', 'The signaling payload is too large.');
            }
        });
    }
}
