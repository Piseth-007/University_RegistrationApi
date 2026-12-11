<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Faculty;
use App\Models\Major;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminApplicationApiTest extends TestCase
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
        string $status = Application::STATUS_SUBMITTED,
        string $academicYear = '2026-2027',
        ?string $fullNameEnglish = null
    ): Application {
        $application = Application::create([
            'user_id' => $student->id,
            'reference_number' => Application::generateReferenceNumber($academicYear),
            'academic_year' => $academicYear,
            'status' => $status,
            'faculty_id' => $faculty->id,
            'major_id' => $major->id,
            'degree_level' => $major->degree_level,
            'study_mode' => $major->availableStudyModes()[0] ?? 'Morning',
            'declaration_accepted' => $status !== Application::STATUS_DRAFT,
            'submitted_at' => $status !== Application::STATUS_DRAFT ? now() : null,
        ]);

        $application->personalInfo()->create([
            'full_name_english' => $fullNameEnglish ?? $student->name,
            'email' => $student->email,
            'phone' => '+855 12 000 '.$application->id,
        ]);

        return $application;
    }

    public function test_students_and_guests_cannot_access_admin_application_endpoints(): void
    {
        $student = $this->createUser($this->studentRole, 'student@example.com');
        $application = $this->makeApplication($student, $this->scienceFaculty, $this->csMajor);

        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
        $this->getJson('/api/v1/admin/applications')->assertUnauthorized();

        Sanctum::actingAs($student);

        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->getJson('/api/v1/admin/applications')->assertForbidden();
        $this->getJson("/api/v1/admin/applications/{$application->id}")->assertForbidden();
        $this->patchJson("/api/v1/admin/applications/{$application->id}/review")->assertForbidden();
        $this->patchJson("/api/v1/admin/applications/{$application->id}/request-correction", [
            'correction_reason' => 'Missing photo',
        ])->assertForbidden();
        $this->patchJson("/api/v1/admin/applications/{$application->id}/decision", [
            'decision' => Application::STATUS_APPROVED,
        ])->assertForbidden();
    }

    public function test_officer_can_list_filter_and_view_applications(): void
    {
        $officer = $this->createUser($this->staffRole, 'officer@example.com');
        $student1 = $this->createUser($this->studentRole, 'sokha@example.com', name: 'Sokha Chan');
        $student2 = $this->createUser($this->studentRole, 'dara@example.com', name: 'Dara Meas');

        $app1 = $this->makeApplication($student1, $this->scienceFaculty, $this->csMajor, Application::STATUS_SUBMITTED, '2026-2027', 'Sokha Chan');
        $app2 = $this->makeApplication($student2, $this->engineeringFaculty, $this->iteMajor, Application::STATUS_APPROVED, '2025-2026', 'Dara Meas');

        Sanctum::actingAs($officer);

        // Full list with summary
        $this->getJson('/api/v1/admin/applications')
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.submitted', 1)
            ->assertJsonPath('summary.approved', 1)
            ->assertJsonCount(2, 'data');

        // Filter by status
        $this->getJson('/api/v1/admin/applications?status=submitted')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $app1->id);

        // Filter by faculty slug
        $this->getJson('/api/v1/admin/applications?faculty_id=faculty-of-engineering')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $app2->id);

        // Filter by academic year
        $this->getJson('/api/v1/admin/applications?academic_year=2025-2026')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $app2->id);

        // Search by student name
        $this->getJson('/api/v1/admin/applications?search=Sokha')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $app1->id);

        // Show detail includes timeline and progress
        $this->getJson("/api/v1/admin/applications/{$app1->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $app1->id)
            ->assertJsonPath('data.status_label', 'Submitted')
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'reference_number',
                    'status',
                    'status_label',
                    'progress',
                    'timeline',
                    'user',
                    'faculty',
                    'major',
                    'personal_info',
                    'documents',
                    'status_histories',
                ],
            ]);
    }

    public function test_officer_can_review_request_correction_and_approve_application(): void
    {
        $officer = $this->createUser($this->staffRole, 'officer@example.com', name: 'Officer Virak');
        $student = $this->createUser($this->studentRole, 'student@example.com');
        $application = $this->makeApplication($student, $this->scienceFaculty, $this->csMajor, Application::STATUS_SUBMITTED);

        Sanctum::actingAs($officer);

        // 1. Start review
        $this->patchJson("/api/v1/admin/applications/{$application->id}/review", [
            'officer_feedback' => 'Checking submitted documents.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', Application::STATUS_UNDER_REVIEW)
            ->assertJsonPath('data.reviewed_by', $officer->id)
            ->assertJsonPath('data.officer_feedback', 'Checking submitted documents.');

        // Cannot start review again when already under_review
        $this->patchJson("/api/v1/admin/applications/{$application->id}/review")
            ->assertStatus(422);

        // 2. Request correction (validation error without reason)
        $this->patchJson("/api/v1/admin/applications/{$application->id}/request-correction", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['correction_reason']);

        $deadline = now()->addDays(5)->toDateString();

        $this->patchJson("/api/v1/admin/applications/{$application->id}/request-correction", [
            'correction_reason' => 'High school certificate is blurry.',
            'required_document_or_info' => 'High School Certificate',
            'correction_deadline' => $deadline,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', Application::STATUS_NEED_CORRECTION)
            ->assertJsonPath('data.correction_reason', 'High school certificate is blurry.')
            ->assertJsonPath('data.required_document_or_info', 'High School Certificate');

        // Cannot decide while waiting for student correction
        $this->patchJson("/api/v1/admin/applications/{$application->id}/decision", [
            'decision' => Application::STATUS_APPROVED,
        ])->assertStatus(422);

        // Simulate student resubmitting
        $application->update(['status' => Application::STATUS_RESUBMITTED]);

        // 3. Approve resubmitted application
        $this->patchJson("/api/v1/admin/applications/{$application->id}/decision", [
            'decision' => Application::STATUS_APPROVED,
            'officer_feedback' => 'All requirements verified. Welcome!',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', Application::STATUS_APPROVED)
            ->assertJsonPath('data.correction_reason', null)
            ->assertJsonPath('data.officer_feedback', 'All requirements verified. Welcome!');

        $application->refresh();
        $this->assertNotNull($application->decided_at);
        $this->assertDatabaseHas('application_status_histories', [
            'application_id' => $application->id,
            'from_status' => Application::STATUS_RESUBMITTED,
            'to_status' => Application::STATUS_APPROVED,
            'updated_by' => $officer->id,
        ]);

        // Cannot decide again once approved
        $this->patchJson("/api/v1/admin/applications/{$application->id}/decision", [
            'decision' => Application::STATUS_REJECTED,
            'officer_feedback' => 'Too late',
        ])->assertStatus(422);
    }

    public function test_rejection_requires_officer_feedback(): void
    {
        $officer = $this->createUser($this->staffRole, 'officer@example.com');
        $student = $this->createUser($this->studentRole, 'student@example.com');
        $application = $this->makeApplication($student, $this->scienceFaculty, $this->csMajor, Application::STATUS_UNDER_REVIEW);

        Sanctum::actingAs($officer);

        $this->patchJson("/api/v1/admin/applications/{$application->id}/decision", [
            'decision' => Application::STATUS_REJECTED,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['officer_feedback']);

        $this->patchJson("/api/v1/admin/applications/{$application->id}/decision", [
            'decision' => Application::STATUS_REJECTED,
            'officer_feedback' => 'Does not meet minimum high school grade requirement.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', Application::STATUS_REJECTED)
            ->assertJsonPath('data.officer_feedback', 'Does not meet minimum high school grade requirement.');
    }

    public function test_faculty_scoped_staff_only_accesses_assigned_faculty_and_dashboard(): void
    {
        $scienceStaff = $this->createUser($this->staffRole, 'science.staff@example.com', $this->scienceFaculty->id);
        $admin = $this->createUser($this->adminRole, 'admin@example.com');

        $student1 = $this->createUser($this->studentRole, 's1@example.com');
        $student2 = $this->createUser($this->studentRole, 's2@example.com');

        $scienceApp = $this->makeApplication($student1, $this->scienceFaculty, $this->csMajor, Application::STATUS_SUBMITTED);
        $engApp = $this->makeApplication($student2, $this->engineeringFaculty, $this->iteMajor, Application::STATUS_SUBMITTED);

        ApplicationDocument::create([
            'application_id' => $scienceApp->id,
            'document_type' => ApplicationDocument::TYPE_PORTRAIT_PHOTO,
            'original_name' => 'photo.jpg',
            'file_path' => 'applications/1/photo.jpg',
            'disk' => 'local',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => ApplicationDocument::STATUS_PENDING,
            'uploaded_at' => now(),
        ]);

        Sanctum::actingAs($scienceStaff);

        // Index only returns Science faculty applications
        $this->getJson('/api/v1/admin/applications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $scienceApp->id)
            ->assertJsonPath('summary.total', 1);

        // Dashboard only counts Science faculty
        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.scoped_faculty_id', $this->scienceFaculty->id)
            ->assertJsonPath('data.applications.total', 1)
            ->assertJsonPath('data.applications.pending_review', 1)
            ->assertJsonPath('data.documents.pending', 1)
            ->assertJsonCount(1, 'data.recent_applications');

        // Cannot view or act on Engineering faculty application
        $this->getJson("/api/v1/admin/applications/{$engApp->id}")->assertForbidden();
        $this->patchJson("/api/v1/admin/applications/{$engApp->id}/review")->assertForbidden();
        $this->patchJson("/api/v1/admin/applications/{$engApp->id}/decision", [
            'decision' => Application::STATUS_APPROVED,
        ])->assertForbidden();

        // Admin sees all faculties
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/applications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('summary.total', 2);

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.scoped_faculty_id', null)
            ->assertJsonPath('data.applications.total', 2);
    }

    public function test_payment_submission_and_approval_auto_generates_exam_code_and_schedule(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $student = $this->createUser($this->studentRole, 'applicant@example.com', name: 'Sokha Applicant');
        $officer = $this->createUser($this->staffRole, 'staff@example.com', $this->scienceFaculty->id);

        $app = $this->makeApplication(
            $student,
            $this->scienceFaculty,
            $this->csMajor,
            Application::STATUS_DRAFT,
            '2026-2027',
            'Sokha Applicant'
        );

        Sanctum::actingAs($student);

        // Upload KHQR payment slip
        $this->post("/api/v1/applications/{$app->id}/documents", [
            'document_type' => ApplicationDocument::TYPE_PAYMENT_RECEIPT,
            'file' => \Illuminate\Http\UploadedFile::fake()->create('khqr_slip.jpg', 250, 'image/jpeg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        // Save payment transaction reference
        $this->putJson("/api/v1/applications/{$app->id}/payment", [
            'payment_method' => 'aba_khqr',
            'payment_reference' => 'ABA-948271635',
            'payment_amount' => 15.00,
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'submitted')
            ->assertJsonPath('data.payment_reference', 'ABA-948271635')
            ->assertJsonPath('data.progress.payment_completed', true);

        // Mark submitted so officer can approve
        $app->update([
            'status' => Application::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'declaration_accepted' => true,
        ]);

        // Officer approves -> auto-generates exam_code, verifies payment, and assigns exam schedule
        Sanctum::actingAs($officer);
        $decisionRes = $this->patchJson("/api/v1/admin/applications/{$app->id}/decision", [
            'decision' => Application::STATUS_APPROVED,
            'officer_feedback' => 'Payment and documents verified.',
        ]);

        $decisionRes
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.payment_status', 'verified');

        $examCode = $decisionRes->json('data.exam_code');
        $this->assertNotEmpty($examCode);
        $this->assertStringStartsWith('EX-2026-', $examCode);

        // Student fetches their Exam Pass & Exam Code
        Sanctum::actingAs($student);
        $this->getJson("/api/v1/applications/{$app->id}/examination")
            ->assertOk()
            ->assertJsonPath('data.scheduled', true)
            ->assertJsonPath('data.exam_code', $examCode)
            ->assertJsonPath('data.admission_card.exam_code', $examCode)
            ->assertJsonPath('data.schedule.seat_number', 'S-001');
    }

    public function test_draft_applications_and_their_documents_are_hidden_from_admin_endpoints(): void
    {
        $admin = $this->createUser($this->adminRole, 'admin@example.com');
        $draftStudent = $this->createUser($this->studentRole, 'draft@example.com', name: 'Draft Student');
        $submittedStudent = $this->createUser($this->studentRole, 'submitted@example.com', name: 'Submitted Student');

        $draftApp = $this->makeApplication(
            $draftStudent,
            $this->scienceFaculty,
            $this->csMajor,
            Application::STATUS_DRAFT,
            '2026-2027',
            'Draft Student'
        );

        $submittedApp = $this->makeApplication(
            $submittedStudent,
            $this->scienceFaculty,
            $this->csMajor,
            Application::STATUS_SUBMITTED,
            '2026-2027',
            'Submitted Student'
        );

        ApplicationDocument::create([
            'application_id' => $draftApp->id,
            'document_type' => ApplicationDocument::TYPE_PORTRAIT_PHOTO,
            'original_name' => 'draft_photo.jpg',
            'file_path' => 'applications/draft/photo.jpg',
            'disk' => 'local',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => ApplicationDocument::STATUS_PENDING,
            'uploaded_at' => now(),
        ]);

        ApplicationDocument::create([
            'application_id' => $submittedApp->id,
            'document_type' => ApplicationDocument::TYPE_PORTRAIT_PHOTO,
            'original_name' => 'submitted_photo.jpg',
            'file_path' => 'applications/submitted/photo.jpg',
            'disk' => 'local',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => ApplicationDocument::STATUS_PENDING,
            'uploaded_at' => now(),
        ]);

        Sanctum::actingAs($admin);

        // Applications index excludes drafts
        $this->getJson('/api/v1/admin/applications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $submittedApp->id)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.draft', 0);

        // Direct show on a draft returns 404
        $this->getJson("/api/v1/admin/applications/{$draftApp->id}")
            ->assertNotFound();

        // Dashboard excludes drafts and draft documents
        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.applications.total', 1)
            ->assertJsonPath('data.applications.draft', 0)
            ->assertJsonPath('data.documents.total', 1)
            ->assertJsonCount(1, 'data.recent_applications');

        // Document verification excludes documents on draft applications
        $this->getJson('/api/v1/admin/documents')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.total', 1);

        // Reports exclude draft applications
        $this->getJson('/api/v1/admin/reports?academic_year=2026-2027')
            ->assertOk()
            ->assertJsonPath('data.overview.total_applications', 1)
            ->assertJsonPath('data.overview.draft', 0);
    }
}
