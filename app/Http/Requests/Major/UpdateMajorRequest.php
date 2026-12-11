<?php

namespace App\Http\Requests\Major;

use App\Models\Major;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateMajorRequest extends FormRequest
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
        $majorId = $this->route('major')?->id ?? $this->route('major');

        return [
            'faculty_id' => ['sometimes', 'required', 'integer', 'exists:faculties,id'],
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('majors', 'slug')->ignore($majorId)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'degree_level' => ['sometimes', 'required', 'string', 'max:255'],
            'study_modes' => ['sometimes', 'array', 'min:1'],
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
