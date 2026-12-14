<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class QuerySearch
{
    public static function isPostgres(): bool
    {
        return DB::getDriverName() === 'pgsql';
    }

    public static function whereLike(Builder $query, string $column, string $term): Builder
    {
        $escaped = self::escapeLike($term);

        if (self::isPostgres()) {
            return $query->where($column, 'ilike', "%{$escaped}%");
        }

        return $query->whereRaw("LOWER({$column}) LIKE ? ESCAPE '\\'", ['%'.strtolower($escaped).'%']);
    }

    public static function orWhereLike(Builder $query, string $column, string $term): Builder
    {
        $escaped = self::escapeLike($term);

        if (self::isPostgres()) {
            return $query->orWhere($column, 'ilike', "%{$escaped}%");
        }

        return $query->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '\\'", ['%'.strtolower($escaped).'%']);
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
