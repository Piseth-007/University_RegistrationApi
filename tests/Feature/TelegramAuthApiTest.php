<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelegramAuthApiTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_BOT_TOKEN = '123456789:AAFakeTelegramBotTokenForTestingOnly123456';

    private function signTelegramPayload(array $fields, string $botToken = self::TEST_BOT_TOKEN): array
    {
        $check = array_filter(
            $fields,
            fn ($v) => $v !== null && $v !== ''
        );
        ksort($check, SORT_STRING);

        $lines = [];
        foreach ($check as $key => $value) {
            $lines[] = "{$key}={$value}";
        }

        $secretKey = hash('sha256', $botToken, true);
        $fields['hash'] = hash_hmac('sha256', implode("\n", $lines), $secretKey);

        return $fields;
    }

    public function test_telegram_config_reports_disabled_when_unconfigured(): void
    {
        config()->set('services.telegram.bot_token', null);
        config()->set('services.telegram.bot_id', null);
        config()->set('services.telegram.bot_username', null);

        $response = $this->getJson('/api/v1/auth/telegram/config');

        $response->assertOk()
            ->assertExactJson([
                'enabled' => false,
                'bot_id' => null,
                'bot_username' => null,
            ]);
    }

    public function test_telegram_config_exposes_only_public_bot_metadata(): void
    {
        config()->set('services.telegram.bot_token', self::TEST_BOT_TOKEN);
        config()->set('services.telegram.bot_id', null);
        config()->set('services.telegram.bot_username', '@rupp_admissions_bot');

        $response = $this->getJson('/api/v1/auth/telegram/config');

        $response->assertOk()
            ->assertExactJson([
                'enabled' => true,
                'bot_id' => '123456789',
                'bot_username' => 'rupp_admissions_bot',
            ]);
        $this->assertStringNotContainsString(self::TEST_BOT_TOKEN, $response->getContent());
    }

    public function test_telegram_callback_creates_student_and_issues_sanctum_token(): void
    {
        config()->set('services.telegram.bot_token', self::TEST_BOT_TOKEN);

        $payload = $this->signTelegramPayload([
            'id' => '987654321',
            'first_name' => 'Sokha',
            'last_name' => 'Chan',
            'username' => 'sokha_chan',
            'photo_url' => 'https://t.me/i/userpic/320/sokha.jpg',
            'auth_date' => time(),
        ]);

        $response = $this->postJson('/api/v1/auth/telegram/callback', $payload);

        $response->assertOk()
            ->assertJsonPath('user.name', 'Sokha Chan')
            ->assertJsonPath('user.telegram_id', '987654321')
            ->assertJsonPath('user.telegram_username', 'sokha_chan')
            ->assertJsonPath('user.role.name', 'student')
            ->assertJsonStructure(['message', 'user', 'token']);

        $this->assertDatabaseHas('users', [
            'telegram_id' => '987654321',
            'telegram_username' => 'sokha_chan',
            'email' => 'tg_987654321@telegram.user',
        ]);
    }

    public function test_returning_telegram_user_logs_in_without_overwriting_local_avatar(): void
    {
        config()->set('services.telegram.bot_token', self::TEST_BOT_TOKEN);

        $studentRole = Role::firstOrCreate(['name' => 'student'], ['description' => 'University Student']);
        $existing = User::create([
            'name' => 'Sokha Chan',
            'email' => 'sokha@example.com',
            'telegram_id' => '987654321',
            'telegram_username' => 'old_handle',
            'avatar' => 'avatars/local-photo.jpg',
            'password' => 'Password@123',
            'role_id' => $studentRole->id,
        ]);

        $payload = $this->signTelegramPayload([
            'id' => '987654321',
            'first_name' => 'Sokha',
            'username' => 'new_handle',
            'photo_url' => 'https://t.me/i/userpic/320/new.jpg',
            'auth_date' => time(),
        ]);

        $response = $this->postJson('/api/v1/auth/telegram/callback', $payload);

        $response->assertOk()
            ->assertJsonPath('user.id', $existing->id)
            ->assertJsonPath('user.email', 'sokha@example.com')
            ->assertJsonPath('user.telegram_username', 'new_handle');

        $existing->refresh();
        $this->assertSame('avatars/local-photo.jpg', $existing->avatar);
        $this->assertSame(1, User::where('telegram_id', '987654321')->count());
    }

    public function test_telegram_callback_rejects_invalid_hash_and_expired_timestamp(): void
    {
        config()->set('services.telegram.bot_token', self::TEST_BOT_TOKEN);

        $badHashPayload = $this->signTelegramPayload([
            'id' => '111222333',
            'first_name' => 'Dara',
            'auth_date' => time(),
        ]);
        $badHashPayload['first_name'] = 'Tampered';

        $this->postJson('/api/v1/auth/telegram/callback', $badHashPayload)
            ->assertStatus(422);

        $expiredPayload = $this->signTelegramPayload([
            'id' => '111222333',
            'first_name' => 'Dara',
            'auth_date' => time() - 90000,
        ]);

        $this->postJson('/api/v1/auth/telegram/callback', $expiredPayload)
            ->assertStatus(422);
    }

    public function test_telegram_browser_redirect_callback_redirects_with_token(): void
    {
        config()->set('services.telegram.bot_token', self::TEST_BOT_TOKEN);
        config()->set('app.frontend_url', 'http://localhost:5173');

        $payload = $this->signTelegramPayload([
            'id' => '555666777',
            'first_name' => 'Vanna',
            'auth_date' => time(),
        ]);

        $response = $this->get('/api/auth/telegram/callback?'.http_build_query($payload));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('http://localhost:5173/auth/telegram/callback?token=', $location);
    }
}
