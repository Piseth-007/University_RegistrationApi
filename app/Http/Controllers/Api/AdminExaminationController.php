<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Examination\AssignExaminationRequest;
use App\Http\Requests\Examination\RecordExaminationScoresRequest;
use App\Http\Requests\Examination\StoreExaminationRequest;
use App\Http\Requests\Examination\UpdateExaminationRequest;
use App\Models\Application;
use App\Models\Examination;
use App\Models\ExaminationAssignment;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminExaminationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $scopedFacultyId = $this->scopedFacultyId($request->user());

        $query = Examination::query()
            ->with(['faculty:id,name,slug', 'major:id,name,slug', 'creator:id,name'])
            ->withCount('assignments')
            ->latest('exam_date')
            ->latest('id');

        if ($scopedFacultyId !== null) {
            $query->where(function ($q) use ($scopedFacultyId) {
                $q->where('faculty_id', $scopedFacultyId)
                    ->orWhereNull('faculty_id');
            });
        } elseif ($facultyId = $request->query('faculty_id')) {
            if ($facultyId !== 'ALL') {
                $query->where('faculty_id', (int) $facultyId);
            }
        }

        if ($academicYear = $request->query('academic_year')) {
            if ($academicYear !== 'ALL') {
                $query->where('academic_year', $academicYear);
            }
        }

        if ($status = $request->query('status')) {
            if ($status !== 'ALL') {
                $query->where('status', $status);
            }
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        $items = collect($paginator->items())
            ->map(fn (Examination $exam) => $this->formatExamination($exam))
            ->values();

        return response()->json([
            'message' => 'Examinations retrieved successfully.',
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreExaminationRequest $request): JsonResponse
    {
        $officer = $request->user();
        $scopedFacultyId = $this->scopedFacultyId($officer);
        $validated = $request->validated();

        if ($scopedFacultyId !== null) {
            if (! empty($validated['faculty_id']) && (int) $validated['faculty_id'] !== $scopedFacultyId) {
                return response()->json([
                    'message' => 'You are not authorized to create examinations for another faculty.',
                ], 403);
            }
            $validated['faculty_id'] = $scopedFacultyId;
        }

        $examination = Examination::create([
            ...$validated,
            'status' => $validated['status'] ?? Examination::STATUS_SCHEDULED,
            'created_by' => $officer->id,
        ]);

        $examination->load(['faculty:id,name,slug', 'major:id,name,slug', 'creator:id,name'])
            ->loadCount('assignments');

        return response()->json([
            'message' => 'Examination created successfully.',
            'data' => $this->formatExamination($examination),
        ], 201);
    }

    public function show(Request $request, Examination $examination): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $examination)) {
            return $denied;
        }

        $examination->load([
            'faculty:id,name,slug',
            'major:id,name,slug',
            'creator:id,name',
            'assignments.application:id,user_id,reference_number,status,faculty_id,major_id',
            'assignments.application.user:id,name,email',
            'assignments.application.personalInfo:id,application_id,full_name_english,full_name_khmer',
            'assignments.grader:id,name',
        ])->loadCount('assignments');

        return response()->json([
            'message' => 'Examination retrieved successfully.',
            'data' => $this->formatExamination($examination),
        ]);
    }

    public function update(UpdateExaminationRequest $request, Examination $examination): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $examination)) {
            return $denied;
        }

        $examination->update($request->validated());
        $examination->refresh()->load(['faculty:id,name,slug', 'major:id,name,slug', 'creator:id,name'])
            ->loadCount('assignments');

        return response()->json([
            'message' => 'Examination updated successfully.',
            'data' => $this->formatExamination($examination),
        ]);
    }

    public function destroy(Request $request, Examination $examination): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $examination)) {
            return $denied;
        }

        if ($examination->results_published_at !== null) {
            return response()->json([
                'message' => 'Cannot delete an examination whose results have already been published.',
            ], 422);
        }

        $examination->delete();

        return response()->json([
            'message' => 'Examination deleted successfully.',
        ]);
    }

    public function assign(AssignExaminationRequest $request, Examination $examination): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $examination)) {
            return $denied;
        }

        if ($examination->status === Examination::STATUS_CANCELLED) {
            return response()->json([
                'message' => 'Cannot assign applicants to a cancelled examination.',
            ], 422);
        }

        $scopedFacultyId = $this->scopedFacultyId($request->user());
        $items = $request->validated('assignments');
        $createdOrUpdated = [];

        $applicationIds = collect($items)->pluck('application_id')->unique()->all();
        $applications = Application::whereIn('id', $applicationIds)->get()->keyBy('id');

        foreach ($items as $item) {
            $application = $applications->get($item['application_id']);
            if (! $application) {
                continue;
            }

            if ($application->status === Application::STATUS_DRAFT || $application->status === Application::STATUS_REJECTED) {
                return response()->json([
                    'message' => "Application {$application->reference_number} cannot be assigned to an examination while its status is '{$application->statusLabel()}'.",
                ], 422);
            }

            if ($scopedFacultyId !== null && (int) $application->faculty_id !== $scopedFacultyId) {
                return response()->json([
                    'message' => 'You are not authorized to assign applications outside your assigned faculty.',
                ], 403);
            }
        }

        DB::transaction(function () use ($examination, $items, &$createdOrUpdated) {
            foreach ($items as $item) {
                $assignment = ExaminationAssignment::updateOrCreate(
                    ['application_id' => $item['application_id']],
                    [
                        'examination_id' => $examination->id,
                        'seat_number' => $item['seat_number'],
                        'room_number' => $item['room_number'] ?? null,
                    ]
                );

                $createdOrUpdated[] = $assignment;
            }
        });

        $notificationService = app(NotificationService::class);
        foreach ($createdOrUpdated as $assignment) {
            $notificationService->notifyExaminationScheduled($assignment);
        }

        return response()->json([
            'message' => 'Applicants assigned to examination successfully.',
            'data' => collect($createdOrUpdated)->map(fn (ExaminationAssignment $a) => $a->fresh(['application:id,reference_number,user_id']))->values(),
        ], 201);
    }

    public function recordScores(RecordExaminationScoresRequest $request, ExaminationAssignment $assignment): JsonResponse
    {
        $assignment->loadMissing(['examination', 'application']);

        if ($assignment->examination && ($denied = $this->ensureFacultyScope($request, $assignment->examination))) {
            return $denied;
        }

        $validated = $request->validated();
        $rawScores = $validated['scores'];

        $totalObtained = 0.0;
        $totalMax = 0.0;
        $normalizedScores = [];

        foreach ($rawScores as $scoreRow) {
            $obtained = (float) $scoreRow['obtained_score'];
            $max = (float) $scoreRow['maximum_score'];

            if ($obtained > $max) {
                return response()->json([
                    'message' => "Obtained score for {$scoreRow['subject_name']} cannot exceed maximum score ({$max}).",
                ], 422);
            }

            $subjectPct = $max > 0 ? round(($obtained / $max) * 100, 2) : 0.0;
            $normalizedScores[] = [
                'subject_name' => $scoreRow['subject_name'],
                'subject_name_khmer' => $scoreRow['subject_name_khmer'] ?? null,
                'obtained_score' => $obtained,
                'maximum_score' => $max,
                'grade' => $scoreRow['grade'] ?? ExaminationAssignment::gradeForPercentage($subjectPct),
            ];

            $totalObtained += $obtained;
            $totalMax += $max;
        }

        $percentage = $totalMax > 0 ? round(($totalObtained / $totalMax) * 100, 2) : 0.0;
        $overallGrade = $validated['overall_grade'] ?? ExaminationAssignment::gradeForPercentage($percentage);

        $assignment->update([
            'attendance_status' => $validated['attendance_status'] ?? ExaminationAssignment::ATTENDANCE_PRESENT,
            'scores' => $normalizedScores,
            'total_score' => round($totalObtained, 2),
            'max_total_score' => round($totalMax, 2),
            'percentage' => $percentage,
            'overall_grade' => $overallGrade,
            'result_status' => $validated['result_status'],
            'remarks' => $validated['remarks'] ?? $assignment->remarks,
            'graded_by' => $request->user()->id,
            'graded_at' => now(),
        ]);

        $assignment->refresh()->load(['examination:id,name,academic_year', 'application:id,reference_number,user_id', 'grader:id,name']);

        return response()->json([
            'message' => 'Examination scores recorded successfully.',
            'data' => $assignment,
        ]);
    }

    public function publishResults(Request $request, Examination $examination): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $examination)) {
            return $denied;
        }

        $gradedAssignments = $examination->assignments()
            ->whereNotNull('graded_at')
            ->get();

        if ($gradedAssignments->isEmpty()) {
            return response()->json([
                'message' => 'Cannot publish results because no graded assignments exist for this examination.',
            ], 422);
        }

        $now = now();
        $newlyPublished = [];

        DB::transaction(function () use ($examination, $gradedAssignments, $now, &$newlyPublished) {
            $examination->update([
                'status' => Examination::STATUS_COMPLETED,
                'results_published_at' => $now,
            ]);

            foreach ($gradedAssignments as $assignment) {
                $wasUnpublished = $assignment->published_at === null;
                $assignment->update(['published_at' => $now]);

                if ($wasUnpublished) {
                    $newlyPublished[] = $assignment->fresh(['examination', 'application']);
                }
            }
        });

        $notificationService = app(NotificationService::class);
        foreach ($newlyPublished as $assignment) {
            $notificationService->notifyExaminationResultsPublished($assignment);
        }

        return response()->json([
            'message' => 'Examination results published successfully.',
            'data' => [
                'examination_id' => $examination->id,
                'published_count' => $gradedAssignments->count(),
                'newly_notified_count' => count($newlyPublished),
                'results_published_at' => $now->toIso8601String(),
            ],
        ]);
    }

    private function scopedFacultyId(User $officer): ?int
    {
        $officer->loadMissing('role');

        if ($officer->role?->name === 'staff' && $officer->faculty_id !== null) {
            return (int) $officer->faculty_id;
        }

        return null;
    }

    private function ensureFacultyScope(Request $request, Examination $examination): ?JsonResponse
    {
        $scopedFacultyId = $this->scopedFacultyId($request->user());

        if (
            $scopedFacultyId !== null
            && $examination->faculty_id !== null
            && (int) $examination->faculty_id !== $scopedFacultyId
        ) {
            return response()->json([
                'message' => 'You are not authorized to manage examinations outside your assigned faculty.',
            ], 403);
        }

        return null;
    }

    private function formatExamination(Examination $examination): array
    {
        $payload = $examination->toArray();
        $payload['status_label'] = $examination->statusLabel();

        return $payload;
    }
}
