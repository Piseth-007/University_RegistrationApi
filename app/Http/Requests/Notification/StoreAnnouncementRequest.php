<?php

namespace App\Http\Requests\Notification;

use App\Models\PortalNotification;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreAnnouncementRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'short_description' => ['required', 'string', 'max:500'],
            'full_message' => ['required', 'string', 'max:5000'],
            'category' => ['sometimes', 'string', Rule::in(PortalNotification::CATEGORIES)],
            'sender_office' => ['nullable', 'string', 'max:255'],
            'action_label' => ['nullable', 'string', 'max:100'],
            'action_route' => ['nullable', 'string', 'max:255'],
            'faculty_id' => ['nullable', 'integer', 'exists:faculties,id'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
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
