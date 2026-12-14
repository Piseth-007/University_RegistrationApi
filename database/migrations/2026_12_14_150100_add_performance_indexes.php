<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->index(['faculty_id', 'status', 'id'], 'idx_apps_faculty_status_id');
            $table->index(['academic_year', 'status'], 'idx_apps_year_status');
            $table->index(['major_id', 'status'], 'idx_apps_major_status');
            $table->index('payment_status', 'idx_apps_payment_status');
        });

        Schema::table('application_documents', function (Blueprint $table) {
            $table->index(['status', 'id'], 'idx_app_docs_status_id');
            $table->index(['document_type', 'status'], 'idx_app_docs_type_status');
        });

        Schema::table('application_status_histories', function (Blueprint $table) {
            $table->index(['application_id', 'id'], 'idx_app_status_hist_app_id');
        });

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->index(['status', 'id'], 'idx_support_tickets_status_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            // Partial indexes tailored to officer workflows (exclude drafts) & public published results
            DB::statement("CREATE INDEX IF NOT EXISTS idx_apps_officer_queue_pg ON applications (faculty_id, status, id DESC) WHERE status <> 'draft'");
            DB::statement("CREATE INDEX IF NOT EXISTS idx_apps_year_status_pg ON applications (academic_year, status) WHERE status <> 'draft'");
            DB::statement('CREATE INDEX IF NOT EXISTS idx_exam_assignments_published_pg ON examination_assignments (published_at DESC, id DESC) WHERE published_at IS NOT NULL');

            // Trigram GIN indexes for fast case-insensitive substring (ILIKE '%...%') search
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_apps_ref_trgm ON applications USING gin (reference_number gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_users_name_trgm ON users USING gin (name gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_users_email_trgm ON users USING gin (email gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_personal_name_en_trgm ON application_personal_infos USING gin (full_name_english gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_personal_phone_trgm ON application_personal_infos USING gin (phone gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_app_docs_orig_name_trgm ON application_documents USING gin (original_name gin_trgm_ops)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS idx_apps_officer_queue_pg');
            DB::statement('DROP INDEX IF EXISTS idx_apps_year_status_pg');
            DB::statement('DROP INDEX IF EXISTS idx_exam_assignments_published_pg');
            DB::statement('DROP INDEX IF EXISTS idx_apps_ref_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_users_name_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_users_email_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_personal_name_en_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_personal_phone_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_app_docs_orig_name_trgm');
        }

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropIndex('idx_support_tickets_status_id');
        });

        Schema::table('application_status_histories', function (Blueprint $table) {
            $table->dropIndex('idx_app_status_hist_app_id');
        });

        Schema::table('application_documents', function (Blueprint $table) {
            $table->dropIndex('idx_app_docs_status_id');
            $table->dropIndex('idx_app_docs_type_status');
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex('idx_apps_faculty_status_id');
            $table->dropIndex('idx_apps_year_status');
            $table->dropIndex('idx_apps_major_status');
            $table->dropIndex('idx_apps_payment_status');
        });
    }
};
