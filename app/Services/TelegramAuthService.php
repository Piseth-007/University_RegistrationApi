<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

class TelegramAuthService
{
    private const ALLOWED_FIELDS = [
        'id',
        'first_name',
        'last_name',
        'username',
        'photo_url',
        'auth_date',
    ];

    /**
     * Public Telegram configuration safe to expose to the SPA (never includes the bot token).
     *
     * @return array{enabled: bool, bot_id: ?string, bot_username: ?string}
     */
    public function getPublicConfig(): array
    {
        $botToken = trim((string) config('services.telegram.bot_token', ''));
        $configuredBotId = trim((string) config('services.telegram.bot_id', ''));
        $botUsername = ltrim(trim((string) config('services.telegram.bot_username', '')), '@');

        $botId = $configuredBotId !== '' ? $configuredBotId : $this->extractBotId($botToken);
        $enabled = $botToken !== '' && $botId !== null;

        return [
            'enabled' => $enabled,
            'bot_id' => $enabled ? $botId : null,
            'bot_username' => $enabled && $botUsername !== '' ? $botUsername : null,
        ];
    }

    /**
     * Cryptographically verify Telegram Login Widget / OAuth payload using HMAC-SHA-256.
     *
     * @param  array<string, mixed>  $payload
     * @return array{telegram_id: string, name: string, username: ?string, photo_url: ?string, auth_date: int}
     */
    public function verifyPayload(array $payload): array
    {
        $botToken = trim((string) config('services.telegram.bot_token', ''));
        if ($botToken === '') {
            throw new RuntimeException('Telegram login is not configured on the server.');
        }

        $hash = strtolower(trim((string) ($payload['hash'] ?? '')));
        $rawId = trim((string) ($payload['id'] ?? ''));
        $firstName = trim((string) ($payload['first_name'] ?? ''));
        $rawAuthDate = $payload['auth_date'] ?? null;

        if ($hash === '' || ! ctype_xdigit($hash) || strlen($hash) !== 64) {
            throw new InvalidArgumentException('Invalid Telegram authentication signature.');
        }

        if ($rawId === '' || ! ctype_digit($rawId)) {
            throw new InvalidArgumentException('Invalid Telegram user identifier.');
        }

        if ($firstName === '') {
            throw new InvalidArgumentException('Telegram profile first name is required.');
        }

        if (! is_numeric($rawAuthDate)) {
            throw new InvalidArgumentException('Invalid Telegram authentication timestamp.');
        }

        $authDate = (int) $rawAuthDate;
        $maxAge = max(60, (int) config('services.telegram.auth_max_age', 86400));
        $now = time();

        if ($authDate > $now + 60) {
            throw new InvalidArgumentException('Telegram authentication timestamp is in the future.');
        }

        if (($now - $authDate) > $maxAge) {
            throw new InvalidArgumentException('Telegram authentication data has expired. Please try again.');
        }

        // Build data-check-string strictly from whitelisted non-empty Telegram fields
        $checkFields = [];
        foreach (self::ALLOWED_FIELDS as $field) {
            if (! array_key_exists($field, $payload)) {
                continue;
            }
            $value = $payload[$field];
            if ($value === null || $value === '') {
                continue;
            }
            if (! is_scalar($value)) {
                throw new InvalidArgumentException("Invalid Telegram field value for {$field}.");
            }
            $checkFields[$field] = (string) $value;
        }

        ksort($checkFields, SORT_STRING);

        $lines = [];
        foreach ($checkFields as $key => $value) {
            $lines[] = "{$key}={$value}";
        }
        $dataCheckString = implode("\n", $lines);

        $secretKey = hash('sha256', $botToken, true);
        $expectedHash = hash_hmac('sha256', $dataCheckString, $secretKey);

        if (! hash_equals($expectedHash, $hash)) {
            throw new InvalidArgumentException('Telegram authentication verification failed.');
        }

        $lastName = isset($payload['last_name']) ? trim((string) $payload['last_name']) : '';
        $username = isset($payload['username']) ? ltrim(trim((string) $payload['username']), '@') : '';
        $photoUrl = isset($payload['photo_url']) ? trim((string) $payload['photo_url']) : '';

        if ($photoUrl !== '' && ! filter_var($photoUrl, FILTER_VALIDATE_URL)) {
            $photoUrl = '';
        }

        $fullName = trim($firstName.' '.$lastName);
        if ($fullName === '') {
            $fullName = $username !== '' ? $username : "Telegram User {$rawId}";
        }

        return [
            'telegram_id' => $rawId,
            'name' => $fullName,
            'username' => $username !== '' ? $username : null,
            'photo_url' => $photoUrl !== '' ? $photoUrl : null,
            'auth_date' => $authDate,
        ];
    }

    private function extractBotId(string $botToken): ?string
    {
        if ($botToken === '' || ! str_contains($botToken, ':')) {
            return null;
        }

        [$prefix] = explode(':', $botToken, 2);
        $prefix = trim($prefix);

        return ($prefix !== '' && ctype_digit($prefix)) ? $prefix : null;
    }
}
