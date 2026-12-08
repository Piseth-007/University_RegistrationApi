<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examination_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examination_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('seat_number', 50);
            $table->string('room_number', 100)->nullable();
            $table->string('attendance_status', 30)->default('assigned');
            $table->json('scores')->nullable();
            $table->decimal('total_score', 6, 2)->nullable();
            $table->decimal('max_total_score', 6, 2)->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->string('overall_grade', 20)->nullable();
            $table->string('result_status', 30)->default('pending');
            $table->text('remarks')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['examination_id', 'result_status']);
            $table->index('published_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_assignments');
    }
};
