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
        Schema::create('application_academic_backgrounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();

            // High School Information
            $table->string('high_school_name_khmer')->nullable();
            $table->string('high_school_name_english')->nullable();
            $table->string('province_city', 150)->nullable();
            $table->string('district_khan', 150)->nullable();
            $table->string('school_type', 50)->nullable();
            $table->string('graduation_year', 20)->nullable();

            // High School Examination (BacII)
            $table->string('examination_status', 50)->nullable();
            $table->string('examination_year', 20)->nullable();
            $table->string('examination_center')->nullable();
            $table->string('candidate_number', 100)->nullable();
            $table->decimal('total_examination_score', 6, 2)->nullable();
            $table->string('grade_result', 50)->nullable();

            // Previous Education
            $table->string('highest_education_level')->nullable();
            $table->string('previous_institution')->nullable();
            $table->text('additional_qualifications')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('application_academic_backgrounds');
    }
};
