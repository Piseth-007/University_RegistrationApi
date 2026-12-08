<?php

namespace App\Http\Requests\Examination;

use App\Models\Examination;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateExaminationRequest extends FormRequest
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
            'academic_year' => ['sometimes', 'string', 'max:20'],
            'faculty_id' => ['nullable', 'integer', 'exists:faculties,id'],
            'major_id' => ['nullable', 'integer', 'exists:majors,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'exam_date' => ['sometimes', 'date'],
            'start_time' => ['sometimes', 'string', 'max:20'],
            'end_time' => ['sometimes', 'string', 'max:20'],
            'session_name' => ['sometimes', 'string', 'max:120'],
            'center_name' => ['sometimes', 'string', 'max:255'],
            'building' => ['sometimes', 'string', 'max:255'],
            'room_number' => ['sometimes', 'string', 'max:100'],
            'center_address' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'string', Rule::in(Examination::STATUSES)],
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
