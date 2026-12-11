<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Faculty;
use App\Models\Major;
use App\Models\PortalNotification;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StaffPortalAndAvatarApiTest extends TestCase
{
    use RefreshDatabase;

    private Role $adminRole;

    private Role $staffRole;

    private Role $studentRole;

    private Faculty $scienceFaculty;

    private Faculty $engineeringFaculty;

    private Major $csMajor;

    private Major $iteMajor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::create(['name' => 'admin', 'description' => 'Administrator']);
        $this->staffRole = Role::create(['name' => 'staff', 'description' => 'Admission Officer']);
        $this->studentRole = Role::create(['name' => 'student', 'description' => 'Student']);

        $this->scienceFaculty = Faculty::create([
            'slug' => 'faculty-of-science',
            'name' => 'Faculty of Science',
            'short_name' => 'Science',
            'is_active' => true,
        ]);

        $this->engineeringFaculty = Faculty::create([
            'slug' => 'faculty-of-engineering',
            'name' => 'Faculty of Engineering',
            'short_name' => 'Engineering',
            'is_active' => true,
        ]);

        $this->csMajor = Major::create([
            'faculty_id' => $this->scienceFaculty->id,
            'slug' => 'computer-science',
            'name' => 'Computer Science',
            'degree_level' => 'Bachelor',
            'study_modes' => ['Full-time'],
            'is_active' => true,
        ]);

        $this->iteMajor = Major::create([
            'faculty_id' => $this->engineeringFaculty->id,
            'slug' => 'ite',
            'name' => 'Information Technology Engineering',
            'degree_level' => 'Bachelor',
            'study_modes' => ['Full-time'],
            'is_active' => true,
        ]);
    }

    private function createUser(Role $role, string $email, ?int $facultyId = null): User
    {
        return User::create([
            'name' => explode('@', $email)[0],
            'email' => $email,
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
            'faculty_id' => $facultyId,
        ]);
    }

    public function test_faculty_scoped_staff_cannot_access_or_verify_documents_from_other_faculties(): void
    {
        Storage::fake('local');

        $scienceStaff = $this->createUser($this->staffRole, 'sci.staff@example.com', $this->scienceFaculty->id);
        $sciStudent = $this->createUser($this->studentRole, 'sci.student@example.com');
        $engStudent = $this->createUser($this->studentRole, 'eng.student@example.com');

        $sciApp = Application::create([
            'user_id' => $sciStudent->id,
            'reference_number' => 'APP-2026-80001',
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_SUBMITTED,
            'faculty_id' => $this->scienceFaculty->id,
            'major_id' => $this->csMajor->id,
            'payment_status' => Application::PAYMENT_SUBMITTED,
            'payment_amount' => 15.00,
            'payment_method' => 'KHQR',
            'payment_reference' => 'KHQR-9901',
            'submitted_at' => now(),
        ]);

        $engApp = Application::create([
            'user_id' => $engStudent->id,
            'reference_number' => 'APP-2026-80002',
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_SUBMITTED,
            'faculty_id' => $this->engineeringFaculty->id,
            'major_id' => $this->iteMajor->id,
            'submitted_at' => now(),
        ]);

        Storage::disk('local')->put('applications/sci/receipt.jpg', 'fake-image');
        Storage::disk('local')->put('applications/eng/receipt.jpg', 'fake-image');

        $sciDoc = ApplicationDocument::create([
            'application_id' => $sciApp->id,
            'document_type' => ApplicationDocument::TYPE_PAYMENT_RECEIPT,
            'original_name' => 'sci_receipt.jpg',
            'file_path' => 'applications/sci/receipt.jpg',
            'disk' => 'local',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => ApplicationDocument::STATUS_PENDING,
            'uploaded_at' => now(),
        ]);

        $engDoc = ApplicationDocument::create([
            'application_id' => $engApp->id,
            'document_type' => ApplicationDocument::TYPE_PAYMENT_RECEIPT,
            'original_name' => 'eng_receipt.jpg',
            'file_path' => 'applications/eng/receipt.jpg',
            'disk' => 'local',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => ApplicationDocument::STATUS_PENDING,
            'uploaded_at' => now(),
        ]);

        Sanctum::actingAs($scienceStaff);

        // Index only returns Science document & scoped summary counts + payment fields
        $this->getJson('/api/v1/admin/documents')
            ->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.pending', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sciDoc->id)
            ->assertJsonPath('data.0.application.payment_reference', 'KHQR-9901');

        // Engineering document is strictly blocked (403) across show, download, and verify
        $this->getJson("/api/v1/admin/documents/{$engDoc->id}")->assertForbidden();
        $this->get("/api/v1/admin/documents/{$engDoc->id}/download", ['Accept' => 'application/json'])->assertForbidden();
        $this->patchJson("/api/v1/admin/documents/{$engDoc->id}/verify", [
            'status' => ApplicationDocument::STATUS_VERIFIED,
        ])->assertForbidden();

        // Science document succeeds and marks payment_status verified
        $this->getJson("/api/v1/admin/documents/{$sciDoc->id}")->assertOk();
        $this->get("/api/v1/admin/documents/{$sciDoc->id}/download", ['Accept' => 'application/json'])->assertOk();
        $this->patchJson("/api/v1/admin/documents/{$sciDoc->id}/verify", [
            'status' => ApplicationDocument::STATUS_VERIFIED,
            'review_note' => 'KHQR verified.',
        ])->assertOk();

        $this->assertSame(Application::PAYMENT_VERIFIED, $sciApp->fresh()->payment_status);
    }

    public function test_officer_dashboard_returns_live_analytics_and_application_payment_sort_filters(): void
    {
        $staff = $this->createUser($this->staffRole, 'staff.dash@example.com', $this->scienceFaculty->id);
        $s1 = $this->createUser($this->studentRole, 's1.dash@example.com');
        $s2 = $this->createUser($this->studentRole, 's2.dash@example.com');

        $app1 = Application::create([
            'user_id' => $s1->id,
            'reference_number' => 'APP-2026-90001',
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_SUBMITTED,
            'faculty_id' => $this->scienceFaculty->id,
            'major_id' => $this->csMajor->id,
            'payment_status' => Application::PAYMENT_VERIFIED,
            'submitted_at' => now()->subDay(),
        ]);

        $app2 = Application::create([
            'user_id' => $s2->id,
            'reference_number' => 'APP-2026-90002',
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_UNDER_REVIEW,
            'faculty_id' => $this->scienceFaculty->id,
            'major_id' => $this->csMajor->id,
            'payment_status' => Application::PAYMENT_UNPAID,
            'submitted_at' => now(),
        ]);

        $app2->statusHistories()->create([
            'from_status' => Application::STATUS_SUBMITTED,
            'to_status' => Application::STATUS_UNDER_REVIEW,
            'activity' => 'Review started',
            'description' => 'Officer opened dossier.',
            'updated_by' => $staff->id,
        ]);

        SupportTicket::create([
            'ticket_number' => 'TKT-2026-0001',
            'user_id' => $s1->id,
            'application_id' => $app1->id,
            'category' => 'Payment',
            'subject' => 'Receipt check',
            'message' => 'Please verify my receipt.',
            'status' => SupportTicket::STATUS_OPEN,
        ]);

        PortalNotification::create([
            'user_id' => $staff->id,
            'category' => PortalNotification::CATEGORY_ADMISSION,
            'title' => 'New application submitted',
            'short_description' => 'Review pending.',
            'full_message' => 'A new application was submitted.',
            'sender_office' => 'Admissions',
        ]);

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonCount(6, 'data.monthly_submissions')
            ->assertJsonPath('data.major_breakdown.0.major_name', 'Computer Science')
            ->assertJsonPath('data.major_breakdown.0.count', 2)
            ->assertJsonPath('data.recent_activities.0.activity', 'Review started')
            ->assertJsonPath('data.open_support_tickets', 1)
            ->assertJsonPath('data.unread_notifications', 1);

        // Payment status filter
        $this->getJson('/api/v1/admin/applications?payment_status=verified')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $app1->id);

        // Sort oldest vs newest
        $this->getJson('/api/v1/admin/applications?sort=oldest')
            ->assertOk()
            ->assertJsonPath('data.0.id', $app1->id);

        $this->getJson('/api/v1/admin/applications?sort=newest')
            ->assertOk()
            ->assertJsonPath('data.0.id', $app2->id);
    }

    public function test_authenticated_users_can_upload_and_retrieve_profile_avatar(): void
    {
        Storage::fake('local');

        $staff = $this->createUser($this->staffRole, 'avatar.staff@example.com', $this->scienceFaculty->id);
        Sanctum::actingAs($staff);

        // Rejects non-image uploads
        $this->post('/api/v1/profile/avatar', [
            'avatar' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Uploads valid image
        $uploadRes = $this->post('/api/v1/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('officer.png', 200, 200),
        ], ['Accept' => 'application/json']);

        $uploadRes->assertOk();
        $avatarUrl = $uploadRes->json('data.avatar');
        $this->assertStringContainsString("/api/v1/avatars/{$staff->id}", $avatarUrl);

        $firstStoredPath = $staff->fresh()->avatar;
        Storage::disk('local')->assertExists($firstStoredPath);

        // Public avatar stream returns 200
        $this->get("/api/v1/avatars/{$staff->id}")->assertOk();

        // /auth/user returns resolved URL
        $authAvatar = $this->getJson('/api/v1/auth/user')->assertOk()->json('user.avatar');
        $this->assertStringContainsString("/api/v1/avatars/{$staff->id}", $authAvatar);

        // Uploading a replacement deletes old stored avatar
        $this->post('/api/v1/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('officer2.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('local')->assertMissing($firstStoredPath);
        Storage::disk('local')->assertExists($staff->fresh()->avatar);
    }
}
