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

class ApplicationApiTest extends TestCase
{
    use RefreshDatabase;

    private Role $studentRole;
    private Role $adminRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::create([
            'name' => 'admin',
            'description' => 'System administrator',
        ]);

        Role::create([
            'name' => 'staff',
            'description' => 'University Staff',
        ]);

        $this->studentRole = Role::create([
            'name' => 'student',
            'description' => 'University Student',
        ]);
    }

    private function createStudent(string $email = 'student@example.com'): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => $this->studentRole->id,
        ]);
    }

    private function createFacultyAndMajor(bool $facultyActive = true, bool $majorActive = true): array
    {
        $faculty = Faculty::create([
            'slug' => 'faculty-of-science-'.uniqid(),
            'name' => 'Faculty of Science',
            'short_name' => 'Science',
            'description' => 'Science programs',
            'is_active' => $facultyActive,
        ]);

        $major = Major::create([
            'faculty_id' => $faculty->id,
            'slug' => 'computer-science-'.uniqid(),
            'name' => 'Computer Science',
            'degree_level' => "Bachelor's",
            'study_modes' => ['Morning'],
            'is_active' => $majorActive,
        ]);

        return [$faculty, $major];
    }

    private function validPersonalInfoPayload(): array
    {
        return [
            'full_name_khmer' => 'ចាន់ សុខា',
            'full_name_english' => 'CHAN SOKHA',
            'gender' => 'Female',
            'date_of_birth' => '2008-08-15',
            'nationality' => 'Cambodian',
            'place_of_birth' => 'Phnom Penh',
            'email' => 'sokha@example.com',
            'phone' => '+855 12 345 678',
            'current_address' => 'House 42B, Street 271',
            'province_city' => 'Phnom Penh Capital',
            'district_khan' => 'Khan Tuol Kouk',
            'commune_sangkat' => "Sangkat Tuek L'ak Ti Muoy",
            'village' => 'Village 1',
            'siblings_total' => 3,
            'birth_order' => 3,
            'siblings_male' => 0,
            'siblings_female' => 0,
            'father_name_khmer' => 'លៀង សុន',
            'father_full_name' => 'LEANG SON',
            'father_status' => 'Alive',
            'father_date_of_birth' => '1975-05-10',
            'father_nationality' => 'Cambodian',
            'father_ethnicity' => 'Khmer',
            'father_occupation' => 'Farmer',
            'mother_name_khmer' => 'អម អាង',
            'mother_full_name' => 'ORM ANG',
            'mother_status' => 'Alive',
            'mother_date_of_birth' => '1978-03-20',
            'mother_nationality' => 'Cambodian',
            'mother_ethnicity' => 'Khmer',
            'mother_occupation' => 'Farmer',
            'emergency_contact_phone' => '+855 12 999 888',
        ];
    }

    private function validAcademicBackgroundPayload(): array
    {
        return [
            'high_school_name_khmer' => 'វិទ្យាល័យព្រះស៊ីសុវត្ថិ',
            'high_school_graduation_year' => '2026',
            'high_school_province_city' => 'Phnom Penh Capital',
            'secondary_school_name' => 'អនុវិទ្យាល័យព្រះស៊ីសុវត្ថិ',
            'secondary_school_graduation_year' => '2023',
            'secondary_school_province_city' => 'Phnom Penh Capital',
            'primary_school_name' => 'សាលាបឋមសិក្សាព្រះនរោត្តម',
            'primary_school_graduation_year' => '2020',
            'primary_school_province_city' => 'Phnom Penh Capital',
            'bacll_grade' => 'Grade A',
            'bacll_year' => '2026',
            'examination_place' => 'Preah Sisowath Center',
            'examination_date' => '2026-08-20',
            'certificate_number' => 'CERT-2026-120489',
        ];
    }

    private function uploadRequiredDocuments(int $applicationId): void
    {
        Storage::fake('local');

        $files = [
            ApplicationDocument::TYPE_PORTRAIT_PHOTO => UploadedFile::fake()->create('portrait.jpg', 200, 'image/jpeg'),
            ApplicationDocument::TYPE_NATIONAL_ID => UploadedFile::fake()->create('national_id.pdf', 300, 'application/pdf'),
            ApplicationDocument::TYPE_HIGH_SCHOOL_CERTIFICATE => UploadedFile::fake()->create('certificate.pdf', 300, 'application/pdf'),
        ];

        foreach ($files as $type => $file) {
            $this->post("/api/v1/applications/{$applicationId}/documents", [
                'document_type' => $type,
                'file' => $file,
            ], ['Accept' => 'application/json'])->assertCreated();
        }
    }

    public function test_unauthenticated_and_non_student_users_cannot_access_application_endpoints(): void
    {
        $this->getJson('/api/v1/applications')
            ->assertStatus(401);

        $admin = User::factory()->create([
            'role_id' => $this->adminRole->id,
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/applications')
            ->assertStatus(403);
    }

    public function test_student_can_create_and_fetch_current_application_and_duplicate_active_is_blocked(): void
    {
        $student = $this->createStudent('sokha@example.com');
        Sanctum::actingAs($student);

        $this->getJson('/api/v1/applications/current')
            ->assertStatus(404);

        $createResponse = $this->postJson('/api/v1/applications', [
            'academic_year' => '2026-2027',
        ]);

        $createResponse
            ->assertStatus(201)
            ->assertJsonPath('data.academic_year', '2026-2027')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.status_label', 'Draft')
            ->assertJsonPath('data.personal_info.email', 'sokha@example.com')
            ->assertJsonPath('data.progress.completion_percentage', 0);

        $reference = $createResponse->json('data.reference_number');
        $this->assertMatchesRegularExpression('/^APP-2026-\d{5}$/', $reference);

        // Duplicate active application for same academic year returns 409
        $this->postJson('/api/v1/applications', [
            'academic_year' => '2026-2027',
        ])->assertStatus(409);

        $this->getJson('/api/v1/applications/current')
            ->assertOk()
            ->assertJsonPath('data.reference_number', $reference);

        $this->getJson('/api/v1/applications')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_student_cannot_access_another_students_application(): void
    {
        $studentA = $this->createStudent('a@example.com');
        $studentB = $this->createStudent('b@example.com');

        Sanctum::actingAs($studentA);
        $applicationId = $this->postJson('/api/v1/applications')->json('data.id');

        Sanctum::actingAs($studentB);

        $this->getJson("/api/v1/applications/{$applicationId}")->assertStatus(403);
        $this->putJson("/api/v1/applications/{$applicationId}/personal-info", $this->validPersonalInfoPayload())->assertStatus(403);
        $this->putJson("/api/v1/applications/{$applicationId}/academic-background", $this->validAcademicBackgroundPayload())->assertStatus(403);
        $this->postJson("/api/v1/applications/{$applicationId}/submit", ['declaration_accepted' => true])->assertStatus(403);
        $this->getJson("/api/v1/applications/{$applicationId}/status")->assertStatus(403);
    }

    public function test_student_can_complete_all_steps_and_submit_application(): void
    {
        $student = $this->createStudent();
        [$faculty, $major] = $this->createFacultyAndMajor();

        Sanctum::actingAs($student);
        $applicationId = $this->postJson('/api/v1/applications', [
            'academic_year' => '2026-2027',
        ])->json('data.id');

        // Draft save with partial personal info succeeds
        $this->putJson("/api/v1/applications/{$applicationId}/personal-info", [
            'save_as_draft' => true,
            'full_name_english' => 'CHAN SOKHA',
        ])
            ->assertOk()
            ->assertJsonPath('data.progress.personal_info_completed', false);

        // Full save with valid personal info marks step 1 complete
        $this->putJson("/api/v1/applications/{$applicationId}/personal-info", $this->validPersonalInfoPayload())
            ->assertOk()
            ->assertJsonPath('data.progress.personal_info_completed', true)
            ->assertJsonPath('data.personal_info.full_name_english', 'CHAN SOKHA');

        // Step 2: Academic background
        $this->putJson("/api/v1/applications/{$applicationId}/academic-background", $this->validAcademicBackgroundPayload())
            ->assertOk()
            ->assertJsonPath('data.progress.academic_background_completed', true)
            ->assertJsonPath('data.academic_background.bacll_grade', 'Grade A');

        // Step 3: Faculty & Major selection
        $this->putJson("/api/v1/applications/{$applicationId}/program", [
            'faculty_id' => $faculty->id,
            'major_id' => $major->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.progress.program_selection_completed', true)
            ->assertJsonPath('data.progress.ready_to_submit', false)
            ->assertJsonPath('data.degree_level', "Bachelor's")
            ->assertJsonPath('data.study_mode', 'Morning');

        // Step 4: Upload all required documents
        $this->uploadRequiredDocuments($applicationId);

        // Step 5: Submit without declaration fails
        $this->postJson("/api/v1/applications/{$applicationId}/submit", [
            'declaration_accepted' => false,
        ])->assertStatus(422);

        // Step 5: Submit with declaration succeeds
        $this->postJson("/api/v1/applications/{$applicationId}/submit", [
            'declaration_accepted' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.status_label', 'Submitted')
            ->assertJsonPath('data.declaration_accepted', true)
            ->assertJsonPath('data.progress.completion_percentage', 100);

        // Editing after submission is locked
        $this->putJson("/api/v1/applications/{$applicationId}/personal-info", $this->validPersonalInfoPayload())
            ->assertStatus(422);

        // Status endpoint returns summary, 5-step timeline, feedback, and history logs
        $this->getJson("/api/v1/applications/{$applicationId}/status")
            ->assertOk()
            ->assertJsonPath('data.summary.current_status', 'submitted')
            ->assertJsonPath('data.summary.selected_faculty', 'Faculty of Science')
            ->assertJsonPath('data.summary.selected_major', 'Computer Science')
            ->assertJsonCount(5, 'data.timeline')
            ->assertJsonCount(2, 'data.history_logs');
    }

    public function test_cannot_submit_incomplete_application(): void
    {
        $student = $this->createStudent();
        Sanctum::actingAs($student);

        $applicationId = $this->postJson('/api/v1/applications')->json('data.id');

        $this->postJson("/api/v1/applications/{$applicationId}/submit", [
            'declaration_accepted' => true,
        ])
            ->assertStatus(422)
            ->assertJsonStructure([
                'message',
                'errors' => ['personal_info', 'academic_background', 'program', 'documents'],
            ]);
    }

    public function test_program_selection_validates_faculty_major_relationship_and_active_status(): void
    {
        $student = $this->createStudent();
        [$faculty1] = $this->createFacultyAndMajor();
        [$faculty2, $major2] = $this->createFacultyAndMajor();
        [$inactiveFaculty, $inactiveMajor] = $this->createFacultyAndMajor(false, false);

        Sanctum::actingAs($student);
        $applicationId = $this->postJson('/api/v1/applications')->json('data.id');

        // Mismatched faculty and major
        $this->putJson("/api/v1/applications/{$applicationId}/program", [
            'faculty_id' => $faculty1->id,
            'major_id' => $major2->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['major_id']);

        // Inactive faculty and major
        $this->putJson("/api/v1/applications/{$applicationId}/program", [
            'faculty_id' => $inactiveFaculty->id,
            'major_id' => $inactiveMajor->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['faculty_id', 'major_id']);
    }

    public function test_student_can_edit_and_resubmit_application_when_status_is_need_correction(): void
    {
        $student = $this->createStudent();
        [$faculty, $major] = $this->createFacultyAndMajor();

        Sanctum::actingAs($student);
        $applicationId = $this->postJson('/api/v1/applications')->json('data.id');

        $this->putJson("/api/v1/applications/{$applicationId}/personal-info", $this->validPersonalInfoPayload())->assertOk();
        $this->putJson("/api/v1/applications/{$applicationId}/academic-background", $this->validAcademicBackgroundPayload())->assertOk();
        $this->putJson("/api/v1/applications/{$applicationId}/program", [
            'faculty_id' => $faculty->id,
            'major_id' => $major->id,
        ])->assertOk();
        $this->uploadRequiredDocuments($applicationId);
        $this->postJson("/api/v1/applications/{$applicationId}/submit", ['declaration_accepted' => true])->assertOk();

        // Simulate officer requesting correction
        Application::whereKey($applicationId)->update([
            'status' => Application::STATUS_NEED_CORRECTION,
            'officer_feedback' => 'Please verify your phone number.',
            'correction_reason' => 'Phone number unreachable.',
            'correction_deadline' => now()->addDays(5)->toDateString(),
        ]);

        // Status endpoint exposes correction feedback
        $this->getJson("/api/v1/applications/{$applicationId}/status")
            ->assertOk()
            ->assertJsonPath('data.officer_feedback.has_correction_request', true)
            ->assertJsonPath('data.officer_feedback.feedback_message', 'Please verify your phone number.');

        // Student updates info and resubmits
        $updatedPersonal = $this->validPersonalInfoPayload();
        $updatedPersonal['phone'] = '+855 99 888 777';

        $this->putJson("/api/v1/applications/{$applicationId}/personal-info", $updatedPersonal)
            ->assertOk()
            ->assertJsonPath('data.personal_info.phone', '+855 99 888 777');

        $this->postJson("/api/v1/applications/{$applicationId}/submit", ['declaration_accepted' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'resubmitted')
            ->assertJsonPath('data.status_label', 'Resubmitted');
    }

    public function test_admin_can_assign_multiple_study_modes_and_student_must_choose_from_assigned_modes(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin-modes@example.com',
            'role_id' => $this->adminRole->id,
        ]);
        $student = $this->createStudent('student-modes@example.com');

        [$faculty] = $this->createFacultyAndMajor();

        // Admin creates a major with 3 assigned study modes
        Sanctum::actingAs($admin);
        $createRes = $this->postJson('/api/v1/admin/majors', [
            'faculty_id' => $faculty->id,
            'name' => 'Data Science & AI',
            'degree_level' => "Bachelor's Degree",
            'study_modes' => ['Morning', 'Evening', 'Night'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.study_modes', ['Morning', 'Evening', 'Night']);

        $majorId = $createRes->json('data.id');

        // Filtering majors by any of the assigned study modes returns the major
        $this->getJson('/api/v1/majors?study_mode=Evening')
            ->assertOk()
            ->assertJsonFragment(['id' => $majorId]);

        // Admin updates the major to only allow 2 study modes
        $this->putJson("/api/v1/admin/majors/{$majorId}", [
            'study_modes' => ['Morning', 'Evening'],
        ])
            ->assertOk()
            ->assertJsonPath('data.study_modes', ['Morning', 'Evening']);

        // Student creates an application
        Sanctum::actingAs($student);
        $applicationId = $this->postJson('/api/v1/applications')->json('data.id');

        // Student cannot choose a study mode not assigned to the major
        $this->putJson("/api/v1/applications/{$applicationId}/program", [
            'faculty_id' => $faculty->id,
            'major_id' => $majorId,
            'study_mode' => 'Night',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['study_mode']);

        // Student can choose any study mode assigned to the major
        $this->putJson("/api/v1/applications/{$applicationId}/program", [
            'faculty_id' => $faculty->id,
            'major_id' => $majorId,
            'study_mode' => 'Evening',
        ])
            ->assertOk()
            ->assertJsonPath('data.study_mode', 'Evening');
    }

    public function test_student_can_apply_for_another_major_with_auto_copied_data(): void
    {
        $student = $this->createStudent('multi-major@example.com');
        [$faculty, $major1] = $this->createFacultyAndMajor();
        $major2 = Major::create([
            'faculty_id' => $faculty->id,
            'name' => 'Data Science',
            'slug' => 'data-science',
            'degree_level' => "Bachelor's Degree",
            'study_modes' => ['Morning', 'Afternoon'],
            'is_active' => true,
        ]);

        Sanctum::actingAs($student);

        // 1. Create and submit first application
        $firstAppId = $this->postJson('/api/v1/applications', [
            'academic_year' => '2026-2027',
        ])->assertCreated()->json('data.id');

        $this->putJson("/api/v1/applications/{$firstAppId}/personal-info", $this->validPersonalInfoPayload())->assertOk();
        $this->putJson("/api/v1/applications/{$firstAppId}/academic-background", $this->validAcademicBackgroundPayload())->assertOk();
        $this->putJson("/api/v1/applications/{$firstAppId}/program", [
            'faculty_id' => $faculty->id,
            'major_id' => $major1->id,
            'degree_level' => "Bachelor's Degree",
            'study_mode' => 'Morning',
        ])->assertOk();
        $this->uploadRequiredDocuments($firstAppId);
        $this->postJson("/api/v1/applications/{$firstAppId}/submit", ['declaration_accepted' => true])->assertOk();

        // 2. Create second application for another major — personal info, academic background & supporting docs auto-copied
        $secondRes = $this->postJson('/api/v1/applications', [
            'academic_year' => '2026-2027',
        ])
            ->assertCreated()
            ->assertJsonPath('copied_from_previous', true)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.major_id', null)
            ->assertJsonPath('data.personal_info.full_name_english', 'CHAN SOKHA')
            ->assertJsonPath('data.personal_info.father_name_khmer', 'លៀង សុន')
            ->assertJsonPath('data.academic_background.high_school_name_khmer', 'វិទ្យាល័យព្រះស៊ីសុវត្ថិ')
            ->assertJsonPath('data.progress.personal_info_completed', true)
            ->assertJsonPath('data.progress.academic_background_completed', true)
            ->assertJsonPath('data.progress.documents_completed', true)
            ->assertJsonPath('data.progress.program_selection_completed', false);

        $secondAppId = $secondRes->json('data.id');

        // 3. Cannot select the exact same major already applied for
        $this->putJson("/api/v1/applications/{$secondAppId}/program", [
            'faculty_id' => $faculty->id,
            'major_id' => $major1->id,
            'degree_level' => "Bachelor's Degree",
            'study_mode' => 'Morning',
        ])->assertStatus(422);

        // 4. Can select a different major
        $this->putJson("/api/v1/applications/{$secondAppId}/program", [
            'faculty_id' => $faculty->id,
            'major_id' => $major2->id,
            'degree_level' => "Bachelor's Degree",
            'study_mode' => 'Afternoon',
        ])
            ->assertOk()
            ->assertJsonPath('data.major_id', $major2->id)
            ->assertJsonPath('data.progress.program_selection_completed', true);
    }
}
