<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ChangePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $user = $request->user();
        $disk = config('filesystems.default', 'local');
        $file = $request->file('avatar');
        $extension = $file->getClientOriginalExtension() ?: 'jpg';
        $filename = 'user_'.$user->id.'_'.Str::random(12).'.'.$extension;
        $storedPath = $file->storeAs('avatars', $filename, $disk);

        // Clean up previous locally-stored avatar if present
        if ($user->avatar && str_starts_with($user->avatar, 'avatars/')) {
            Storage::disk($disk)->delete($user->avatar);
        }

        $avatarUrl = url("/api/v1/avatars/{$user->id}?v=".time());
        $user->update([
            'avatar' => $storedPath,
        ]);

        $user->refresh()->load(['role', 'faculty:id,slug,name,short_name']);
        $profile = $this->formatProfile($user);
        $profile['avatar'] = $avatarUrl;

        return response()->json([
            'message' => 'Profile photo uploaded successfully.',
            'data' => $profile,
        ]);
    }

    public function showAvatar(User $user): StreamedResponse|JsonResponse
    {
        $disk = config('filesystems.default', 'local');
        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($disk);

        if (! $user->avatar || ! str_starts_with($user->avatar, 'avatars/') || ! $storage->exists($user->avatar)) {
            return response()->json(['message' => 'Avatar not found.'], 404);
        }

        return $storage->response($user->avatar, basename($user->avatar), [
            'Cache-Control' => 'public, max-age=86400',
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
        $appPersonalInfo = null;
        if ($user->role?->name === 'student') {
            $app = $user->applications()
                ->with([
                    'faculty:id,name,slug',
                    'major:id,name,slug',
                    'personalInfo:id,application_id,full_name_english,full_name_khmer,gender,date_of_birth,nationality,phone,current_address,province_city,district_khan,commune_sangkat',
                ])
                ->latest('id')
                ->first();

            if ($app) {
                $appPersonalInfo = $app->personalInfo;
                $latestApplication = [
                    'id' => $app->id,
                    'reference_number' => $app->reference_number,
                    'academic_year' => $app->academic_year,
                    'status' => $app->status,
                    'status_label' => $app->statusLabel(),
                    'faculty' => $app->faculty,
                    'major' => $app->major,
                    'personal_info' => $appPersonalInfo,
                ];
            }
        }

        $avatarUrl = $user->avatar;
        if ($avatarUrl && str_starts_with($avatarUrl, 'avatars/')) {
            $avatarUrl = url("/api/v1/avatars/{$user->id}?v=".($user->updated_at?->timestamp ?? time()));
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $avatarUrl,
            'role' => $user->role,
            'faculty' => $user->faculty,
            'contact_info' => [
                'email' => $user->email,
                'phone' => $user->phone ?: $appPersonalInfo?->phone,
                'current_address' => $user->current_address ?: $appPersonalInfo?->current_address,
                'province_city' => $user->province_city ?: $appPersonalInfo?->province_city,
                'district' => $user->district ?: $appPersonalInfo?->district_khan,
                'commune' => $user->commune ?: $appPersonalInfo?->commune_sangkat,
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
