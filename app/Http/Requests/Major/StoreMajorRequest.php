<?php

namespace App\Http\Requests\Major;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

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
            'study_mode' => ['required', 'string', 'max:255'],
            'duration' => ['nullable', 'string', 'max:255'],
            'degree_awarded' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string'],
            'introduction' => ['nullable', 'string'],
            'learning_objectives' => ['nullable', 'array'],
            'learning_objectives.*' => ['string'],
            'curriculum' => ['nullable', 'array'],
            'curriculum.*.stage' => ['required_with:curriculum', 'string'],
            'curriculum.*.focus' => ['required_with:curriculum', 'string'],
            'admission_requirements' => ['nullable', 'array'],
            'admission_requirements.*' => ['string'],
            'career_opportunities' => ['nullable', 'array'],
            'career_opportunities.*' => ['string'],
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
