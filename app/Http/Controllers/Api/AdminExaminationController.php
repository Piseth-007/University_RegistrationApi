<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Examination\AssignExaminationRequest;
use App\Http\Requests\Examination\RecordExaminationScoresRequest;
use App\Http\Requests\Examination\StoreExaminationRequest;
use App\Http\Requests\Examination\UpdateExaminationRequest;
use App\Jobs\NotifyExamResultsPublishedJob;
use App\Jobs\NotifyExamScheduledJob;
use App\Models\Application;
use App\Models\Examination;
use App\Models\ExaminationAssignment;
use App\Models\User;
use App\Services\AuditLogService;
use App\Support\DashboardCache;
use App\Support\QuerySearch;
use App\Support\RoleCache;
use Illuminate\Database\Eloquent\Builder;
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

        DashboardCache::bump();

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
        ])->loadCount([
            'assignments',
            'assignments as graded_count' => fn (Builder $q) => $q->whereNotNull('graded_at'),
            'assignments as accepted_count' => fn (Builder $q) => $q->where('result_status', ExaminationAssignment::RESULT_ACCEPTED),
            'assignments as not_accepted_count' => fn (Builder $q) => $q->where('result_status', ExaminationAssignment::RESULT_NOT_ACCEPTED),
        ]);

        if ($request->boolean('include_assignments')) {
            $examination->load([
                'assignments.application:id,user_id,reference_number,status,faculty_id,major_id',
                'assignments.application.user:id,name,email',
                'assignments.application.personalInfo:id,application_id,full_name_english,full_name_khmer',
                'assignments.grader:id,name',
            ]);
        }

        return response()->json([
            'message' => 'Examination retrieved successfully.',
            'data' => $this->formatExamination($examination),
        ]);
    }

    public function assignments(Request $request, Examination $examination): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $examination)) {
            return $denied;
        }

        $query = $examination->assignments()
            ->with([
                'application:id,user_id,reference_number,status,faculty_id,major_id',
                'application.user:id,name,email',
                'application.personalInfo:id,application_id,full_name_english,full_name_khmer',
                'grader:id,name',
            ])
            ->orderBy('seat_number')
            ->orderBy('id');

        if ($resultStatus = $request->query('result_status')) {
            if ($resultStatus !== 'ALL') {
                $query->where('result_status', $resultStatus);
            }
        }

        if ($attendanceStatus = $request->query('attendance_status')) {
            if ($attendanceStatus !== 'ALL') {
                $query->where('attendance_status', $attendanceStatus);
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function (Builder $q) use ($search): void {
                QuerySearch::whereLike($q, 'seat_number', $search);
                $q->orWhereHas('application', function (Builder $aq) use ($search): void {
                    QuerySearch::whereLike($aq, 'reference_number', $search);
                    $aq->orWhereHas('user', function (Builder $uq) use ($search): void {
                        QuerySearch::whereLike($uq, 'name', $search);
                        QuerySearch::orWhereLike($uq, 'email', $search);
                    })->orWhereHas('personalInfo', function (Builder $pq) use ($search): void {
                        QuerySearch::whereLike($pq, 'full_name_english', $search);
                        QuerySearch::orWhereLike($pq, 'full_name_khmer', $search);
                    });
                });
            });
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $paginator = $query->paginate($perPage);

        $items = collect($paginator->items())->map(function (ExaminationAssignment $assignment): array {
            $payload = $assignment->toArray();
            $payload['result_status_label'] = $assignment->resultStatusLabel();

            return $payload;
        })->values();

        return response()->json([
            'message' => 'Examination assignments retrieved successfully.',
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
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

        DashboardCache::bump();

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
        DashboardCache::bump();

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

        $now = now();
        $upsertRows = [];
        $validApplicationIds = [];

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

            $validApplicationIds[] = (int) $application->id;
            $upsertRows[$application->id] = [
                'application_id' => $application->id,
                'examination_id' => $examination->id,
                'seat_number' => $item['seat_number'],
                'room_number' => $item['room_number'] ?? null,
                'attendance_status' => ExaminationAssignment::ATTENDANCE_ASSIGNED,
                'result_status' => ExaminationAssignment::RESULT_PENDING,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($upsertRows !== []) {
            DB::transaction(function () use ($upsertRows): void {
                foreach (array_chunk(array_values($upsertRows), 500) as $chunk) {
                    ExaminationAssignment::upsert(
                        $chunk,
                        ['application_id'],
                        ['examination_id', 'seat_number', 'room_number', 'updated_at']
                    );
                }
            });
        }

        $assignments = ExaminationAssignment::query()
            ->whereIn('application_id', array_values(array_unique($validApplicationIds)))
            ->with('application:id,reference_number,user_id')
            ->get();

        if ($assignments->isNotEmpty()) {
            NotifyExamScheduledJob::dispatch(
                examinationId: $examination->id,
                assignmentIds: $assignments->pluck('id')->all(),
            );
        }

        return response()->json([
            'message' => 'Applicants assigned to examination successfully.',
            'data' => $assignments->values(),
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

        DashboardCache::bump();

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

        $gradedCount = $examination->assignments()
            ->whereNotNull('graded_at')
            ->count();

        if ($gradedCount === 0) {
            return response()->json([
                'message' => 'Cannot publish results because no graded assignments exist for this examination.',
            ], 422);
        }

        $now = now();
        $newlyPublishedIds = [];

        DB::transaction(function () use ($examination, $now, &$newlyPublishedIds): void {
            $newlyPublishedIds = $examination->assignments()
                ->whereNotNull('graded_at')
                ->whereNull('published_at')
                ->pluck('id')
                ->all();

            $examination->update([
                'status' => Examination::STATUS_COMPLETED,
                'results_published_at' => $now,
            ]);

            $examination->assignments()
                ->whereNotNull('graded_at')
                ->update([
                    'published_at' => $now,
                    'updated_at' => $now,
                ]);
        });

        if ($newlyPublishedIds !== []) {
            NotifyExamResultsPublishedJob::dispatch(
                examinationId: $examination->id,
                assignmentIds: $newlyPublishedIds,
            );
        }

        app(AuditLogService::class)->record(
            $request->user(),
            'examination.published',
            "Published examination results for {$examination->name} ({$gradedCount} graded candidate(s)).",
            'Examination',
            $examination->id,
            [
                'name' => $examination->name,
                'published_count' => $gradedCount,
                'newly_notified_count' => count($newlyPublishedIds),
            ],
            $request
        );

        DashboardCache::bump();

        return response()->json([
            'message' => 'Examination results published successfully.',
            'data' => [
                'examination_id' => $examination->id,
                'published_count' => $gradedCount,
                'newly_notified_count' => count($newlyPublishedIds),
                'results_published_at' => $now->toIso8601String(),
            ],
        ]);
    }

    private function scopedFacultyId(User $officer): ?int
    {
        return RoleCache::scopedFacultyId($officer);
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
