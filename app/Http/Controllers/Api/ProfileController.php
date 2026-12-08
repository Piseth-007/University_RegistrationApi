<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ChangePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load(['role', 'faculty:id,slug,name,short_name']);

        return response()->json([
            'message' => 'Profile retrieved successfully.',
            'data' => $this->formatProfile($user),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validated());
        $user->refresh()->load(['role', 'faculty:id,slug,name,short_name']);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'data' => $this->formatProfile($user),
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'message' => 'The current password is incorrect.',
                'errors' => [
                    'current_password' => ['The current password is incorrect.'],
                ],
            ], 422);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Revoke other tokens while keeping the current token active (if token-based)
        $currentTokenId = $user->currentAccessToken()?->id;
        if ($currentTokenId !== null) {
            $user->tokens()->where('id', '!=', $currentTokenId)->delete();
        }

        return response()->json([
            'message' => 'Password changed successfully.',
        ]);
    }

    private function formatProfile(User $user): array
    {
        $latestApplication = null;
        if ($user->role?->name === 'student') {
            $app = $user->applications()
                ->with(['faculty:id,name,slug', 'major:id,name,slug', 'personalInfo:id,application_id,full_name_english,full_name_khmer,gender,date_of_birth,nationality'])
                ->latest('id')
                ->first();

            if ($app) {
                $latestApplication = [
                    'id' => $app->id,
                    'reference_number' => $app->reference_number,
                    'academic_year' => $app->academic_year,
                    'status' => $app->status,
                    'status_label' => $app->statusLabel(),
                    'faculty' => $app->faculty,
                    'major' => $app->major,
                    'personal_info' => $app->personalInfo,
                ];
            }
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $user->avatar,
            'role' => $user->role,
            'faculty' => $user->faculty,
            'contact_info' => [
                'email' => $user->email,
                'phone' => $user->phone,
                'current_address' => $user->current_address,
                'province_city' => $user->province_city,
                'district' => $user->district,
                'commune' => $user->commune,
            ],
            'preferences' => [
                'preferred_language' => $user->preferred_language ?? 'en',
                'email_notifications' => (bool) ($user->email_notifications ?? true),
                'in_app_notifications' => (bool) ($user->in_app_notifications ?? true),
            ],
            'latest_application' => $latestApplication,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
