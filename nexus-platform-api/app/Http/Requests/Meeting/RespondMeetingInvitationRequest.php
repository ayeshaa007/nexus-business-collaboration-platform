<?php

namespace App\Http\Requests\Meeting;

use App\Enums\MeetingInvitationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RespondMeetingInvitationRequest extends FormRequest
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
            'status' => [
                'required',
                'string',
                Rule::in([
                    MeetingInvitationStatus::Accepted->value,
                    MeetingInvitationStatus::Declined->value,
                ]),
            ],
        ];
    }
}
