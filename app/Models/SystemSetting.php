<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class SystemSetting extends Model
{
    use HasFactory;

    public const CACHE_KEY_MERGED = 'system:settings:merged';

    protected $fillable = [
        'key',
        'value',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function defaults(): array
    {
        return [
            'active_academic_year' => Application::defaultAcademicYear(),
            'intake_name' => 'First Intake',
            'applications_open' => true,
            'application_open_date' => null,
            'application_deadline' => null,
            'results_publicly_visible' => true,
            'maintenance_mode' => false,
            'bakong_account_id' => (string) config('bakong.account_id', 'rupp_admissions@aclb'),
            'bakong_merchant_name' => (string) config('bakong.merchant_name', 'ROYAL UNIVERSITY OF PHNOM PENH'),
            'bakong_merchant_city' => (string) config('bakong.merchant_city', 'Phnom Penh'),
            'bakong_store_label' => (string) config('bakong.store_label', 'RUPP Admissions'),
            'bakong_default_fee_usd' => (float) config('bakong.default_fee_usd', 15.00),
            'bakong_khr_rate' => (int) config('bakong.khr_exchange_rate', 4000),
            'bakong_qr_ttl_minutes' => (int) config('bakong.qr_ttl_minutes', 30),
            'bakong_api_token' => (string) config('bakong.api_token', ''),
        ];
    }

    public static function allMerged(): array
    {
        return Cache::remember(self::CACHE_KEY_MERGED, 3600, static function (): array {
            $defaults = static::defaults();
            $stored = static::query()->pluck('value', 'key')->all();

            foreach ($stored as $key => $wrapped) {
                if (array_key_exists($key, $defaults)) {
                    $defaults[$key] = is_array($wrapped) && array_key_exists('val', $wrapped)
                        ? $wrapped['val']
                        : $wrapped;
                }
            }

            return $defaults;
        });
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY_MERGED);
    }
}
