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
        Schema::table('application_personal_infos', function (Blueprint $table) {
            // Sibling Information
            $table->unsignedTinyInteger('siblings_total')->nullable()->after('village');
            $table->unsignedTinyInteger('birth_order')->nullable()->after('siblings_total');
            $table->unsignedTinyInteger('siblings_male')->nullable()->after('birth_order');
            $table->unsignedTinyInteger('siblings_female')->nullable()->after('siblings_male');

            // Father's Information
            $table->string('father_name_khmer')->nullable()->after('siblings_female');
            $table->string('father_status', 30)->nullable()->after('father_full_name');
            $table->date('father_date_of_birth')->nullable()->after('father_status');
            $table->string('father_nationality', 100)->nullable()->after('father_date_of_birth');
            $table->string('father_ethnicity', 100)->nullable()->after('father_nationality');

            // Mother's Information
            $table->string('mother_name_khmer')->nullable()->after('father_occupation');
            $table->string('mother_status', 30)->nullable()->after('mother_full_name');
            $table->date('mother_date_of_birth')->nullable()->after('mother_status');
            $table->string('mother_nationality', 100)->nullable()->after('mother_date_of_birth');
            $table->string('mother_ethnicity', 100)->nullable()->after('mother_nationality');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('application_personal_infos', function (Blueprint $table) {
            $table->dropColumn([
                'siblings_total',
                'birth_order',
                'siblings_male',
                'siblings_female',
                'father_name_khmer',
                'father_status',
                'father_date_of_birth',
                'father_nationality',
                'father_ethnicity',
                'mother_name_khmer',
                'mother_status',
                'mother_date_of_birth',
                'mother_nationality',
                'mother_ethnicity',
            ]);
        });
    }
};
