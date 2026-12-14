<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Examination;
use App\Models\ExaminationAssignment;
use App\Models\Faculty;
use App\Models\Major;
use App\Models\NewsArticle;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiPerformanceOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private Role $adminRole;

    private Role $staffRole;

    private Role $studentRole;

    private Faculty $faculty;

    private Major $major;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::create(['name' => 'admin', 'description' => 'Admin']);
        $this->staffRole = Role::create(['name' => 'staff', 'description' => 'Staff']);
        $this->studentRole = Role::create(['name' => 'student', 'description' => 'Student']);

        $this->faculty = Faculty::create([
            'slug' => 'science',
            'name' => 'Faculty of Science',
            'short_name' => 'Science',
            'is_active' => true,
        ]);

        $this->major = Major::create([
            'faculty_id' => $this->faculty->id,
            'slug' => 'computer-science',
            'name' => 'Computer Science',
            'degree_level' => "Bachelor's",
            'study_modes' => ['Morning'],
            'is_active' => true,
        ]);
    }

    public function test_atomic_reference_and_exam_code_sequences_increment_cleanly(): void
    {
        $r1 = Application::generateReferenceNumber('2026-2027');
        $r2 = Application::generateReferenceNumber('2026-2027');
        $r3 = Application::generateReferenceNumber('2026-2027');

        $this->assertSame('APP-2026-00001', $r1);
        $this->assertSame('APP-2026-00002', $r2);
        $this->assertSame('APP-2026-00003', $r3);

        $e1 = Application::generateExamCode('2026-2027');
        $e2 = Application::generateExamCode('2026-2027');

        $this->assertSame('EX-2026-00001', $e1);
        $this->assertSame('EX-2026-00002', $e2);
    }

    public function test_admin_applications_list_is_lean_and_supports_opt_out_summary(): void
    {
        $admin = User::factory()->create(['role_id' => $this->adminRole->id]);
        $student = User::factory()->create(['role_id' => $this->studentRole->id]);

        $app = Application::create([
            'user_id' => $student->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_SUBMITTED,
            'faculty_id' => $this->faculty->id,
            'major_id' => $this->major->id,
            'submitted_at' => now(),
        ]);

        $app->personalInfo()->create([
            'full_name_english' => 'Sok Dara',
            'email' => $student->email,
        ]);

        Sanctum::actingAs($admin);

        // Default includes summary, omits heavy full documents relation
        $res = $this->getJson('/api/v1/admin/applications')
            ->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('data.0.documents_count', 0);

        $this->assertArrayNotHasKey('documents', $res->json('data.0'));
        $this->assertArrayNotHasKey('progress', $res->json('data.0'));

        // include_summary=0 omits summary block
        $resNoSummary = $this->getJson('/api/v1/admin/applications?include_summary=0')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertArrayNotHasKey('summary', $resNoSummary->json());
    }

    public function test_examination_show_is_lean_and_assignments_endpoint_is_paginated(): void
    {
        $admin = User::factory()->create(['role_id' => $this->adminRole->id]);
        $exam = Examination::create([
            'academic_year' => '2026-2027',
            'faculty_id' => $this->faculty->id,
            'name' => 'Science Entrance Exam',
            'exam_date' => '2027-08-20',
            'start_time' => '08:00 AM',
            'end_time' => '11:00 AM',
            'center_name' => 'Main Campus',
            'building' => 'Building A',
            'room_number' => 'A-101',
            'status' => Examination::STATUS_SCHEDULED,
        ]);

        foreach (['Alice Chan', 'Bora Sok', 'Chenda Lim'] as $idx => $name) {
            $student = User::factory()->create(['role_id' => $this->studentRole->id, 'name' => $name]);
            $app = Application::create([
                'user_id' => $student->id,
                'reference_number' => Application::generateReferenceNumber('2026-2027'),
                'academic_year' => '2026-2027',
                'status' => Application::STATUS_APPROVED,
                'faculty_id' => $this->faculty->id,
                'major_id' => $this->major->id,
            ]);
            $app->personalInfo()->create(['full_name_english' => $name, 'email' => $student->email]);

            ExaminationAssignment::create([
                'examination_id' => $exam->id,
                'application_id' => $app->id,
                'seat_number' => sprintf('S-%03d', $idx + 1),
                'attendance_status' => ExaminationAssignment::ATTENDANCE_PRESENT,
                'result_status' => $idx === 0 ? ExaminationAssignment::RESULT_ACCEPTED : ExaminationAssignment::RESULT_PENDING,
                'graded_at' => $idx === 0 ? now() : null,
            ]);
        }

        Sanctum::actingAs($admin);

        // Lean show returns aggregate counts, not full assignments array
        $showRes = $this->getJson("/api/v1/admin/examinations/{$exam->id}")
            ->assertOk()
            ->assertJsonPath('data.assignments_count', 3)
            ->assertJsonPath('data.graded_count', 1)
            ->assertJsonPath('data.accepted_count', 1);

        $this->assertArrayNotHasKey('assignments', $showRes->json('data'));

        // Paginated assignments endpoint works with per_page and search
        $this->getJson("/api/v1/admin/examinations/{$exam->id}/assignments?per_page=2&page=1")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson("/api/v1/admin/examinations/{$exam->id}/assignments?search=Bora")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.seat_number', 'S-002');
    }

    public function test_news_index_omits_long_content_and_sets_cache_headers(): void
    {
        NewsArticle::create([
            'slug' => 'admissions-2026',
            'title' => 'Admissions 2026 Open',
            'category' => 'Admissions',
            'summary' => 'Short summary here.',
            'content' => str_repeat('Long body content. ', 50),
            'is_published' => true,
            'published_at' => now(),
        ]);

        $listRes = $this->getJson('/api/v1/news')->assertOk();
        $this->assertArrayNotHasKey('content', $listRes->json('data.0'));
        $this->assertStringContainsString('public', (string) $listRes->headers->get('Cache-Control'));

        $showRes = $this->getJson('/api/v1/news/admissions-2026')->assertOk();
        $this->assertArrayHasKey('content', $showRes->json('data'));
    }

    public function test_update_personal_info_does_not_fire_redundant_document_queries(): void
    {
        $student = User::factory()->create(['role_id' => $this->studentRole->id]);
        $app = Application::create([
            'user_id' => $student->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_DRAFT,
        ]);

        Sanctum::actingAs($student);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->putJson("/api/v1/applications/{$app->id}/personal-info", [
            'save_as_draft' => true,
            'full_name_english' => 'Dara Sok',
            'email' => $student->email,
        ])->assertOk();

        $docQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q) => str_contains(strtolower($q['query']), 'application_documents'))
            ->count();

        $this->assertLessThanOrEqual(1, $docQueries);
    }

    public function test_system_settings_are_cached_and_invalidated_on_update(): void
    {
        $admin = User::factory()->create(['role_id' => $this->adminRole->id]);
        Sanctum::actingAs($admin);

        Cache::flush();
        $initial = SystemSetting::allMerged();
        $this->assertSame('First Intake', $initial['intake_name']);
        $this->assertTrue(Cache::has(SystemSetting::CACHE_KEY_MERGED));

        $this->putJson('/api/v1/admin/settings', [
            'intake_name' => 'Second Intake',
        ])->assertOk()->assertJsonPath('data.intake_name', 'Second Intake');

        $this->assertSame('Second Intake', SystemSetting::allMerged()['intake_name']);
    }

    public function test_cached_dashboard_and_reports_contain_only_plain_serializable_arrays(): void
    {
        $admin = User::factory()->create(['role_id' => $this->adminRole->id]);
        $student = User::factory()->create(['role_id' => $this->studentRole->id]);

        $app = Application::create([
            'user_id' => $student->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_SUBMITTED,
            'faculty_id' => $this->faculty->id,
            'major_id' => $this->major->id,
            'submitted_at' => now(),
        ]);
        $app->personalInfo()->create(['full_name_english' => 'Sokha', 'email' => $student->email]);

        Sanctum::actingAs($admin);

        // Switch cache to database driver to verify Laravel 13 allowed_classes=false deserialization
        config(['cache.default' => 'database']);
        Cache::store('database')->clear();

        // Cold + Warm dashboard
        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        $warmDashboard = $this->getJson('/api/v1/admin/dashboard')->assertOk()->json('data');

        $this->assertIsList($warmDashboard['recent_applications']);
        $this->assertIsList($warmDashboard['major_breakdown']);
        $this->assertIsList($warmDashboard['recent_activities']);
        $this->assertSame('Faculty of Science', $warmDashboard['recent_applications'][0]['faculty']['name']);

        // Cold + Warm reports
        $this->getJson('/api/v1/admin/reports')->assertOk();
        $warmReport = $this->getJson('/api/v1/admin/reports')->assertOk()->json('data');

        $this->assertIsList($warmReport['by_faculty']);
        $this->assertIsList($warmReport['by_major']);
    }
}
