<?php

namespace App\Http\Requests\Collaboration;

use Illuminate\Foundation\Http\FormRequest;

class StoreCollaborationRequestRequest extends FormRequest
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
            'recipientId' => ['required', 'string', 'exists:users,public_id'],
            'message' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
