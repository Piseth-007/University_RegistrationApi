<?php

namespace App\Http\Requests\Examination;

use App\Models\ExaminationAssignment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class RecordExaminationScoresRequest extends FormRequest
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
            'attendance_status' => ['sometimes', 'string', Rule::in(ExaminationAssignment::ATTENDANCE_STATUSES)],
            'scores' => ['required', 'array', 'min:1'],
            'scores.*.subject_name' => ['required', 'string', 'max:120'],
            'scores.*.subject_name_khmer' => ['nullable', 'string', 'max:120'],
            'scores.*.obtained_score' => ['required', 'numeric', 'min:0'],
            'scores.*.maximum_score' => ['required', 'numeric', 'gt:0'],
            'scores.*.grade' => ['nullable', 'string', 'max:10'],
            'result_status' => ['required', 'string', Rule::in(ExaminationAssignment::RESULT_STATUSES)],
            'overall_grade' => ['nullable', 'string', 'max:20'],
            'remarks' => ['nullable', 'string', 'max:1000'],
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
