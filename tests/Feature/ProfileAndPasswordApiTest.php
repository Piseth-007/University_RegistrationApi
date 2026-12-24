<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileAndPasswordApiTest extends TestCase
{
    use RefreshDatabase;

    private Role $studentRole;
    private Role $staffRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->studentRole = Role::create(['name' => 'student', 'description' => 'University Student']);
        $this->staffRole = Role::create(['name' => 'staff', 'description' => 'University Staff']);
    }

    public function test_authenticated_user_can_view_and_update_profile(): void
    {
        $this->getJson('/api/v1/profile')->assertUnauthorized();

        $student = User::factory()->create([
            'name' => 'Sokha Chan',
            'email' => 'sokha@example.com',
            'role_id' => $this->studentRole->id,
        ]);

        $other = User::factory()->create([
            'email' => 'taken@example.com',
            'role_id' => $this->studentRole->id,
        ]);

        Sanctum::actingAs($student);

        $this->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('data.name', 'Sokha Chan')
            ->assertJsonPath('data.email', 'sokha@example.com')
            ->assertJsonPath('data.preferences.preferred_language', 'en');

        // Duplicate email rejected
        $this->putJson('/api/v1/profile', [
            'email' => $other->email,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        // Update profile & preferences
        $this->putJson('/api/v1/profile', [
            'name' => 'Sokha Chan Updated',
            'phone' => '+855 12 345 678',
            'current_address' => 'House #24B, Street 271',
            'province_city' => 'Phnom Penh',
            'district' => 'Toul Kork',
            'commune' => 'Teuk Laak 1',
            'preferred_language' => 'km',
            'email_notifications' => false,
            'in_app_notifications' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Sokha Chan Updated')
            ->assertJsonPath('data.contact_info.phone', '+855 12 345 678')
            ->assertJsonPath('data.contact_info.province_city', 'Phnom Penh')
            ->assertJsonPath('data.preferences.preferred_language', 'km')
            ->assertJsonPath('data.preferences.email_notifications', false);
    }

    public function test_student_profile_returns_application_personal_info_and_contact_fallbacks(): void
    {
        $student = User::factory()->create([
            'name' => 'Dara Meas',
            'email' => 'dara@example.com',
            'role_id' => $this->studentRole->id,
            'phone' => null,
            'current_address' => null,
            'province_city' => null,
            'district' => null,
            'commune' => null,
        ]);

        $application = Application::create([
            'user_id' => $student->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_SUBMITTED,
        ]);

        $application->personalInfo()->create([
            'full_name_english' => 'Dara Meas',
            'full_name_khmer' => 'មាស តារា',
            'gender' => 'Male',
            'date_of_birth' => '2007-08-21',
            'nationality' => 'Cambodian',
            'phone' => '+855 12 888 999',
            'current_address' => 'House 12, Street 2004',
            'province_city' => 'Phnom Penh',
            'district_khan' => 'Sen Sok',
            'commune_sangkat' => 'Teuk Thla',
        ]);

        Sanctum::actingAs($student);

        $this->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('data.latest_application.reference_number', $application->reference_number)
            ->assertJsonPath('data.latest_application.personal_info.full_name_khmer', 'មាស តារា')
            ->assertJsonPath('data.latest_application.personal_info.gender', 'Male')
            ->assertJsonPath('data.latest_application.personal_info.date_of_birth', '2007-08-21')
            ->assertJsonPath('data.latest_application.personal_info.nationality', 'Cambodian')
            ->assertJsonPath('data.contact_info.phone', '+855 12 888 999')
            ->assertJsonPath('data.contact_info.current_address', 'House 12, Street 2004')
            ->assertJsonPath('data.contact_info.province_city', 'Phnom Penh')
            ->assertJsonPath('data.contact_info.district', 'Sen Sok')
            ->assertJsonPath('data.contact_info.commune', 'Teuk Thla');
    }

    public function test_authenticated_user_can_change_password(): void
    {
        $user = User::factory()->create([
            'email' => 'officer@example.com',
            'password' => Hash::make('OldPassword123!'),
            'role_id' => $this->staffRole->id,
        ]);

        Sanctum::actingAs($user);

        // Wrong current password rejected
        $this->putJson('/api/v1/profile/password', [
            'current_password' => 'WrongPassword!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        // Valid change succeeds
        $this->putJson('/api/v1/profile/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('NewPassword123!', $user->password));
    }

    public function test_forgot_and_reset_password_otp_flow(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'resetme@example.com',
            'password' => Hash::make('InitialPass123!'),
            'role_id' => $this->studentRole->id,
        ]);

        $user->createToken('existing_session');
        $this->assertEquals(1, $user->tokens()->count());

        // Unknown email still returns generic 200 without leaking existence
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'nonexistent@example.com',
        ])
            ->assertOk()
            ->assertJsonPath('expires_in_minutes', 10);

        Notification::assertNothingSent();

        // Known email sends PasswordResetOtpNotification with a 6-digit OTP
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $user->email,
        ])
            ->assertOk()
            ->assertJsonPath('expires_in_minutes', 10);

        $capturedOtp = null;

        Notification::assertSentTo(
            $user,
            PasswordResetOtpNotification::class,
            function (PasswordResetOtpNotification $notification) use ($user, &$capturedOtp): bool {
                $capturedOtp = $notification->otp;
                $mailMessage = $notification->toMail($user);
                $renderedLines = collect($mailMessage->introLines)
                    ->map(fn ($line) => (string) $line)
                    ->implode("\n");

                return preg_match('/^\d{6}$/', $notification->otp) === 1
                    && str_contains($renderedLines, $notification->otp);
            }
        );

        $this->assertNotNull($capturedOtp);

        // Immediate resend for same email is rate-limited (60s cooldown)
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $user->email,
        ])
            ->assertStatus(429)
            ->assertJsonStructure(['message', 'retry_after_seconds']);

        // Wrong OTP fails verify and reset
        $wrongOtp = $capturedOtp === '000000' ? '111111' : '000000';

        $this->postJson('/api/v1/auth/verify-reset-otp', [
            'email' => $user->email,
            'otp' => $wrongOtp,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['otp']);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'otp' => $wrongOtp,
            'password' => 'BrandNewPass123!',
            'password_confirmation' => 'BrandNewPass123!',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['otp']);

        // Valid OTP verifies cleanly
        $this->postJson('/api/v1/auth/verify-reset-otp', [
            'email' => $user->email,
            'otp' => $capturedOtp,
        ])
            ->assertOk()
            ->assertJsonPath('verified', true);

        // Valid OTP resets password and revokes old Sanctum tokens
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'otp' => $capturedOtp,
            'password' => 'BrandNewPass123!',
            'password_confirmation' => 'BrandNewPass123!',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('BrandNewPass123!', $user->password));
        $this->assertEquals(0, $user->tokens()->count());

        // Reusing the same OTP fails (one-time use)
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'otp' => $capturedOtp,
            'password' => 'AnotherPass123!',
            'password_confirmation' => 'AnotherPass123!',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['otp']);

        // Expired OTP is rejected and cleaned up
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => strtolower($user->email)],
            [
                'token' => Hash::make('654321'),
                'created_at' => now()->subMinutes(15),
            ]
        );

        $this->postJson('/api/v1/auth/verify-reset-otp', [
            'email' => $user->email,
            'otp' => '654321',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['otp']);

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => strtolower($user->email),
        ]);
    }

    public function test_otp_is_invalidated_after_five_failed_attempts(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'bruteforce@example.com',
            'password' => Hash::make('InitialPass123!'),
            'role_id' => $this->studentRole->id,
        ]);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => strtolower($user->email)],
            [
                'token' => Hash::make('123456'),
                'created_at' => now(),
            ]
        );

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->postJson('/api/v1/auth/verify-reset-otp', [
                'email' => $user->email,
                'otp' => '999999',
            ])->assertStatus(422);
        }

        // 5th failed attempt locks out and deletes the OTP
        $this->postJson('/api/v1/auth/verify-reset-otp', [
            'email' => $user->email,
            'otp' => '999999',
        ])->assertStatus(429);

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => strtolower($user->email),
        ]);
    }
}
