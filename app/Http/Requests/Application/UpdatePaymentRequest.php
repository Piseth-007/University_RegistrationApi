<?php

namespace App\Http\Requests\Application;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdatePaymentRequest extends FormRequest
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
            'payment_method' => [
                'required',
                'string',
                Rule::in(['bakong_khqr', 'aba_khqr', 'acleda_khqr', 'wing', 'bank_transfer']),
            ],
            'payment_reference' => ['required', 'string', 'min:3', 'max:120'],
            'payment_amount' => ['sometimes', 'numeric', 'min:0', 'max:9999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payment_method.required' => 'Please choose a payment method.',
            'payment_method.in' => 'Invalid payment method selected.',
            'payment_reference.required' => 'Please enter your bank or KHQR transaction ID.',
            'payment_reference.min' => 'Transaction ID must be at least 3 characters.',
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
