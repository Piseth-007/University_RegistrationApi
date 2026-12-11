<?php

namespace App\Http\Requests\Major;

use App\Models\Major;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreMajorRequest extends FormRequest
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
            'faculty_id' => ['required', 'integer', 'exists:faculties,id'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:majors,slug'],
            'name' => ['required', 'string', 'max:255'],
            'degree_level' => ['required', 'string', 'max:255'],
            'study_modes' => ['required', 'array', 'min:1'],
            'study_modes.*' => ['required', 'string', Rule::in(Major::STUDY_MODE_OPTIONS)],
            'admission_requirements' => ['nullable', 'array'],
            'admission_requirements.*' => ['string'],
            'is_active' => ['sometimes', 'boolean'],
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
