<?php

namespace App\Http\Requests\Deal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LinkDealDocumentRequest extends FormRequest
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
            'documentId' => [
                'required',
                'string',
                Rule::exists('documents', 'public_id')->whereNull('deleted_at'),
            ],
        ];
    }
}
