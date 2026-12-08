<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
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

    public function test_forgot_and_reset_password_flow(): void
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
        ])->assertOk();

        // Known email sends ResetPassword notification
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $user->email,
        ])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class);

        // Invalid token fails
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'BrandNewPass123!',
            'password_confirmation' => 'BrandNewPass123!',
        ])->assertStatus(422);

        // Valid token resets password and revokes old Sanctum tokens
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'BrandNewPass123!',
            'password_confirmation' => 'BrandNewPass123!',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('BrandNewPass123!', $user->password));
        $this->assertEquals(0, $user->tokens()->count());
    }
}
