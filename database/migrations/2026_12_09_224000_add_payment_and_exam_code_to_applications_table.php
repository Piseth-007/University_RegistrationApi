<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('payment_method', 50)->nullable()->after('study_mode');
            $table->string('payment_reference', 120)->nullable()->after('payment_method');
            $table->decimal('payment_amount', 8, 2)->default(15.00)->after('payment_reference');
            $table->string('payment_status', 30)->default('unpaid')->after('payment_amount');
            $table->timestamp('payment_submitted_at')->nullable()->after('payment_status');
            $table->string('exam_code', 50)->nullable()->unique()->after('reference_number');

            $table->index('payment_status');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex(['payment_status']);
            $table->dropUnique(['exam_code']);
            $table->dropColumn([
                'payment_method',
                'payment_reference',
                'payment_amount',
                'payment_status',
                'payment_submitted_at',
                'exam_code',
            ]);
        });
    }
};
