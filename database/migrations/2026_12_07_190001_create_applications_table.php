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
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reference_number')->unique();
            $table->string('academic_year')->default('2026-2027');
            $table->string('status')->default('draft')->index();

            // Step 3: Faculty & Major Selection
            $table->foreignId('faculty_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('major_id')->nullable()->constrained()->nullOnDelete();
            $table->string('degree_level')->nullable();
            $table->string('study_mode')->nullable();

            // Step 5: Declaration & Submission
            $table->boolean('declaration_accepted')->default(false);
            $table->timestamp('submitted_at')->nullable();

            // Review & Officer Feedback
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('officer_feedback')->nullable();
            $table->text('correction_reason')->nullable();
            $table->text('required_document_or_info')->nullable();
            $table->date('correction_deadline')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'academic_year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
