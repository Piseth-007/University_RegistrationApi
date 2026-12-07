<?php

namespace App\Http\Requests\Document;

use App\Models\ApplicationDocument;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UploadDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $type = (string) $this->input('document_type', '');
        $slot = ApplicationDocument::slotDefinitions()[$type] ?? null;

        $mimes = $slot ? implode(',', $slot['accepted_mimes']) : 'pdf,jpg,jpeg,png';
        $maxKb = $slot ? $slot['max_size_kb'] : 5120;

        return [
            'document_type' => ['required', 'string', Rule::in(ApplicationDocument::ALL_TYPES)],
            'file' => ['required', 'file', "mimes:{$mimes}", "max:{$maxKb}"],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'message' => $validator->errors()->first() ?: 'The given data was invalid.',
                'errors' => $validator->errors(),
            ], 422)
        );
    }
}
