<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Ensure every major has study_modes populated before dropping study_mode.
        if (Schema::hasColumn('majors', 'study_mode') && Schema::hasColumn('majors', 'study_modes')) {
            DB::table('majors')
                ->select(['id', 'study_mode', 'study_modes'])
                ->orderBy('id')
                ->each(function (object $major): void {
                    $decoded = is_string($major->study_modes)
                        ? json_decode($major->study_modes, true)
                        : $major->study_modes;

                    if (is_array($decoded) && count($decoded) > 0) {
                        return;
                    }

                    $fallback = trim((string) ($major->study_mode ?? ''));
                    $modes = $fallback !== '' ? [$fallback] : ['Morning'];

                    DB::table('majors')
                        ->where('id', $major->id)
                        ->update([
                            'study_modes' => json_encode($modes),
                        ]);
                });
        }

        Schema::table('majors', function (Blueprint $table) {
            $table->dropIndex('majors_catalog_filter_idx');
            $table->dropColumn('study_mode');
            $table->index(
                ['is_active', 'faculty_id', 'degree_level'],
                'majors_catalog_filter_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('majors', function (Blueprint $table) {
            $table->dropIndex('majors_catalog_filter_idx');
            $table->string('study_mode')->default('Morning')->after('degree_level');
            $table->index(
                ['is_active', 'faculty_id', 'degree_level', 'study_mode'],
                'majors_catalog_filter_idx'
            );
        });

        DB::table('majors')
            ->select(['id', 'study_modes'])
            ->orderBy('id')
            ->each(function (object $major): void {
                $decoded = is_string($major->study_modes)
                    ? json_decode($major->study_modes, true)
                    : $major->study_modes;

                $first = is_array($decoded) && count($decoded) > 0 ? (string) $decoded[0] : 'Morning';

                DB::table('majors')
                    ->where('id', $major->id)
                    ->update(['study_mode' => $first]);
            });
    }
};
