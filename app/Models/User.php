<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */

    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'faculty_id',
        'google_id',
        'telegram_id',
        'telegram_username',
        'avatar',
        'phone',
        'current_address',
        'province_city',
        'district',
        'commune',
        'preferred_language',
        'email_notifications',
        'in_app_notifications',
    ];
    protected $hidden = [
        'password',
        'remember_token',
    ];
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'email_notifications' => 'boolean',
            'in_app_notifications' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function portalNotifications(): HasMany
    {
        return $this->hasMany(PortalNotification::class)->latest('id');
    }

    public function toArray(): array
    {
        $array = parent::toArray();

        if (! empty($array['avatar']) && is_string($array['avatar']) && str_starts_with($array['avatar'], 'avatars/')) {
            $version = $this->updated_at?->timestamp ?? time();
            $array['avatar'] = url("/api/v1/avatars/{$this->id}?v={$version}");
        }

        return $array;
    }
}
