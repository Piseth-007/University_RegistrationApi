<?php

namespace App\Http\Requests\Document;

use App\Models\ApplicationDocument;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class VerifyDocumentRequest extends FormRequest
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
        return [
            'status' => ['required', 'string', Rule::in(ApplicationDocument::VERIFICATION_DECISION_STATUSES)],
            'review_note' => ['nullable', 'string', 'max:1000'],
            'rejection_reason' => [
                'required_if:status,rejected,needs_replacement',
                'nullable',
                'string',
                'max:1000',
            ],
            'flag_application_for_correction' => ['sometimes', 'boolean'],
            'correction_deadline' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rejection_reason.required_if' => 'A rejection or replacement reason is required when rejecting a document or requesting replacement.',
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
