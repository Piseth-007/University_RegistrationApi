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
        Schema::create('majors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained()->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('degree_level');
            $table->string('study_mode');
            $table->string('duration')->nullable();
            $table->string('degree_awarded')->nullable();
            $table->text('summary')->nullable();
            $table->text('introduction')->nullable();
            $table->json('learning_objectives')->nullable();
            $table->json('curriculum')->nullable();
            $table->json('admission_requirements')->nullable();
            $table->json('career_opportunities')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('majors');
    }
};
