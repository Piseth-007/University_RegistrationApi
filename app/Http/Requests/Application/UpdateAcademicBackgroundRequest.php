<?php

namespace App\Http\Requests\Application;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateAcademicBackgroundRequest extends FormRequest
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
        $isDraft = $this->boolean('save_as_draft');
        $required = $isDraft ? 'nullable' : 'required';

        return [
            'save_as_draft' => ['sometimes', 'boolean'],
            'high_school_name_khmer' => [$required, 'string', 'max:255'],
            'high_school_graduation_year' => [$required, 'string', 'max:20'],
            'high_school_province_city' => [$required, 'string', 'max:150'],
            'secondary_school_name' => ['nullable', 'string', 'max:255'],
            'secondary_school_graduation_year' => ['nullable', 'string', 'max:20'],
            'secondary_school_province_city' => ['nullable', 'string', 'max:150'],
            'primary_school_name' => ['nullable', 'string', 'max:255'],
            'primary_school_graduation_year' => ['nullable', 'string', 'max:20'],
            'primary_school_province_city' => ['nullable', 'string', 'max:150'],
            'bacll_grade' => [$required, 'string', 'max:10'],
            'bacll_year' => [$required, 'string', 'max:10'],
            'examination_place' => [$required, 'string', 'max:150'],
            'examination_date' => ['nullable', 'string', 'max:255'],
            'certificate_number' => ['nullable', 'string', 'max:255'],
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
