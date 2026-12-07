<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('faculties', function (Blueprint $table) {
            $table->index('is_active', 'faculties_is_active_idx');
        });

        Schema::table('majors', function (Blueprint $table) {
            $table->index('is_active', 'majors_is_active_idx');
            $table->index(
                ['is_active', 'faculty_id', 'degree_level', 'study_mode'],
                'majors_catalog_filter_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('faculties', function (Blueprint $table) {
            $table->dropIndex('faculties_is_active_idx');
        });

        Schema::table('majors', function (Blueprint $table) {
            $table->dropIndex('majors_is_active_idx');
            $table->dropIndex('majors_catalog_filter_idx');
        });
    }
};
