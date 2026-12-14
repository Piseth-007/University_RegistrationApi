<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

class DashboardCache
{
    private const VERSION_KEY = 'analytics:cache:version';

    public static function version(): int
    {
        return (int) Cache::rememberForever(self::VERSION_KEY, static fn (): int => 1);
    }

    public static function bump(): void
    {
        if (Cache::has(self::VERSION_KEY)) {
            Cache::increment(self::VERSION_KEY);
        } else {
            Cache::forever(self::VERSION_KEY, 2);
        }
    }

    public static function key(string $prefix, ?int $scopedFacultyId, string $academicYear): string
    {
        return sprintf(
            '%s:v%d:f_%s:y_%s',
            $prefix,
            self::version(),
            $scopedFacultyId === null ? 'all' : $scopedFacultyId,
            $academicYear,
        );
    }
}
