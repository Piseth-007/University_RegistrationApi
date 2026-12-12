<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Http;

class BakongKhqrService
{
    public const CURRENCY_USD = 'USD';

    public const CURRENCY_KHR = 'KHR';

    private const ISO_CURRENCY_CODES = [
        self::CURRENCY_USD => '840',
        self::CURRENCY_KHR => '116',
    ];

    /**
     * Resolve live Bakong settings from SystemSetting with config() fallback.
     *
     * @return array<string, mixed>
     */
    public function resolveSettings(): array
    {
        try {
            $merged = SystemSetting::allMerged();
        } catch (\Throwable) {
            $merged = [];
        }

        return [
            'account_id' => trim((string) ($merged['bakong_account_id'] ?? config('bakong.account_id', 'rupp_admissions@aclb'))),
            'merchant_name' => trim((string) ($merged['bakong_merchant_name'] ?? config('bakong.merchant_name', 'ROYAL UNIVERSITY OF PHNOM PENH'))),
            'merchant_city' => trim((string) ($merged['bakong_merchant_city'] ?? config('bakong.merchant_city', 'Phnom Penh'))),
            'store_label' => trim((string) ($merged['bakong_store_label'] ?? config('bakong.store_label', 'RUPP Admissions'))),
            'default_fee_usd' => (float) ($merged['bakong_default_fee_usd'] ?? config('bakong.default_fee_usd', 15.00)),
            'khr_rate' => max(1, (int) ($merged['bakong_khr_rate'] ?? config('bakong.khr_exchange_rate', 4000))),
            'qr_ttl_minutes' => max(1, (int) ($merged['bakong_qr_ttl_minutes'] ?? config('bakong.qr_ttl_minutes', 30))),
            'api_token' => trim((string) (($merged['bakong_api_token'] ?? '') !== '' ? $merged['bakong_api_token'] : config('bakong.api_token', ''))),
            'api_base_url' => rtrim((string) config('bakong.api_base_url', 'https://api-bakong.nbc.gov.kh/v1'), '/'),
        ];
    }

    /**
     * Generate an EMVCo / NBC Bakong-compliant Individual Dynamic KHQR payload.
     *
     * @return array{
     *   qr_string: string,
     *   md5: string,
     *   currency: string,
     *   amount: float|int,
     *   fee_usd: float,
     *   fee_khr: int,
     *   formatted_amount: string,
     *   merchant_name: string,
     *   merchant_city: string,
     *   bakong_account_id: string,
     *   bill_number: string,
     *   ttl_seconds: int,
     *   expires_at: string,
     *   bakong_live_enabled: bool
     * }
     */
    public function generateIndividualKhqr(
        string $billNumber,
        string $currency = self::CURRENCY_USD,
        ?float $amountUsd = null,
    ): array {
        $cfg = $this->resolveSettings();

        $currency = strtoupper($currency) === self::CURRENCY_KHR
            ? self::CURRENCY_KHR
            : self::CURRENCY_USD;

        $accountId = $cfg['account_id'] ?: 'rupp_admissions@aclb';
        $merchantName = substr($cfg['merchant_name'] ?: 'ROYAL UNIVERSITY OF PHNOM PENH', 0, 25);
        $merchantCity = substr($cfg['merchant_city'] ?: 'Phnom Penh', 0, 15);
        $storeLabel = substr($cfg['store_label'] ?: 'RUPP Admissions', 0, 25);

        $feeUsd = $amountUsd !== null && $amountUsd > 0
            ? round($amountUsd, 2)
            : round((float) $cfg['default_fee_usd'], 2);

        $khrRate = (int) $cfg['khr_rate'];
        $feeKhr = (int) round($feeUsd * $khrRate);

        $amount = $currency === self::CURRENCY_KHR ? $feeKhr : $feeUsd;

        $amountStr = $currency === self::CURRENCY_KHR
            ? (string) $feeKhr
            : number_format($feeUsd, 2, '.', '');

        $formattedAmount = $currency === self::CURRENCY_KHR
            ? number_format($feeKhr, 0, '.', ',')
            : number_format($feeUsd, 2, '.', ',');

        $ttlMinutes = (int) $cfg['qr_ttl_minutes'];
        $ttlSeconds = $ttlMinutes * 60;
        $createdAtMs = (int) floor(microtime(true) * 1000);
        $expiresAt = now()->addMinutes($ttlMinutes);
        $expiresAtMs = $expiresAt->getTimestampMs();

        $sanitizedBill = substr(preg_replace('/[^A-Za-z0-9\-_]/', '', $billNumber) ?: 'APP', 0, 25);

        // Tag 29: Merchant Account Information (Bakong Individual)
        $merchantAccountInfo = $this->tlv('00', $accountId);

        // Tag 62: Additional Data Field Template (01 = Bill Number, 03 = Store Label)
        $additionalData = $this->tlv('01', $sanitizedBill)
            .$this->tlv('03', $storeLabel);

        // Tag 99: Bakong Timestamp (00 = Creation Timestamp ms, 01 = Expiration Timestamp ms)
        $timestampData = $this->tlv('00', (string) $createdAtMs)
            .$this->tlv('01', (string) $expiresAtMs);

        $payloadWithoutCrc = ''
            .$this->tlv('00', '01')                                      // Payload Format Indicator
            .$this->tlv('01', '12')                                      // Point of Initiation Method: Dynamic (12)
            .$this->tlv('29', $merchantAccountInfo)                      // Bakong Individual Account
            .$this->tlv('52', '5999')                                    // Merchant Category Code
            .$this->tlv('53', self::ISO_CURRENCY_CODES[$currency])       // Transaction Currency (840 USD / 116 KHR)
            .$this->tlv('54', $amountStr)                                // Dynamic Transaction Amount
            .$this->tlv('58', 'KH')                                      // Country Code
            .$this->tlv('59', $merchantName)                             // Merchant Name
            .$this->tlv('60', $merchantCity)                             // Merchant City
            .$this->tlv('62', $additionalData)                           // Additional Data (Dynamic Bill Number)
            .$this->tlv('99', $timestampData)                            // Dynamic Creation + Expiration Timestamp
            .'6304';                                                     // CRC Tag + Length

        $crc = $this->crc16CcittFalse($payloadWithoutCrc);
        $qrString = $payloadWithoutCrc.$crc;

        return [
            'qr_string' => $qrString,
            'md5' => md5($qrString),
            'currency' => $currency,
            'amount' => $amount,
            'fee_usd' => $feeUsd,
            'fee_khr' => $feeKhr,
            'formatted_amount' => $formattedAmount,
            'merchant_name' => $merchantName,
            'merchant_city' => $merchantCity,
            'bakong_account_id' => $accountId,
            'bill_number' => $sanitizedBill,
            'ttl_seconds' => $ttlSeconds,
            'expires_at' => $expiresAt->toIso8601String(),
            'bakong_live_enabled' => $cfg['api_token'] !== '',
        ];
    }

    public function isLiveApiEnabled(): bool
    {
        return $this->resolveSettings()['api_token'] !== '';
    }

    /**
     * Check payment status against NBC Bakong Open API by KHQR MD5 hash.
     *
     * @return array{
     *   paid: bool,
     *   live_checked: bool,
     *   transaction_hash: string|null,
     *   amount: float|null,
     *   currency: string|null,
     *   message: string
     * }
     */
    public function checkTransactionByMd5(string $md5): array
    {
        $cfg = $this->resolveSettings();
        $token = $cfg['api_token'];

        if ($token === '') {
            return [
                'paid' => false,
                'live_checked' => false,
                'transaction_hash' => null,
                'amount' => null,
                'currency' => null,
                'message' => 'Bakong Open API token is not configured. Please upload your payment slip and transaction reference ID.',
            ];
        }

        $baseUrl = $cfg['api_base_url'];

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(10)
                ->post("{$baseUrl}/check_transaction_by_md5", [
                    'md5' => $md5,
                ]);

            if (! $response->successful()) {
                return [
                    'paid' => false,
                    'live_checked' => true,
                    'transaction_hash' => null,
                    'amount' => null,
                    'currency' => null,
                    'message' => 'Bakong verification service returned HTTP '.$response->status().'.',
                ];
            }

            $json = $response->json();
            $responseCode = (int) ($json['responseCode'] ?? -1);
            $data = is_array($json['data'] ?? null) ? $json['data'] : null;

            if ($responseCode === 0 && $data) {
                return [
                    'paid' => true,
                    'live_checked' => true,
                    'transaction_hash' => (string) ($data['hash'] ?? $data['externalRef'] ?? $md5),
                    'amount' => isset($data['amount']) ? (float) $data['amount'] : null,
                    'currency' => isset($data['currency']) ? (string) $data['currency'] : null,
                    'message' => 'Bakong KHQR payment verified automatically.',
                ];
            }

            return [
                'paid' => false,
                'live_checked' => true,
                'transaction_hash' => null,
                'amount' => null,
                'currency' => null,
                'message' => (string) ($json['responseMessage'] ?? 'Transaction not yet received by Bakong.'),
            ];
        } catch (\Throwable) {
            return [
                'paid' => false,
                'live_checked' => false,
                'transaction_hash' => null,
                'amount' => null,
                'currency' => null,
                'message' => 'Unable to reach Bakong API right now. You may upload your payment slip instead.',
            ];
        }
    }

    private function tlv(string $tag, string $value): string
    {
        $length = str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT);

        return $tag.$length.$value;
    }

    /**
     * EMVCo CRC-16/CCITT-FALSE (polynomial 0x1021, initial value 0xFFFF).
     */
    public function crc16CcittFalse(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);

        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($data[$i]) << 8);
            for ($bit = 0; $bit < 8; $bit++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
