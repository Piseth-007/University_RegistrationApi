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
            $table->string('high_school_graduation_year', 20)->nullable();
            $table->string('high_school_province_city', 150)->nullable();

            // Secondary School Information
            $table->string('secondary_school_name')->nullable();
            $table->string('secondary_school_graduation_year', 20)->nullable();
            $table->string('secondary_school_province_city', 150)->nullable();

            // Primary School Information
            $table->string('primary_school_name')->nullable();
            $table->string('primary_school_graduation_year', 20)->nullable();
            $table->string('primary_school_province_city', 150)->nullable();

            // BacII Information
            $table->string('bacll_grade', 10)->nullable();
            $table->string('bacll_year', 10)->nullable();
            $table->string('examination_place', 150)->nullable();
            $table->string('examination_date')->nullable();
            $table->string('certificate_number')->nullable();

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
