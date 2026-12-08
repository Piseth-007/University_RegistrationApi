<?php

namespace App\Http\Requests\Examination;

use App\Models\Examination;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreExaminationRequest extends FormRequest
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
            'academic_year' => ['required', 'string', 'max:20'],
            'faculty_id' => ['nullable', 'integer', 'exists:faculties,id'],
            'major_id' => ['nullable', 'integer', 'exists:majors,id'],
            'name' => ['required', 'string', 'max:255'],
            'exam_date' => ['required', 'date'],
            'start_time' => ['required', 'string', 'max:20'],
            'end_time' => ['required', 'string', 'max:20'],
            'session_name' => ['sometimes', 'string', 'max:120'],
            'center_name' => ['required', 'string', 'max:255'],
            'building' => ['required', 'string', 'max:255'],
            'room_number' => ['required', 'string', 'max:100'],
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
