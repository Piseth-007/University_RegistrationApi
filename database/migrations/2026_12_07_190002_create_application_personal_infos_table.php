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
        Schema::create('application_personal_infos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();

            // Personal Details
            $table->string('full_name_khmer')->nullable();
            $table->string('full_name_english')->nullable();
            $table->string('gender', 20)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('nationality', 100)->nullable();
            $table->string('place_of_birth')->nullable();
            $table->string('national_id_or_passport', 100)->nullable();

            // Contact Information
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('current_address')->nullable();
            $table->string('province_city', 150)->nullable();
            $table->string('district_khan', 150)->nullable();
            $table->string('commune_sangkat', 150)->nullable();
            $table->string('village', 150)->nullable();

            // Family & Emergency Contact Information
            $table->string('father_full_name')->nullable();
            $table->string('father_occupation')->nullable();
            $table->string('mother_full_name')->nullable();
            $table->string('mother_occupation')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone', 50)->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('application_personal_infos');
    }
};
