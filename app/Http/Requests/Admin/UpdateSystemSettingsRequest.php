<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateSystemSettingsRequest extends FormRequest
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
            'active_academic_year' => ['sometimes', 'string', 'max:20'],
            'intake_name' => ['sometimes', 'string', 'max:100'],
            'applications_open' => ['sometimes', 'boolean'],
            'application_open_date' => ['nullable', 'date'],
            'application_deadline' => ['nullable', 'date', 'after_or_equal:application_open_date'],
            'results_publicly_visible' => ['sometimes', 'boolean'],
            'maintenance_mode' => ['sometimes', 'boolean'],
            'bakong_account_id' => ['sometimes', 'string', 'max:100'],
            'bakong_merchant_name' => ['sometimes', 'string', 'max:60'],
            'bakong_merchant_city' => ['sometimes', 'string', 'max:40'],
            'bakong_store_label' => ['sometimes', 'string', 'max:40'],
            'bakong_default_fee_usd' => ['sometimes', 'numeric', 'min:0.01', 'max:9999.99'],
            'bakong_khr_rate' => ['sometimes', 'integer', 'min:1000', 'max:10000'],
            'bakong_qr_ttl_minutes' => ['sometimes', 'integer', 'min:1', 'max:1440'],
            'bakong_api_token' => ['nullable', 'string', 'max:2000'],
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
