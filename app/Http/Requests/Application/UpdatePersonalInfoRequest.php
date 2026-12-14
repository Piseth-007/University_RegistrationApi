<?php

namespace App\Http\Requests\Application;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdatePersonalInfoRequest extends FormRequest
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
        $required = $this->boolean('save_as_draft') ? 'nullable' : 'required';

        return [
            'save_as_draft' => ['sometimes', 'boolean'],
            'full_name_khmer' => [$required, 'string', 'max:255'],
            'full_name_english' => [$required, 'string', 'max:255'],
            'gender' => [$required, 'string', Rule::in(['Male', 'Female', 'Other'])],
            'date_of_birth' => [$required, 'date', 'before:today'],
            'nationality' => [$required, 'string', 'max:100'],
            'place_of_birth' => [$required, 'string', 'max:255'],
            'email' => [$required, 'email', 'max:255'],
            'phone' => [$required, 'string', 'max:50'],
            'current_address' => [$required, 'string', 'max:1000'],
            'province_city' => [$required, 'string', 'max:150'],
            'district_khan' => [$required, 'string', 'max:150'],
            'commune_sangkat' => ['nullable', 'string', 'max:150'],
            'village' => ['nullable', 'string', 'max:150'],
            'siblings_total' => ['nullable', 'integer', 'min:0', 'max:50'],
            'birth_order' => ['nullable', 'integer', 'min:1', 'max:50'],
            'siblings_male' => ['nullable', 'integer', 'min:0', 'max:50'],
            'siblings_female' => ['nullable', 'integer', 'min:0', 'max:50'],
            'father_name_khmer' => ['nullable', 'string', 'max:255'],
            'father_full_name' => ['nullable', 'string', 'max:255'],
            'father_status' => ['nullable', 'string', Rule::in(['Alive', 'Deceased'])],
            'father_date_of_birth' => ['nullable', 'date', 'before:today'],
            'father_nationality' => ['nullable', 'string', 'max:100'],
            'father_ethnicity' => ['nullable', 'string', 'max:100'],
            'father_occupation' => ['nullable', 'string', 'max:255'],
            'mother_name_khmer' => ['nullable', 'string', 'max:255'],
            'mother_full_name' => ['nullable', 'string', 'max:255'],
            'mother_status' => ['nullable', 'string', Rule::in(['Alive', 'Deceased'])],
            'mother_date_of_birth' => ['nullable', 'date', 'before:today'],
            'mother_nationality' => ['nullable', 'string', 'max:100'],
            'mother_ethnicity' => ['nullable', 'string', 'max:100'],
            'mother_occupation' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => [$required, 'string', 'max:50'],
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
