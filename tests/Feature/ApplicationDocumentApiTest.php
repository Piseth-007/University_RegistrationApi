<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Faculty;
use App\Models\Major;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApplicationDocumentApiTest extends TestCase
{
    use RefreshDatabase;

    private Role $adminRole;
    private Role $staffRole;
    private Role $studentRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::create(['name' => 'admin', 'description' => 'System administrator']);
        $this->staffRole = Role::create(['name' => 'staff', 'description' => 'University Staff']);
        $this->studentRole = Role::create(['name' => 'student', 'description' => 'University Student']);
    }

    private function createStudent(string $email = 'student@example.com'): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => $this->studentRole->id,
        ]);
    }

    private function createOfficer(string $email = 'officer@example.com'): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => $this->staffRole->id,
        ]);
    }

    private function createApplicationFor(User $student, string $status = Application::STATUS_DRAFT): Application
    {
        $faculty = Faculty::create([
            'slug' => 'faculty-science-'.uniqid(),
            'name' => 'Faculty of Science',
            'short_name' => 'Science',
            'is_active' => true,
        ]);

        $major = Major::create([
            'faculty_id' => $faculty->id,
            'slug' => 'computer-science-'.uniqid(),
            'name' => 'Computer Science',
            'degree_level' => "Bachelor's",
            'study_modes' => ['Morning'],
            'is_active' => true,
        ]);

        return Application::create([
            'user_id' => $student->id,
            'reference_number' => Application::generateReferenceNumber('2026-2027'),
            'academic_year' => '2026-2027',
            'status' => $status,
            'faculty_id' => $faculty->id,
            'major_id' => $major->id,
            'degree_level' => $major->degree_level,
            'study_mode' => $major->availableStudyModes()[0] ?? 'Morning',
        ]);
    }

    public function test_student_can_list_upload_replace_download_and_delete_documents(): void
    {
        Storage::fake('local');
        $student = $this->createStudent();
        $application = $this->createApplicationFor($student);

        Sanctum::actingAs($student);

        // Initial slots all missing
        $this->getJson("/api/v1/applications/{$application->id}/documents")
            ->assertOk()
            ->assertJsonCount(3, 'data.slots')
            ->assertJsonPath('data.progress.documents_completed', false)
            ->assertJsonPath('data.progress.uploaded_required_documents_count', 0);

        // Portrait photo rejects PDF
        $this->post("/api/v1/applications/{$application->id}/documents", [
            'document_type' => ApplicationDocument::TYPE_PORTRAIT_PHOTO,
            'file' => UploadedFile::fake()->create('portrait.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // Upload valid portrait photo
        $uploadResponse = $this->post("/api/v1/applications/{$application->id}/documents", [
            'document_type' => ApplicationDocument::TYPE_PORTRAIT_PHOTO,
            'file' => UploadedFile::fake()->create('portrait_v1.jpg', 200, 'image/jpeg'),
        ], ['Accept' => 'application/json']);

        $uploadResponse
            ->assertCreated()
            ->assertJsonPath('data.document_type', ApplicationDocument::TYPE_PORTRAIT_PHOTO)
            ->assertJsonPath('data.original_name', 'portrait_v1.jpg')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('progress.uploaded_required_documents_count', 1);

        $docId = $uploadResponse->json('data.id');
        $firstPath = ApplicationDocument::findOrFail($docId)->file_path;
        Storage::disk('local')->assertExists($firstPath);

        // Replace portrait photo removes old file and keeps same slot
        $replaceResponse = $this->post("/api/v1/applications/{$application->id}/documents", [
            'document_type' => ApplicationDocument::TYPE_PORTRAIT_PHOTO,
            'file' => UploadedFile::fake()->create('portrait_v2.png', 250, 'image/png'),
        ], ['Accept' => 'application/json']);

        $replaceResponse
            ->assertOk()
            ->assertJsonPath('data.id', $docId)
            ->assertJsonPath('data.original_name', 'portrait_v2.png')
            ->assertJsonPath('data.status', 'pending');

        $secondPath = ApplicationDocument::findOrFail($docId)->file_path;
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        // Student can download own document
        $this->get("/api/v1/applications/{$application->id}/documents/{$docId}/download", [
            'Accept' => 'application/json',
        ])->assertOk();

        // Student can delete own unverified document while draft
        $this->deleteJson("/api/v1/applications/{$application->id}/documents/{$docId}")
            ->assertOk()
            ->assertJsonPath('progress.uploaded_required_documents_count', 0);

        Storage::disk('local')->assertMissing($secondPath);
    }

    public function test_student_cannot_access_other_students_documents_or_admin_endpoints(): void
    {
        Storage::fake('local');
        $studentA = $this->createStudent('a@example.com');
        $studentB = $this->createStudent('b@example.com');
        $application = $this->createApplicationFor($studentA);

        Sanctum::actingAs($studentA);
        $docId = $this->post("/api/v1/applications/{$application->id}/documents", [
            'document_type' => ApplicationDocument::TYPE_NATIONAL_ID,
            'file' => UploadedFile::fake()->create('nid.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json'])->json('data.id');

        Sanctum::actingAs($studentB);
        $this->getJson("/api/v1/applications/{$application->id}/documents")->assertStatus(403);
        $this->getJson("/api/v1/applications/{$application->id}/documents/{$docId}/download")->assertStatus(403);
        $this->deleteJson("/api/v1/applications/{$application->id}/documents/{$docId}")->assertStatus(403);
        $this->getJson('/api/v1/admin/documents')->assertStatus(403);
    }

    public function test_officer_can_list_filter_verify_reject_and_flag_application_for_correction(): void
    {
        Storage::fake('local');
        $student = $this->createStudent('sokha@example.com');
        $officer = $this->createOfficer();
        $application = $this->createApplicationFor($student, Application::STATUS_DRAFT);

        Sanctum::actingAs($student);

        $nidId = $this->post("/api/v1/applications/{$application->id}/documents", [
            'document_type' => ApplicationDocument::TYPE_NATIONAL_ID,
            'file' => UploadedFile::fake()->create('national_id.pdf', 300, 'application/pdf'),
        ], ['Accept' => 'application/json'])->json('data.id');

        $certId = $this->post("/api/v1/applications/{$application->id}/documents", [
            'document_type' => ApplicationDocument::TYPE_HIGH_SCHOOL_CERTIFICATE,
            'file' => UploadedFile::fake()->create('bacii_cert.pdf', 400, 'application/pdf'),
        ], ['Accept' => 'application/json'])->json('data.id');

        // Move application to under_review to test officer verification & flagging
        $application->update(['status' => Application::STATUS_UNDER_REVIEW]);

        Sanctum::actingAs($officer);

        // Officer lists documents with summary counts
        $this->getJson('/api/v1/admin/documents')
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.pending', 2)
            ->assertJsonCount(2, 'data');

        // Officer verifies National ID
        $this->patchJson("/api/v1/admin/documents/{$nidId}/verify", [
            'status' => ApplicationDocument::STATUS_VERIFIED,
            'review_note' => 'Clear and legible ID card.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'verified')
            ->assertJsonPath('data.status_label', 'Verified')
            ->assertJsonPath('data.verified_by', $officer->id);

        // Rejecting or requesting replacement requires a rejection_reason
        $this->patchJson("/api/v1/admin/documents/{$certId}/verify", [
            'status' => ApplicationDocument::STATUS_NEEDS_REPLACEMENT,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rejection_reason']);

        // Officer requests replacement and flags application for correction
        $this->patchJson("/api/v1/admin/documents/{$certId}/verify", [
            'status' => ApplicationDocument::STATUS_NEEDS_REPLACEMENT,
            'rejection_reason' => 'Ministry stamp at the bottom is blurry.',
            'flag_application_for_correction' => true,
            'correction_deadline' => now()->addDays(7)->toDateString(),
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'needs_replacement')
            ->assertJsonPath('data.rejection_reason', 'Ministry stamp at the bottom is blurry.');

        $application->refresh();
        $this->assertSame(Application::STATUS_NEED_CORRECTION, $application->status);
        $this->assertSame('Ministry stamp at the bottom is blurry.', $application->correction_reason);

        // Filter by status & search
        $this->getJson('/api/v1/admin/documents?status=verified&search=national_id')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $nidId);

        // Officer can inspect single document & download it
        $this->getJson("/api/v1/admin/documents/{$certId}")
            ->assertOk()
            ->assertJsonCount(2, 'data.histories');

        $this->get("/api/v1/admin/documents/{$certId}/download", [
            'Accept' => 'application/json',
        ])->assertOk();

        // Student can replace the flagged document and reset it to pending
        Sanctum::actingAs($student);
        $this->post("/api/v1/applications/{$application->id}/documents", [
            'document_type' => ApplicationDocument::TYPE_HIGH_SCHOOL_CERTIFICATE,
            'file' => UploadedFile::fake()->create('bacii_cert_clear.pdf', 450, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.rejection_reason', null);

        // Student cannot delete an already verified document
        $this->deleteJson("/api/v1/applications/{$application->id}/documents/{$nidId}")
            ->assertStatus(422);
    }
}
