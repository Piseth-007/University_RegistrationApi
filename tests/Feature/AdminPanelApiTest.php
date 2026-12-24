<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ExaminationAssignment;
use App\Models\Faculty;
use App\Models\Major;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPanelApiTest extends TestCase
{
    use RefreshDatabase;

    private Role $adminRole;
    private Role $staffRole;
    private Role $studentRole;
    private Faculty $scienceFaculty;
    private Major $csMajor;
    private Faculty $engFaculty;
    private Major $iteMajor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::create(['name' => 'admin', 'description' => 'System administrator']);
        $this->staffRole = Role::create(['name' => 'staff', 'description' => 'University Staff']);
        $this->studentRole = Role::create(['name' => 'student', 'description' => 'University Student']);

        $this->scienceFaculty = Faculty::create([
            'slug' => 'faculty-of-science',
            'name' => 'Faculty of Science',
            'short_name' => 'Science',
            'is_active' => true,
        ]);

        $this->csMajor = Major::create([
            'faculty_id' => $this->scienceFaculty->id,
            'slug' => 'computer-science',
            'name' => 'Computer Science',
            'degree_level' => "Bachelor's",
            'study_modes' => ['Morning'],
            'is_active' => true,
        ]);

        $this->engFaculty = Faculty::create([
            'slug' => 'faculty-of-engineering',
            'name' => 'Faculty of Engineering',
            'short_name' => 'Engineering',
            'is_active' => true,
        ]);

        $this->iteMajor = Major::create([
            'faculty_id' => $this->engFaculty->id,
            'slug' => 'ite',
            'name' => 'Information Technology Engineering',
            'degree_level' => "Bachelor's",
            'study_modes' => ['Morning'],
            'is_active' => true,
        ]);
    }

    public function test_non_admins_cannot_access_admin_only_endpoints(): void
    {
        $student = User::factory()->create(['role_id' => $this->studentRole->id]);
        $staff = User::factory()->create([
            'role_id' => $this->staffRole->id,
            'faculty_id' => $this->scienceFaculty->id,
        ]);

        Sanctum::actingAs($student);
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
        $this->getJson('/api/v1/admin/reports')->assertForbidden();

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
        // Staff can view reports scoped to their faculty
        $this->getJson('/api/v1/admin/reports')
            ->assertOk()
            ->assertJsonPath('data.scoped_faculty_id', $this->scienceFaculty->id);
    }

    public function test_admin_can_manage_users_and_audit_logs_are_recorded(): void
    {
        $admin = User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'admin@rupp.edu.kh',
            'role_id' => $this->adminRole->id,
        ]);

        Sanctum::actingAs($admin);

        // Create staff user assigned to Science faculty
        $createRes = $this->postJson('/api/v1/admin/users', [
            'name' => 'Officer Sophea',
            'email' => 'sophea@rupp.edu.kh',
            'password' => 'SecurePass123!',
            'role' => 'staff',
            'faculty_id' => $this->scienceFaculty->id,
            'phone' => '+855 12 999 888',
        ])
            ->assertCreated()
            ->assertJsonPath('data.role.name', 'staff')
            ->assertJsonPath('data.faculty.id', $this->scienceFaculty->id);

        $staffId = $createRes->json('data.id');

        // List & filter users
        $this->getJson('/api/v1/admin/users?role=staff&search=Sophea')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.admin', 1)
            ->assertJsonPath('summary.staff', 1);

        // Update staff user
        $this->putJson("/api/v1/admin/users/{$staffId}", [
            'name' => 'Officer Sophea Updated',
            'faculty_id' => $this->engFaculty->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Officer Sophea Updated')
            ->assertJsonPath('data.faculty.id', $this->engFaculty->id);

        // Admin cannot demote or delete themselves
        $this->putJson("/api/v1/admin/users/{$admin->id}", ['role' => 'staff'])->assertStatus(422);
        $this->deleteJson("/api/v1/admin/users/{$admin->id}")->assertStatus(422);

        // Delete staff user
        $this->deleteJson("/api/v1/admin/users/{$staffId}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $staffId]);

        // Audit logs captured all 3 events
        $this->getJson('/api/v1/admin/audit-logs')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->getJson('/api/v1/admin/audit-logs?action=user.created')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_admin_can_view_reports_and_update_settings(): void
    {
        $admin = User::factory()->create(['role_id' => $this->adminRole->id]);
        $student1 = User::factory()->create(['role_id' => $this->studentRole->id]);
        $student2 = User::factory()->create(['role_id' => $this->studentRole->id]);

        Application::create([
            'user_id' => $student1->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_APPROVED,
            'faculty_id' => $this->scienceFaculty->id,
            'major_id' => $this->csMajor->id,
        ]);

        Application::create([
            'user_id' => $student2->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_REJECTED,
            'faculty_id' => $this->engFaculty->id,
            'major_id' => $this->iteMajor->id,
        ]);

        Sanctum::actingAs($admin);

        // Reports
        $this->getJson('/api/v1/admin/reports?academic_year=2026-2027')
            ->assertOk()
            ->assertJsonPath('data.overview.total_applications', 2)
            ->assertJsonPath('data.overview.approved', 1)
            ->assertJsonPath('data.overview.rejected', 1)
            ->assertJsonPath('data.overview.approval_rate', 50)
            ->assertJsonCount(2, 'data.by_faculty');

        // Default settings
        $this->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.applications_open', true)
            ->assertJsonPath('data.results_publicly_visible', true);

        // Update settings
        $this->putJson('/api/v1/admin/settings', [
            'active_academic_year' => '2027-2028',
            'intake_name' => 'Second Intake',
            'applications_open' => false,
            'application_open_date' => '2027-01-10',
            'application_deadline' => '2027-03-15',
            'results_publicly_visible' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.active_academic_year', '2027-2028')
            ->assertJsonPath('data.intake_name', 'Second Intake')
            ->assertJsonPath('data.applications_open', false)
            ->assertJsonPath('data.results_publicly_visible', false);

        // Audit log recorded settings update
        $this->getJson('/api/v1/admin/audit-logs?action=settings.updated')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_audit_logs_record_decisions_examinations_and_catalog_changes_and_support_search(): void
    {
        $admin = User::factory()->create([
            'name' => 'Audit Admin',
            'email' => 'audit-admin@rupp.edu.kh',
            'role_id' => $this->adminRole->id,
        ]);
        $student1 = User::factory()->create(['role_id' => $this->studentRole->id]);
        $student2 = User::factory()->create(['role_id' => $this->studentRole->id]);

        $appApprove = Application::create([
            'user_id' => $student1->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_SUBMITTED,
            'faculty_id' => $this->scienceFaculty->id,
            'major_id' => $this->csMajor->id,
        ]);

        $appReject = Application::create([
            'user_id' => $student2->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_SUBMITTED,
            'faculty_id' => $this->engFaculty->id,
            'major_id' => $this->iteMajor->id,
        ]);

        Sanctum::actingAs($admin);

        // Approve & reject applications
        $this->patchJson("/api/v1/admin/applications/{$appApprove->id}/decision", [
            'decision' => Application::STATUS_APPROVED,
            'officer_feedback' => 'Meets all criteria.',
        ])->assertOk();

        $this->patchJson("/api/v1/admin/applications/{$appReject->id}/decision", [
            'decision' => Application::STATUS_REJECTED,
            'officer_feedback' => 'Missing prerequisites.',
        ])->assertOk();

        // Grade the auto-created examination assignment and publish results
        $assignment = ExaminationAssignment::where('application_id', $appApprove->id)->firstOrFail();
        $assignment->update([
            'total_score' => 88.5,
            'max_total_score' => 100,
            'percentage' => 88.5,
            'result_status' => ExaminationAssignment::RESULT_ACCEPTED,
            'graded_at' => now(),
            'graded_by' => $admin->id,
        ]);

        $this->postJson("/api/v1/admin/examinations/{$assignment->examination_id}/publish-results")
            ->assertOk();

        // Create faculty
        $this->postJson('/api/v1/admin/faculties', [
            'name' => 'Faculty of Education',
            'short_name' => 'Education',
            'description' => 'Education programs.',
            'is_active' => true,
        ])->assertCreated();

        $this->getJson('/api/v1/admin/audit-logs?action=application.approved')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/admin/audit-logs?action=application.rejected')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/admin/audit-logs?action=examination.published')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/admin/audit-logs?action=faculty.created')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Search by target_type & actor
        $this->getJson('/api/v1/admin/audit-logs?search=Examination')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/admin/audit-logs?search=audit-admin%40rupp.edu.kh')
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }
}
