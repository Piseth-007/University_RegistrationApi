<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examinations', function (Blueprint $table) {
            $table->id();
            $table->string('academic_year', 20);
            $table->foreignId('faculty_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('major_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->date('exam_date');
            $table->string('start_time', 20);
            $table->string('end_time', 20);
            $table->string('session_name', 120)->default('Morning Session (Session A)');
            $table->string('center_name');
            $table->string('building');
            $table->string('room_number', 100);
            $table->text('center_address')->nullable();
            $table->string('status', 30)->default('scheduled');
            $table->timestamp('results_published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['academic_year', 'status']);
            $table->index(['faculty_id', 'major_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examinations');
    }
};
