<?php

namespace App\Http\Requests\Document;

use App\Enums\DocumentSharePermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentShareRequest extends FormRequest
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
            'permission' => ['required', 'string', Rule::enum(DocumentSharePermission::class)],
            'expiresAt' => ['nullable', 'date', 'after:now'],
        ];
    }
}
