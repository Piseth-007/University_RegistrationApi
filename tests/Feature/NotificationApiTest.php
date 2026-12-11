<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Faculty;
use App\Models\Major;
use App\Models\PortalNotification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private Role $adminRole;
    private Role $staffRole;
    private Role $studentRole;
    private Faculty $scienceFaculty;
    private Major $csMajor;
    private Faculty $engineeringFaculty;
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

        $this->engineeringFaculty = Faculty::create([
            'slug' => 'faculty-of-engineering',
            'name' => 'Faculty of Engineering',
            'short_name' => 'Engineering',
            'is_active' => true,
        ]);

        $this->iteMajor = Major::create([
            'faculty_id' => $this->engineeringFaculty->id,
            'slug' => 'information-technology-engineering',
            'name' => 'Information Technology Engineering',
            'degree_level' => "Bachelor's",
            'study_modes' => ['Morning'],
            'is_active' => true,
        ]);
    }

    private function createUser(Role $role, string $email, ?int $facultyId = null, string $name = 'Test User'): User
    {
        return User::factory()->create([
            'name' => $name,
            'email' => $email,
            'role_id' => $role->id,
            'faculty_id' => $facultyId,
        ]);
    }

    private function makeApplication(
        User $student,
        Faculty $faculty,
        Major $major,
        string $status = Application::STATUS_SUBMITTED
    ): Application {
        return Application::create([
            'user_id' => $student->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => $status,
            'faculty_id' => $faculty->id,
            'major_id' => $major->id,
            'degree_level' => $major->degree_level,
            'study_mode' => $major->availableStudyModes()[0] ?? 'Morning',
            'declaration_accepted' => $status !== Application::STATUS_DRAFT,
            'submitted_at' => $status !== Application::STATUS_DRAFT ? now() : null,
        ]);
    }

    public function test_user_can_list_filter_read_and_delete_own_notifications(): void
    {
        $student = $this->createUser($this->studentRole, 'student@example.com');
        $otherStudent = $this->createUser($this->studentRole, 'other@example.com');

        $this->getJson('/api/v1/notifications')->assertUnauthorized();

        $n1 = PortalNotification::create([
            'user_id' => $student->id,
            'category' => PortalNotification::CATEGORY_ADMISSION,
            'title' => 'Application submitted',
            'short_description' => 'Your application was received.',
            'full_message' => 'Full admission message.',
        ]);

        $n2 = PortalNotification::create([
            'user_id' => $student->id,
            'category' => PortalNotification::CATEGORY_DOCUMENTS,
            'title' => 'Document verified',
            'short_description' => 'High school certificate verified.',
            'full_message' => 'Full document verification message.',
        ]);

        $otherNotification = PortalNotification::create([
            'user_id' => $otherStudent->id,
            'category' => PortalNotification::CATEGORY_ADMISSION,
            'title' => 'Private notification',
            'short_description' => 'Not yours.',
            'full_message' => 'Not yours.',
        ]);

        Sanctum::actingAs($student);

        // List all
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.unread_count', 2)
            ->assertJsonPath('summary.by_category.admission', 1)
            ->assertJsonPath('summary.by_category.documents', 1)
            ->assertJsonCount(2, 'data');

        // Filter by category
        $this->getJson('/api/v1/notifications?category=Documents')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $n2->id);

        // Search
        $this->getJson('/api/v1/notifications?search=certificate')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $n2->id);

        // Mark single as read
        $this->patchJson("/api/v1/notifications/{$n1->id}/read")
            ->assertOk()
            ->assertJsonPath('data.unread', false);

        // Filter unread only
        $this->getJson('/api/v1/notifications?unread=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $n2->id);

        // Mark all as read
        $this->patchJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated_count', 1);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('summary.unread_count', 0);

        // Delete own notification
        $this->deleteJson("/api/v1/notifications/{$n1->id}")->assertOk();
        $this->assertDatabaseMissing('portal_notifications', ['id' => $n1->id]);

        // Cannot access another user's notification
        $this->getJson("/api/v1/notifications/{$otherNotification->id}")->assertForbidden();
        $this->patchJson("/api/v1/notifications/{$otherNotification->id}/read")->assertForbidden();
        $this->deleteJson("/api/v1/notifications/{$otherNotification->id}")->assertForbidden();
    }

    public function test_workflow_actions_automatically_create_notifications(): void
    {
        $officer = $this->createUser($this->staffRole, 'officer@example.com');
        $student = $this->createUser($this->studentRole, 'student@example.com');
        $application = $this->makeApplication($student, $this->scienceFaculty, $this->csMajor, Application::STATUS_SUBMITTED);

        $document = ApplicationDocument::create([
            'application_id' => $application->id,
            'document_type' => ApplicationDocument::TYPE_PORTRAIT_PHOTO,
            'original_name' => 'portrait.jpg',
            'file_path' => 'applications/1/portrait.jpg',
            'disk' => 'local',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => ApplicationDocument::STATUS_PENDING,
            'uploaded_at' => now(),
        ]);

        Sanctum::actingAs($officer);

        // 1. Start review
        $this->patchJson("/api/v1/admin/applications/{$application->id}/review")->assertOk();

        // 2. Verify document
        $this->patchJson("/api/v1/admin/documents/{$document->id}/verify", [
            'status' => ApplicationDocument::STATUS_VERIFIED,
            'review_note' => 'Clear photo.',
        ])->assertOk();

        // 3. Approve application
        $this->patchJson("/api/v1/admin/applications/{$application->id}/decision", [
            'decision' => Application::STATUS_APPROVED,
            'officer_feedback' => 'Congratulations on your admission!',
        ])->assertOk();

        Sanctum::actingAs($student);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('summary.total', 4)
            ->assertJsonPath('summary.unread_count', 4)
            ->assertJsonPath('summary.by_category.admission', 1)
            ->assertJsonPath('summary.by_category.documents', 1)
            ->assertJsonPath('summary.by_category.examination', 1)
            ->assertJsonPath('summary.by_category.results', 1);
    }

    public function test_admin_and_scoped_staff_can_broadcast_announcements(): void
    {
        $admin = $this->createUser($this->adminRole, 'admin@example.com');
        $scienceStaff = $this->createUser($this->staffRole, 'staff@example.com', $this->scienceFaculty->id);
        $s1 = $this->createUser($this->studentRole, 's1@example.com');
        $s2 = $this->createUser($this->studentRole, 's2@example.com');

        $this->makeApplication($s1, $this->scienceFaculty, $this->csMajor);
        $this->makeApplication($s2, $this->engineeringFaculty, $this->iteMajor);

        // Student cannot broadcast
        Sanctum::actingAs($s1);
        $this->postJson('/api/v1/admin/notifications/announcements', [
            'title' => 'Unauthorized',
            'short_description' => 'Nope',
            'full_message' => 'Nope',
        ])->assertForbidden();

        // Faculty-scoped staff broadcasts only to students in their faculty
        Sanctum::actingAs($scienceStaff);
        $this->postJson('/api/v1/admin/notifications/announcements', [
            'title' => 'Science Orientation Notice',
            'short_description' => 'Science faculty orientation details.',
            'full_message' => 'Orientation starts Monday at 8:00 AM.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.recipients_count', 1);

        $this->assertEquals(1, PortalNotification::where('user_id', $s1->id)->count());
        $this->assertEquals(0, PortalNotification::where('user_id', $s2->id)->count());

        // Admin broadcasts to all students
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/notifications/announcements', [
            'title' => 'Admission Deadline Reminder',
            'short_description' => 'Submit all documents before Friday.',
            'full_message' => 'All applicants must finalize document uploads by Friday 5:00 PM.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.recipients_count', 2);

        $this->assertEquals(2, PortalNotification::where('user_id', $s1->id)->count());
        $this->assertEquals(1, PortalNotification::where('user_id', $s2->id)->count());
    }
}
