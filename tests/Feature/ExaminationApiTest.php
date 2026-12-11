<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Examination;
use App\Models\ExaminationAssignment;
use App\Models\Faculty;
use App\Models\Major;
use App\Models\PortalNotification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExaminationApiTest extends TestCase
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
        string $status = Application::STATUS_APPROVED
    ): Application {
        $application = Application::create([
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

        $application->personalInfo()->create([
            'full_name_english' => $student->name,
            'full_name_khmer' => 'សុខា ចាន់',
            'email' => $student->email,
        ]);

        return $application;
    }

    public function test_full_examination_lifecycle_from_schedule_to_published_results(): void
    {
        $officer = $this->createUser($this->staffRole, 'officer@example.com');
        $student = $this->createUser($this->studentRole, 'sokha@example.com', name: 'Sokha Chan');
        $application = $this->makeApplication($student, $this->scienceFaculty, $this->csMajor, Application::STATUS_APPROVED);

        // 1. Before assignment: student sees Not Yet Scheduled & results unavailable
        Sanctum::actingAs($student);

        $this->getJson("/api/v1/applications/{$application->id}/examination")
            ->assertOk()
            ->assertJsonPath('data.scheduled', false)
            ->assertJsonPath('data.status_label', 'Not Yet Scheduled');

        $this->getJson("/api/v1/applications/{$application->id}/examination-result")
            ->assertOk()
            ->assertJsonPath('data.results_available', false);

        // 2. Officer creates exam session
        Sanctum::actingAs($officer);

        $examResponse = $this->postJson('/api/v1/admin/examinations', [
            'academic_year' => '2026-2027',
            'faculty_id' => $this->scienceFaculty->id,
            'major_id' => $this->csMajor->id,
            'name' => 'National University Entrance Examination — Computer Science',
            'exam_date' => '2027-08-24',
            'start_time' => '07:30 AM',
            'end_time' => '11:30 AM',
            'session_name' => 'Morning Session (Session A)',
            'center_name' => 'Main Campus Examination Center (Campus A)',
            'building' => 'Building A',
            'room_number' => 'Room A-204',
            'center_address' => 'Russian Federation Blvd, Phnom Penh',
        ])->assertCreated();

        $examId = $examResponse->json('data.id');

        // Cannot publish before any graded assignments exist
        $this->postJson("/api/v1/admin/examinations/{$examId}/publish-results")
            ->assertStatus(422);

        // 3. Assign student to exam
        $assignResponse = $this->postJson("/api/v1/admin/examinations/{$examId}/assign", [
            'assignments' => [
                [
                    'application_id' => $application->id,
                    'seat_number' => 'Seat 18',
                ],
            ],
        ])->assertCreated();

        $assignmentId = $assignResponse->json('data.0.id');

        // Student received examination scheduled notification
        $this->assertDatabaseHas('portal_notifications', [
            'user_id' => $student->id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_EXAMINATION,
        ]);

        // Student can view schedule & admission card
        Sanctum::actingAs($student);

        $this->getJson("/api/v1/applications/{$application->id}/examination")
            ->assertOk()
            ->assertJsonPath('data.scheduled', true)
            ->assertJsonPath('data.status_label', 'Scheduled')
            ->assertJsonPath('data.schedule.seat_number', 'Seat 18')
            ->assertJsonPath('data.admission_card.student_name', 'Sokha Chan')
            ->assertJsonPath('data.admission_card.room_number', 'Room A-204');

        // 4. Officer records scores (rejects obtained > maximum)
        Sanctum::actingAs($officer);

        $this->putJson("/api/v1/admin/examination-assignments/{$assignmentId}/scores", [
            'scores' => [
                ['subject_name' => 'Mathematics', 'obtained_score' => 120, 'maximum_score' => 100],
            ],
            'result_status' => ExaminationAssignment::RESULT_ACCEPTED,
        ])->assertStatus(422);

        $this->putJson("/api/v1/admin/examination-assignments/{$assignmentId}/scores", [
            'scores' => [
                ['subject_name' => 'Mathematics', 'subject_name_khmer' => 'គណិតវិទ្យា', 'obtained_score' => 88, 'maximum_score' => 100],
                ['subject_name' => 'English', 'subject_name_khmer' => 'ភាសាអង់គ្លេស', 'obtained_score' => 82, 'maximum_score' => 100],
                ['subject_name' => 'General Knowledge', 'obtained_score' => 85, 'maximum_score' => 100],
            ],
            'result_status' => ExaminationAssignment::RESULT_ACCEPTED,
            'remarks' => 'Strong mathematics performance.',
        ])
            ->assertOk()
            ->assertJsonPath('data.total_score', 255)
            ->assertJsonPath('data.max_total_score', 300)
            ->assertJsonPath('data.percentage', 85)
            ->assertJsonPath('data.overall_grade', 'A-')
            ->assertJsonPath('data.result_status', ExaminationAssignment::RESULT_ACCEPTED);

        // Before publishing: public results endpoint returns empty & student result still hidden
        $this->getJson('/api/v1/results')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        Sanctum::actingAs($student);
        $this->getJson("/api/v1/applications/{$application->id}/examination-result")
            ->assertOk()
            ->assertJsonPath('data.results_available', false);

        // 5. Officer publishes results
        Sanctum::actingAs($officer);

        $this->postJson("/api/v1/admin/examinations/{$examId}/publish-results")
            ->assertOk()
            ->assertJsonPath('data.published_count', 1)
            ->assertJsonPath('data.newly_notified_count', 1);

        // Published exam cannot be deleted
        $this->deleteJson("/api/v1/admin/examinations/{$examId}")->assertStatus(422);

        // Student received results notification
        $this->assertDatabaseHas('portal_notifications', [
            'user_id' => $student->id,
            'application_id' => $application->id,
            'category' => PortalNotification::CATEGORY_RESULTS,
        ]);

        // Student can now view detailed results
        Sanctum::actingAs($student);

        $this->getJson("/api/v1/applications/{$application->id}/examination-result")
            ->assertOk()
            ->assertJsonPath('data.results_available', true)
            ->assertJsonPath('data.result_status', ExaminationAssignment::RESULT_ACCEPTED)
            ->assertJsonPath('data.summary.percentage', 85)
            ->assertJsonCount(3, 'data.scores');

        // Public results lookup works without auth and filters by reference number
        $this->getJson("/api/v1/results?reference_number={$application->reference_number}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference_number', $application->reference_number)
            ->assertJsonPath('data.0.applicant_name', 'Sokha Chan')
            ->assertJsonPath('data.0.result_status_label', 'Accepted')
            ->assertJsonPath('data.0.overall_grade', 'A-');
    }

    public function test_authorization_draft_rejection_and_faculty_scoping_for_examinations(): void
    {
        $scienceStaff = $this->createUser($this->staffRole, 'science.staff@example.com', $this->scienceFaculty->id);
        $student1 = $this->createUser($this->studentRole, 's1@example.com');
        $student2 = $this->createUser($this->studentRole, 's2@example.com');

        $draftApp = $this->makeApplication($student1, $this->scienceFaculty, $this->csMajor, Application::STATUS_DRAFT);
        $engApp = $this->makeApplication($student2, $this->engineeringFaculty, $this->iteMajor, Application::STATUS_APPROVED);

        // Student cannot access admin exam routes or another student's exam
        Sanctum::actingAs($student1);
        $this->getJson('/api/v1/admin/examinations')->assertForbidden();
        $this->getJson("/api/v1/applications/{$engApp->id}/examination")->assertForbidden();
        $this->getJson("/api/v1/applications/{$engApp->id}/examination-result")->assertForbidden();

        // Faculty-scoped staff cannot create exam for another faculty
        Sanctum::actingAs($scienceStaff);
        $this->postJson('/api/v1/admin/examinations', [
            'academic_year' => '2026-2027',
            'faculty_id' => $this->engineeringFaculty->id,
            'name' => 'Engineering Exam',
            'exam_date' => '2027-08-25',
            'start_time' => '08:00 AM',
            'end_time' => '11:00 AM',
            'center_name' => 'Campus A',
            'building' => 'Building B',
            'room_number' => 'B-101',
        ])->assertForbidden();

        // Create exam in Science faculty
        $exam = Examination::create([
            'academic_year' => '2026-2027',
            'faculty_id' => $this->scienceFaculty->id,
            'name' => 'Science Entrance Exam',
            'exam_date' => '2027-08-25',
            'start_time' => '08:00 AM',
            'end_time' => '11:00 AM',
            'center_name' => 'Campus A',
            'building' => 'Building A',
            'room_number' => 'A-101',
            'status' => Examination::STATUS_SCHEDULED,
        ]);

        // Cannot assign draft application
        $this->postJson("/api/v1/admin/examinations/{$exam->id}/assign", [
            'assignments' => [
                ['application_id' => $draftApp->id, 'seat_number' => 'Seat 1'],
            ],
        ])->assertStatus(422);

        // Cannot assign Engineering application as Science staff
        $this->postJson("/api/v1/admin/examinations/{$exam->id}/assign", [
            'assignments' => [
                ['application_id' => $engApp->id, 'seat_number' => 'Seat 2'],
            ],
        ])->assertForbidden();
    }
}
