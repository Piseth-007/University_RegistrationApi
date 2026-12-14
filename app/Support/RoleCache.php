<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class RoleCache
{
    private const CACHE_KEY = 'system:roles:id_to_name';

    /**
     * Resolve a user's role name without triggering a DB query on every request.
     */
    public static function nameForUser(User $user): ?string
    {
        if ($user->relationLoaded('role')) {
            return $user->role?->name;
        }

        if ($user->role_id === null) {
            return null;
        }

        $roleId = (int) $user->role_id;
        $map = self::idToNameMap();

        if (isset($map[$roleId])) {
            return $map[$roleId];
        }

        // Refresh once in case a new role was just inserted (e.g. in tests or seeding)
        self::forget();
        $map = self::idToNameMap();

        return $map[$roleId] ?? null;
    }

    public static function scopedFacultyId(User $officer): ?int
    {
        if (self::nameForUser($officer) === 'staff' && $officer->faculty_id !== null) {
            return (int) $officer->faculty_id;
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    public static function idToNameMap(): array
    {
        return Cache::remember(self::CACHE_KEY, 86400, function (): array {
            return Role::query()->pluck('name', 'id')->all();
        });
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
