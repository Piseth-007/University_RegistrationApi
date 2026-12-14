<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SequenceService
{
    /**
     * Atomically increment and return the next integer value for a named sequence.
     *
     * On PostgreSQL, executes a single atomic UPSERT ... RETURNING statement.
     * On SQLite/MySQL (e.g., local tests), uses a locked transaction.
     *
     * @param  callable():int|null  $seedResolver  Optional callback invoked only when initializing a missing sequence.
     */
    public function next(string $name, ?callable $seedResolver = null): int
    {
        $now = now()->toDateTimeString();

        if (DB::getDriverName() === 'pgsql') {
            $row = DB::selectOne(
                'UPDATE sequences SET current_value = current_value + 1, updated_at = ? WHERE name = ? RETURNING current_value',
                [$now, $name]
            );

            if ($row !== null) {
                return (int) $row->current_value;
            }

            $seed = $seedResolver ? max(0, (int) $seedResolver()) : 0;
            $initial = $seed + 1;

            $inserted = DB::selectOne(
                'INSERT INTO sequences (name, current_value, created_at, updated_at)
                 VALUES (?, ?, ?, ?)
                 ON CONFLICT (name)
                 DO UPDATE SET current_value = GREATEST(sequences.current_value, ?) + 1, updated_at = EXCLUDED.updated_at
                 RETURNING current_value',
                [$name, $initial, $now, $now, $seed]
            );

            return (int) $inserted->current_value;
        }

        return DB::transaction(function () use ($name, $seedResolver, $now): int {
            $row = DB::table('sequences')
                ->where('name', $name)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                $seed = $seedResolver ? max(0, (int) $seedResolver()) : 0;
                $next = $seed + 1;

                DB::table('sequences')->insert([
                    'name' => $name,
                    'current_value' => $next,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return $next;
            }

            $next = ((int) $row->current_value) + 1;

            DB::table('sequences')
                ->where('name', $name)
                ->update([
                    'current_value' => $next,
                    'updated_at' => $now,
                ]);

            return $next;
        });
    }
}
