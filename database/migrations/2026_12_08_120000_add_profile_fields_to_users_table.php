<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('avatar');
            $table->text('current_address')->nullable()->after('phone');
            $table->string('province_city', 100)->nullable()->after('current_address');
            $table->string('district', 100)->nullable()->after('province_city');
            $table->string('commune', 100)->nullable()->after('district');
            $table->string('preferred_language', 20)->default('en')->after('commune');
            $table->boolean('email_notifications')->default(true)->after('preferred_language');
            $table->boolean('in_app_notifications')->default(true)->after('email_notifications');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'phone',
                'current_address',
                'province_city',
                'district',
                'commune',
                'preferred_language',
                'email_notifications',
                'in_app_notifications',
            ]);
        });
    }
};
