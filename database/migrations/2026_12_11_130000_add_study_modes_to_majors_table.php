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
        Schema::table('majors', function (Blueprint $table) {
            $table->json('study_modes')->nullable()->after('study_mode');
        });

        DB::table('majors')
            ->select(['id', 'study_mode', 'study_modes'])
            ->orderBy('id')
            ->each(function (object $major): void {
                if ($major->study_modes !== null) {
                    return;
                }

                $mode = trim((string) ($major->study_mode ?? ''));
                $modes = $mode !== '' ? [$mode] : ['Morning'];

                DB::table('majors')
                    ->where('id', $major->id)
                    ->update([
                        'study_modes' => json_encode($modes),
                    ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('majors', function (Blueprint $table) {
            $table->dropColumn('study_modes');
        });
    }
};
