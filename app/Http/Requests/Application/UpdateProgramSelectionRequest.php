<?php

namespace App\Http\Requests\Application;

use App\Models\Faculty;
use App\Models\Major;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateProgramSelectionRequest extends FormRequest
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
            'faculty_id' => ['required', 'integer', 'exists:faculties,id'],
            'major_id' => ['required', 'integer', 'exists:majors,id'],
            'degree_level' => ['nullable', 'string', 'max:100'],
            'study_mode' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $faculty = Faculty::find($this->integer('faculty_id'));
                $major = Major::find($this->integer('major_id'));

                if ($faculty && ! $faculty->is_active) {
                    $validator->errors()->add('faculty_id', 'The selected faculty is not currently accepting applications.');
                }

                if ($major && ! $major->is_active) {
                    $validator->errors()->add('major_id', 'The selected major is not currently accepting applications.');
                }

                if ($faculty && $major && (int) $major->faculty_id !== (int) $faculty->id) {
                    $validator->errors()->add('major_id', 'The selected major does not belong to the selected faculty.');
                }

                $requestedStudyMode = trim((string) $this->input('study_mode', ''));
                if ($major && $requestedStudyMode !== '') {
                    $availableModes = $major->availableStudyModes();
                    if ($availableModes !== [] && $major->findMatchingStudyMode($requestedStudyMode) === null) {
                        $validator->errors()->add(
                            'study_mode',
                            'The selected study mode is not available for the selected major.'
                        );
                    }
                }
            },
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
