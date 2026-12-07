<?php

namespace App\Http\Requests\Application;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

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
        $requiredIfPassed = $isDraft ? 'nullable' : 'required_if:examination_status,Passed';

        return [
            'save_as_draft' => ['sometimes', 'boolean'],
            'high_school_name_khmer' => ['nullable', 'string', 'max:255'],
            'high_school_name_english' => [$required, 'string', 'max:255'],
            'province_city' => [$required, 'string', 'max:150'],
            'district_khan' => ['nullable', 'string', 'max:150'],
            'school_type' => [$required, 'string', Rule::in(['Public', 'Private'])],
            'graduation_year' => [$required, 'string', 'max:20'],
            'examination_status' => [$required, 'string', Rule::in(['Passed', 'Pending', 'Not Yet Taken'])],
            'examination_year' => [$requiredIfPassed, 'nullable', 'string', 'max:20'],
            'examination_center' => ['nullable', 'string', 'max:255'],
            'candidate_number' => ['nullable', 'string', 'max:100'],
            'total_examination_score' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'grade_result' => [
                $requiredIfPassed,
                'nullable',
                'string',
                Rule::in(['Grade A', 'Grade B', 'Grade C', 'Grade D', 'Grade E']),
            ],
            'highest_education_level' => [$required, 'string', 'max:255'],
            'previous_institution' => ['nullable', 'string', 'max:255'],
            'additional_qualifications' => ['nullable', 'string', 'max:2000'],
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
