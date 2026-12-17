<?php

namespace App\Http\Requests\Document;

use App\Enums\DocumentCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    /**
     * The maximum upload size in kilobytes (10 MB).
     */
    public const MAX_KILOBYTES = 10240;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $allowed = 'pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,png,jpg,jpeg';

        return [
            'file' => [
                'required',
                'file',
                'max:'.self::MAX_KILOBYTES,
                'mimes:'.$allowed,
                'extensions:'.$allowed,
            ],
            'category' => ['required', 'string', Rule::enum(DocumentCategory::class)],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
