<?php

namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\VerifyResetOtpRequest;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use App\Services\TelegramAuthService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Throwable;
class AuthController extends Controller
{
    private const PASSWORD_RESET_OTP_TTL_MINUTES = 10;

    private const PASSWORD_RESET_RESEND_COOLDOWN_SECONDS = 60;

    private const PASSWORD_RESET_MAX_VERIFY_ATTEMPTS = 5;
    // Register
    public function register(RegisterRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();

            $studentRole = Role::firstOrCreate(
                ['name' => 'student'],
                ['description' => 'University Student']
            );

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role_id' => $studentRole->id,
            ]);

            Auth::login($user);

            if ($request->hasSession()) {
                $request->session()->regenerate();
            }

            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'message' => 'Registration successful.',
                'user' => $user->load(['role', 'faculty:id,slug,name,short_name']),
                'token' => $token,
            ], 201);
        } catch (Throwable $e) {
            return $this->serverErrorResponse('Registration failed. Please try again.', $e);
        }
    }

    // Login
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $credentials = $request->validated();

            if (! Auth::attempt($credentials)) {
                return response()->json([
                    'message' => 'Invalid email or password.',
                ], 401);
            }

            if ($request->hasSession()) {
                $request->session()->regenerate();
            }

            $user = $request->user()->load(['role', 'faculty:id,slug,name,short_name']);
            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'message' => 'Login successful.',
                'user' => $user,
                'token' => $token,
            ]);
        } catch (Throwable $e) {
            return $this->serverErrorResponse('Login failed. Please try again.', $e);
        }
    }

    // Get authenticated user
    public function user(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user) {
                return response()->json([
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            return response()->json([
                'message' => 'User retrieved successfully.',
                'user' => $user->load(['role', 'faculty:id,slug,name,short_name']),
            ]);
        } catch (Throwable $e) {
            return $this->serverErrorResponse('Failed to retrieve user.', $e);
        }
    }

    // Logout
    public function logout(Request $request): JsonResponse
    {
        try {
            $token = $request->user()?->currentAccessToken();
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => 'Logout successful.',
            ]);
        } catch (Throwable $e) {
            return $this->serverErrorResponse('Logout failed. Please try again.', $e);
        }
    }

    // Redirect to Google OAuth
    public function redirectToGoogle(): JsonResponse
    {
        try {
            /** @var \Laravel\Socialite\Two\GoogleProvider $driver */
            $driver = Socialite::driver('google');

            $url = $driver
                ->stateless()
                ->redirect()
                ->getTargetUrl();

            return response()->json([
                'url' => $url,
            ]);
        } catch (Throwable $e) {
            return $this->serverErrorResponse('Failed to generate Google login URL.', $e);
        }
    }

    // Handle Google OAuth Callback
    public function handleGoogleCallback(Request $request): JsonResponse|RedirectResponse
    {
        $frontendCallbackUrl = rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/').'/auth/google/callback';

        try {
            /** @var \Laravel\Socialite\Two\GoogleProvider $driver */
            $driver = Socialite::driver('google');
            $googleUser = $driver->stateless()->user();

            $studentRole = Role::firstOrCreate(
                ['name' => 'student'],
                ['description' => 'University Student']
            );

            $user = User::where('google_id', $googleUser->getId())
                ->orWhere('email', $googleUser->getEmail())
                ->first();

            if ($user) {
                $user->update([
                    'google_id' => $googleUser->getId(),
                    'avatar' => $googleUser->getAvatar(),
                ]);
            } else {
                $user = User::create([
                    'name' => $googleUser->getName(),
                    'email' => $googleUser->getEmail(),
                    'google_id' => $googleUser->getId(),
                    'avatar' => $googleUser->getAvatar(),
                    'password' => Hash::make(Str::random(24)),
                    'role_id' => $studentRole->id,
                ]);
            }

            Auth::login($user);

            if ($request->hasSession()) {
                $request->session()->regenerate();
            }

            $token = $user->createToken('auth_token')->plainTextToken;

            if (! $request->expectsJson()) {
                return redirect()->away(
                    $frontendCallbackUrl.'?token='.urlencode($token)
                );
            }

            return response()->json([
                'message' => 'Google login successful.',
                'user' => $user->load(['role', 'faculty:id,slug,name,short_name']),
                'token' => $token,
            ]);
        } catch (Throwable $e) {
            if (! $request->expectsJson()) {
                return redirect()->away(
                    $frontendCallbackUrl.'?error='.urlencode('Google login failed. Please try again.')
                );
            }

            return $this->serverErrorResponse('Google login failed. Please try again.', $e);
        }
    }

    // Public Telegram Login Widget configuration (never exposes bot token)
    public function telegramConfig(TelegramAuthService $telegramAuthService): JsonResponse
    {
        return response()->json($telegramAuthService->getPublicConfig());
    }

    // Handle Telegram OAuth / Login Widget Callback (supports both POST JSON popup & GET redirect)
    public function handleTelegramCallback(
        Request $request,
        TelegramAuthService $telegramAuthService
    ): JsonResponse|RedirectResponse {
        $frontendCallbackUrl = rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/').'/auth/telegram/callback';
        $isBrowserRedirect = $request->isMethod('GET') && ! $request->expectsJson();

        try {
            $payload = $request->only([
                'id',
                'first_name',
                'last_name',
                'username',
                'photo_url',
                'auth_date',
                'hash',
            ]);

            $tgUser = $telegramAuthService->verifyPayload($payload);

            $studentRole = Role::firstOrCreate(
                ['name' => 'student'],
                ['description' => 'University Student']
            );

            $user = User::where('telegram_id', $tgUser['telegram_id'])->first();

            if ($user) {
                $updates = [
                    'telegram_username' => $tgUser['username'],
                ];

                // Keep locally uploaded avatars intact; only sync Telegram photo if none or external
                $hasLocalAvatar = is_string($user->avatar) && str_starts_with($user->avatar, 'avatars/');
                if (! $hasLocalAvatar && ! empty($tgUser['photo_url'])) {
                    $updates['avatar'] = $tgUser['photo_url'];
                }

                $user->update($updates);
            } else {
                $placeholderEmail = "tg_{$tgUser['telegram_id']}@telegram.user";
                if (User::where('email', $placeholderEmail)->exists()) {
                    $placeholderEmail = "tg_{$tgUser['telegram_id']}_".Str::lower(Str::random(6)).'@telegram.user';
                }

                $user = User::create([
                    'name' => $tgUser['name'],
                    'email' => $placeholderEmail,
                    'telegram_id' => $tgUser['telegram_id'],
                    'telegram_username' => $tgUser['username'],
                    'avatar' => $tgUser['photo_url'],
                    'password' => Hash::make(Str::random(24)),
                    'role_id' => $studentRole->id,
                    'preferred_language' => 'km',
                ]);
            }

            Auth::login($user);

            if ($request->hasSession()) {
                $request->session()->regenerate();
            }

            $token = $user->createToken('auth_token')->plainTextToken;

            if ($isBrowserRedirect) {
                return redirect()->away(
                    $frontendCallbackUrl.'?token='.urlencode($token)
                );
            }

            return response()->json([
                'message' => 'Telegram login successful.',
                'user' => $user->load(['role', 'faculty:id,slug,name,short_name']),
                'token' => $token,
            ]);
        } catch (RuntimeException $e) {
            if ($isBrowserRedirect) {
                return redirect()->away(
                    $frontendCallbackUrl.'?error='.urlencode($e->getMessage())
                );
            }

            return response()->json([
                'message' => $e->getMessage(),
            ], 503);
        } catch (InvalidArgumentException $e) {
            if ($isBrowserRedirect) {
                return redirect()->away(
                    $frontendCallbackUrl.'?error='.urlencode($e->getMessage())
                );
            }

            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            if ($isBrowserRedirect) {
                return redirect()->away(
                    $frontendCallbackUrl.'?error='.urlencode('Telegram login failed. Please try again.')
                );
            }

            return $this->serverErrorResponse('Telegram login failed. Please try again.', $e);
        }
    }

    private function serverErrorResponse(string $message, Throwable $e): JsonResponse
    {
        Log::error($message, ['exception' => $e->getMessage()]);

        $payload = ['message' => $message];
        if ((bool) config('app.debug', false)) {
            $payload['error'] = $e->getMessage();
        }

        return response()->json($payload, 500);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->validated('email')));
        $sendThrottleKey = 'password-reset-send:'.sha1($email);

        if (RateLimiter::tooManyAttempts($sendThrottleKey, 1)) {
            $retryAfter = RateLimiter::availableIn($sendThrottleKey);

            return response()->json([
                'message' => "Please wait {$retryAfter} seconds before requesting another verification code.",
                'retry_after_seconds' => $retryAfter,
            ], 429);
        }

        RateLimiter::hit($sendThrottleKey, self::PASSWORD_RESET_RESEND_COOLDOWN_SECONDS);

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user) {
            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $normalizedUserEmail = strtolower($user->email);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $normalizedUserEmail],
                [
                    'token' => Hash::make($otp),
                    'created_at' => now(),
                ]
            );

            RateLimiter::clear('password-reset-verify:'.sha1($normalizedUserEmail));

            try {
                $user->notify(new PasswordResetOtpNotification($otp, self::PASSWORD_RESET_OTP_TTL_MINUTES));
            } catch (Throwable $e) {
                DB::table('password_reset_tokens')
                    ->where('email', $normalizedUserEmail)
                    ->delete();
                RateLimiter::clear($sendThrottleKey);

                Log::error('Failed to send password reset OTP email.', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

                return response()->json([
                    'message' => 'Unable to send verification email right now. Please try again later.',
                ], 503);
            }
        }

        return response()->json([
            'message' => 'If an account matches that email address, a 6-digit verification code has been sent.',
            'expires_in_minutes' => self::PASSWORD_RESET_OTP_TTL_MINUTES,
            'retry_after_seconds' => self::PASSWORD_RESET_RESEND_COOLDOWN_SECONDS,
        ]);
    }

    public function verifyResetOtp(VerifyResetOtpRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->validatePasswordResetOtp($validated['email'], $validated['otp']);

        if ($result['error'] !== null) {
            return response()->json([
                'message' => $result['error'],
                'errors' => [
                    'otp' => [$result['error']],
                ],
            ], $result['status']);
        }

        return response()->json([
            'message' => 'OTP verified successfully. You may now set a new password.',
            'verified' => true,
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->validatePasswordResetOtp($validated['email'], $validated['otp']);

        if ($result['error'] !== null || ! $result['user']) {
            $errorMessage = $result['error'] ?? 'The provided OTP code is invalid.';

            return response()->json([
                'message' => $errorMessage,
                'errors' => [
                    'otp' => [$errorMessage],
                ],
            ], $result['status']);
        }

        /** @var User $user */
        $user = $result['user'];
        $normalizedUserEmail = strtolower($user->email);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('password_reset_tokens')
            ->where('email', $normalizedUserEmail)
            ->delete();

        RateLimiter::clear('password-reset-verify:'.sha1($normalizedUserEmail));
        RateLimiter::clear('password-reset-send:'.sha1($normalizedUserEmail));

        $user->tokens()->delete();

        event(new PasswordReset($user));

        return response()->json([
            'message' => 'Your password has been reset successfully.',
        ]);
    }

    /**
     * @return array{user: ?User, error: ?string, status: int}
     */
    private function validatePasswordResetOtp(string $email, string $otp): array
    {
        $normalizedEmail = strtolower(trim($email));
        $attemptsKey = 'password-reset-verify:'.sha1($normalizedEmail);

        if (RateLimiter::tooManyAttempts($attemptsKey, self::PASSWORD_RESET_MAX_VERIFY_ATTEMPTS)) {
            DB::table('password_reset_tokens')
                ->where('email', $normalizedEmail)
                ->delete();

            return [
                'user' => null,
                'error' => 'Too many invalid OTP attempts. Please request a new verification code.',
                'status' => 429,
            ];
        }

        $user = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

        if (! $user) {
            RateLimiter::hit($attemptsKey, self::PASSWORD_RESET_OTP_TTL_MINUTES * 60);

            return ['user' => null, 'error' => 'The provided OTP code is invalid.', 'status' => 422];
        }

        $record = DB::table('password_reset_tokens')
            ->where('email', strtolower($user->email))
            ->first();

        if (! $record || ! $record->created_at) {
            RateLimiter::hit($attemptsKey, self::PASSWORD_RESET_OTP_TTL_MINUTES * 60);

            return ['user' => null, 'error' => 'The provided OTP code is invalid.', 'status' => 422];
        }

        $createdAt = Carbon::parse($record->created_at);
        if ($createdAt->addMinutes(self::PASSWORD_RESET_OTP_TTL_MINUTES)->isPast()) {
            DB::table('password_reset_tokens')
                ->where('email', strtolower($user->email))
                ->delete();

            return [
                'user' => null,
                'error' => 'The OTP code has expired. Please request a new code.',
                'status' => 422,
            ];
        }

        if (! Hash::check($otp, (string) $record->token)) {
            RateLimiter::hit($attemptsKey, self::PASSWORD_RESET_OTP_TTL_MINUTES * 60);

            if (RateLimiter::tooManyAttempts($attemptsKey, self::PASSWORD_RESET_MAX_VERIFY_ATTEMPTS)) {
                DB::table('password_reset_tokens')
                    ->where('email', strtolower($user->email))
                    ->delete();

                return [
                    'user' => null,
                    'error' => 'Too many invalid OTP attempts. Please request a new verification code.',
                    'status' => 429,
                ];
            }

            return ['user' => null, 'error' => 'The provided OTP code is invalid.', 'status' => 422];
        }

        return ['user' => $user, 'error' => null, 'status' => 200];
    }
}