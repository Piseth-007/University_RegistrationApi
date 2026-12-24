<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Application\DecideApplicationRequest;
use App\Http\Requests\Application\RequestCorrectionRequest;
use App\Http\Requests\Application\ReviewApplicationRequest;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationStatusHistory;
use App\Models\Examination;
use App\Models\ExaminationAssignment;
use App\Models\PortalNotification;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\NotificationService;
use App\Services\SequenceService;
use App\Support\DashboardCache;
use App\Support\QuerySearch;
use App\Support\RoleCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminApplicationController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $officer = $request->user();
        $scopedFacultyId = $this->scopedFacultyId($officer);
        $academicYear = $request->query('academic_year');
        $normalizedYear = ($academicYear && $academicYear !== 'ALL') ? (string) $academicYear : 'ALL';

        $cacheKey = DashboardCache::key('dashboard:officer', $scopedFacultyId, $normalizedYear);

        $dashboardPayload = Cache::remember($cacheKey, 45, function () use ($scopedFacultyId, $normalizedYear): array {
            $appBaseQuery = Application::query()
                ->where('status', '!=', Application::STATUS_DRAFT);
            if ($scopedFacultyId !== null) {
                $appBaseQuery->where('faculty_id', $scopedFacultyId);
            }

            if ($normalizedYear !== 'ALL') {
                $appBaseQuery->where('academic_year', $normalizedYear);
            }

            $appCounts = (clone $appBaseQuery)
                ->selectRaw('status, COUNT(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status');

            $applicationsSummary = [
                'total' => (int) $appCounts->sum(),
                'draft' => (int) ($appCounts[Application::STATUS_DRAFT] ?? 0),
                'submitted' => (int) ($appCounts[Application::STATUS_SUBMITTED] ?? 0),
                'under_review' => (int) ($appCounts[Application::STATUS_UNDER_REVIEW] ?? 0),
                'need_correction' => (int) ($appCounts[Application::STATUS_NEED_CORRECTION] ?? 0),
                'resubmitted' => (int) ($appCounts[Application::STATUS_RESUBMITTED] ?? 0),
                'approved' => (int) ($appCounts[Application::STATUS_APPROVED] ?? 0),
                'rejected' => (int) ($appCounts[Application::STATUS_REJECTED] ?? 0),
                'pending_review' => (int) ($appCounts[Application::STATUS_SUBMITTED] ?? 0)
                    + (int) ($appCounts[Application::STATUS_RESUBMITTED] ?? 0),
            ];

            $docBaseQuery = ApplicationDocument::query()
                ->join('applications', 'application_documents.application_id', '=', 'applications.id')
                ->where('applications.status', '!=', Application::STATUS_DRAFT);
            if ($scopedFacultyId !== null) {
                $docBaseQuery->where('applications.faculty_id', $scopedFacultyId);
            }

            $docCounts = $docBaseQuery
                ->selectRaw('application_documents.status, COUNT(*) as aggregate')
                ->groupBy('application_documents.status')
                ->pluck('aggregate', 'status');

            $documentsSummary = [
                'total' => (int) $docCounts->sum(),
                'pending' => (int) ($docCounts[ApplicationDocument::STATUS_PENDING] ?? 0),
                'verified' => (int) ($docCounts[ApplicationDocument::STATUS_VERIFIED] ?? 0),
                'rejected' => (int) ($docCounts[ApplicationDocument::STATUS_REJECTED] ?? 0),
                'needs_replacement' => (int) ($docCounts[ApplicationDocument::STATUS_NEEDS_REPLACEMENT] ?? 0),
            ];

            $recentApplications = (clone $appBaseQuery)
                ->with([
                    'user:id,name,email',
                    'faculty:id,name,slug',
                    'major:id,name,slug',
                    'personalInfo:id,application_id,full_name_english,full_name_khmer',
                    'reviewer:id,name',
                ])
                ->latest('updated_at')
                ->latest('id')
                ->limit(10)
                ->get()
                ->map(fn (Application $app) => $this->formatApplicationSummary($app))
                ->values()
                ->all();

            // SQL-side 6-month submission trend (native PostgreSQL date_trunc with SQLite/MySQL fallback)
            $sixMonthsStart = Carbon::now()->startOfMonth()->subMonths(5);
            $monthExpr = match (DB::getDriverName()) {
                'pgsql' => "to_char(date_trunc('month', COALESCE(submitted_at, created_at)), 'YYYY-MM')",
                'mysql', 'mariadb' => "DATE_FORMAT(COALESCE(submitted_at, created_at), '%Y-%m')",
                default => "strftime('%Y-%m', COALESCE(submitted_at, created_at))",
            };

            $monthlyAggregates = (clone $appBaseQuery)
                ->where(function (Builder $q) use ($sixMonthsStart) {
                    $q->where('submitted_at', '>=', $sixMonthsStart)
                        ->orWhere(function (Builder $q2) use ($sixMonthsStart) {
                            $q2->whereNull('submitted_at')->where('created_at', '>=', $sixMonthsStart);
                        });
                })
                ->selectRaw("{$monthExpr} as ym, COUNT(*) as aggregate")
                ->groupByRaw($monthExpr)
                ->pluck('aggregate', 'ym');

            $monthlyCounts = [];
            for ($i = 5; $i >= 0; $i--) {
                $monthDate = Carbon::now()->startOfMonth()->subMonths($i);
                $ym = $monthDate->format('Y-m');
                $monthlyCounts[] = [
                    'month' => $monthDate->format('M'),
                    'year_month' => $ym,
                    'count' => (int) ($monthlyAggregates[$ym] ?? 0),
                ];
            }

            // Real major breakdown within scope
            $majorBreakdown = (clone $appBaseQuery)
                ->with('major:id,name')
                ->selectRaw('major_id, COUNT(*) as aggregate')
                ->groupBy('major_id')
                ->orderByDesc('aggregate')
                ->limit(8)
                ->get()
                ->map(fn ($row) => [
                    'major_id' => $row->major_id,
                    'major_name' => $row->major?->name ?? 'Unassigned',
                    'count' => (int) $row->aggregate,
                ])
                ->values()
                ->all();

            // Real recent review/status activity log
            $recentActivities = ApplicationStatusHistory::query()
                ->join('applications', 'application_status_histories.application_id', '=', 'applications.id')
                ->where('applications.status', '!=', Application::STATUS_DRAFT)
                ->when($scopedFacultyId !== null, fn (Builder $q) => $q->where('applications.faculty_id', $scopedFacultyId))
                ->select('application_status_histories.*')
                ->with([
                    'application:id,reference_number',
                    'actor:id,name',
                ])
                ->orderByDesc('application_status_histories.id')
                ->limit(8)
                ->get()
                ->map(fn (ApplicationStatusHistory $history) => [
                    'id' => $history->id,
                    'activity' => $history->activity,
                    'description' => $history->description,
                    'reference_number' => $history->application?->reference_number,
                    'actor_name' => $history->actor?->name ?? 'System',
                    'created_at' => $history->created_at?->toISOString(),
                ])
                ->values()
                ->all();

            $openSupportTickets = SupportTicket::query()
                ->whereIn('status', ['open', 'in_progress'])
                ->count();

            return [
                'scoped_faculty_id' => $scopedFacultyId,
                'applications' => $applicationsSummary,
                'documents' => $documentsSummary,
                'recent_applications' => $recentApplications,
                'monthly_submissions' => $monthlyCounts,
                'major_breakdown' => $majorBreakdown,
                'recent_activities' => $recentActivities,
                'open_support_tickets' => $openSupportTickets,
            ];
        });

        $unreadNotifications = PortalNotification::query()
            ->where('user_id', $officer->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'message' => 'Officer dashboard summary retrieved successfully.',
            'data' => [
                ...$dashboardPayload,
                'unread_notifications' => $unreadNotifications,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $officer = $request->user();
        $scopedFacultyId = $this->scopedFacultyId($officer);

        $baseQuery = Application::query()
            ->where('status', '!=', Application::STATUS_DRAFT);
        if ($scopedFacultyId !== null) {
            $baseQuery->where('faculty_id', $scopedFacultyId);
        }

        $query = (clone $baseQuery)
            ->with([
                'user:id,name,email',
                'faculty:id,name,slug',
                'major:id,name,slug',
                'reviewer:id,name',
                'personalInfo:id,application_id,full_name_english,full_name_khmer,phone,gender,date_of_birth,current_address',
                'academicBackground:id,application_id,high_school_name_khmer,high_school_graduation_year,bacll_grade',
                'examinationAssignment:id,application_id,examination_id,room_number,seat_number,attendance_status,total_score,max_total_score,percentage,overall_grade,result_status',
                'examinationAssignment.examination:id,name,exam_date,start_time,end_time,center_name,building',
            ])
            ->withCount('documents');

        if ($request->query('sort') === 'oldest') {
            $query->oldest('id');
        } else {
            $query->latest('id');
        }

        if ($status = $request->query('status')) {
            if ($status !== 'ALL') {
                $query->where('status', $status);
            }
        }

        if ($paymentStatus = $request->query('payment_status')) {
            if ($paymentStatus !== 'ALL') {
                $query->where('payment_status', $paymentStatus);
            }
        }

        if ($academicYear = $request->query('academic_year')) {
            if ($academicYear !== 'ALL') {
                $query->where('academic_year', $academicYear);
            }
        }

        if ($scopedFacultyId === null && ($facultyParam = $request->query('faculty_id'))) {
            if ($facultyParam !== 'ALL') {
                if (is_numeric($facultyParam)) {
                    $query->where('faculty_id', (int) $facultyParam);
                } else {
                    $query->whereHas('faculty', fn (Builder $fq) => $fq->where('slug', $facultyParam));
                }
            }
        }

        if ($majorParam = $request->query('major_id')) {
            if ($majorParam !== 'ALL') {
                if (is_numeric($majorParam)) {
                    $query->where('major_id', (int) $majorParam);
                } else {
                    $query->whereHas('major', fn (Builder $mq) => $mq->where('slug', $majorParam));
                }
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function (Builder $q) use ($search) {
                QuerySearch::whereLike($q, 'reference_number', $search);
                $q->orWhereHas('user', function (Builder $uq) use ($search) {
                    QuerySearch::whereLike($uq, 'name', $search);
                    QuerySearch::orWhereLike($uq, 'email', $search);
                })->orWhereHas('personalInfo', function (Builder $pq) use ($search) {
                    QuerySearch::whereLike($pq, 'full_name_english', $search);
                    QuerySearch::orWhereLike($pq, 'full_name_khmer', $search);
                    QuerySearch::orWhereLike($pq, 'phone', $search);
                });
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        $includeSummary = filter_var($request->query('include_summary', '1'), FILTER_VALIDATE_BOOLEAN);
        $summary = null;

        if ($includeSummary) {
            $statusCounts = (clone $baseQuery)
                ->selectRaw('status, COUNT(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status');

            $summary = [
                'total' => (int) $statusCounts->sum(),
                'draft' => (int) ($statusCounts[Application::STATUS_DRAFT] ?? 0),
                'submitted' => (int) ($statusCounts[Application::STATUS_SUBMITTED] ?? 0),
                'under_review' => (int) ($statusCounts[Application::STATUS_UNDER_REVIEW] ?? 0),
                'need_correction' => (int) ($statusCounts[Application::STATUS_NEED_CORRECTION] ?? 0),
                'resubmitted' => (int) ($statusCounts[Application::STATUS_RESUBMITTED] ?? 0),
                'approved' => (int) ($statusCounts[Application::STATUS_APPROVED] ?? 0),
                'rejected' => (int) ($statusCounts[Application::STATUS_REJECTED] ?? 0),
            ];
        }

        $items = collect($paginator->items())
            ->map(fn (Application $application) => $this->formatApplicationListItem($application))
            ->values();

        $response = [
            'message' => 'Applications retrieved successfully.',
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];

        if ($summary !== null) {
            $response['summary'] = $summary;
        }

        return response()->json($response);
    }

    public function show(Request $request, Application $application): JsonResponse
    {
        if ($application->status === Application::STATUS_DRAFT) {
            return response()->json([
                'message' => 'Application has not been submitted yet.',
            ], 404);
        }

        if ($denied = $this->ensureFacultyScope($request, $application)) {
            return $denied;
        }

        $this->loadFullApplication($application);

        return response()->json([
            'message' => 'Application retrieved successfully.',
            'data' => $this->formatApplication($application, includeTimeline: true),
        ]);
    }

    public function startReview(ReviewApplicationRequest $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $application)) {
            return $denied;
        }

        if (! in_array($application->status, [
            Application::STATUS_SUBMITTED,
            Application::STATUS_RESUBMITTED,
        ], true)) {
            return response()->json([
                'message' => "Cannot start review for an application with status '{$application->statusLabel()}'. Only submitted or resubmitted applications can be moved to Under Review.",
            ], 422);
        }

        $officer = $request->user();
        $validated = $request->validated();
        $previousStatus = $application->status;

        DB::transaction(function () use ($application, $officer, $validated, $previousStatus) {
            $application->update([
                'status' => Application::STATUS_UNDER_REVIEW,
                'reviewed_by' => $officer->id,
                'reviewed_at' => now(),
                'officer_feedback' => $validated['officer_feedback'] ?? $application->officer_feedback,
            ]);

            $application->statusHistories()->create([
                'from_status' => $previousStatus,
                'to_status' => Application::STATUS_UNDER_REVIEW,
                'activity' => 'Review started',
                'description' => ! empty($validated['officer_feedback'])
                    ? "Admission Officer started review: {$validated['officer_feedback']}"
                    : 'Admission Officer started reviewing the application.',
                'updated_by' => $officer->id,
            ]);
        });

        $this->loadFullApplication($application->refresh());

        DashboardCache::bump();
        app(NotificationService::class)->notifyApplicationUnderReview($application);

        return response()->json([
            'message' => 'Application moved to Under Review successfully.',
            'data' => $this->formatApplication($application, includeTimeline: true),
        ]);
    }

    public function requestCorrection(RequestCorrectionRequest $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $application)) {
            return $denied;
        }

        if (! in_array($application->status, [
            Application::STATUS_SUBMITTED,
            Application::STATUS_UNDER_REVIEW,
            Application::STATUS_RESUBMITTED,
        ], true)) {
            return response()->json([
                'message' => "Cannot request correction for an application with status '{$application->statusLabel()}'.",
            ], 422);
        }

        $officer = $request->user();
        $validated = $request->validated();
        $previousStatus = $application->status;

        DB::transaction(function () use ($application, $officer, $validated, $previousStatus) {
            $application->update([
                'status' => Application::STATUS_NEED_CORRECTION,
                'reviewed_by' => $officer->id,
                'reviewed_at' => $application->reviewed_at ?? now(),
                'officer_feedback' => $validated['officer_feedback'] ?? $validated['correction_reason'],
                'correction_reason' => $validated['correction_reason'],
                'required_document_or_info' => $validated['required_document_or_info'] ?? null,
                'correction_deadline' => $validated['correction_deadline'] ?? null,
            ]);

            $application->statusHistories()->create([
                'from_status' => $previousStatus,
                'to_status' => Application::STATUS_NEED_CORRECTION,
                'activity' => 'Correction requested',
                'description' => "Admission Officer requested corrections: {$validated['correction_reason']}",
                'updated_by' => $officer->id,
            ]);
        });

        $this->loadFullApplication($application->refresh());

        app(AuditLogService::class)->record(
            $officer,
            'application.correction_requested',
            "Requested correction for application {$application->reference_number}: {$validated['correction_reason']}",
            'Application',
            $application->id,
            [
                'reference_number' => $application->reference_number,
                'from_status' => $previousStatus,
                'to_status' => Application::STATUS_NEED_CORRECTION,
            ],
            $request
        );

        DashboardCache::bump();
        app(NotificationService::class)->notifyCorrectionRequested($application);

        return response()->json([
            'message' => 'Correction request sent to applicant successfully.',
            'data' => $this->formatApplication($application, includeTimeline: true),
        ]);
    }

    public function decide(DecideApplicationRequest $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $application)) {
            return $denied;
        }

        if (! in_array($application->status, [
            Application::STATUS_SUBMITTED,
            Application::STATUS_UNDER_REVIEW,
            Application::STATUS_RESUBMITTED,
        ], true)) {
            return response()->json([
                'message' => "Cannot issue a final decision for an application with status '{$application->statusLabel()}'.",
            ], 422);
        }

        $officer = $request->user();
        $validated = $request->validated();
        $decision = $validated['decision'];
        $previousStatus = $application->status;

        $generatedAssignment = null;

        DB::transaction(function () use ($application, $officer, $validated, $decision, $previousStatus, &$generatedAssignment) {
            $isApproved = $decision === Application::STATUS_APPROVED;

            $updatePayload = [
                'status' => $decision,
                'reviewed_by' => $officer->id,
                'reviewed_at' => $application->reviewed_at ?? now(),
                'decided_at' => now(),
                'officer_feedback' => $validated['officer_feedback'] ?? $application->officer_feedback,
                'correction_reason' => null,
                'required_document_or_info' => null,
                'correction_deadline' => null,
            ];

            if ($isApproved) {
                if (blank($application->exam_code)) {
                    $updatePayload['exam_code'] = Application::generateExamCode($application->academic_year);
                }
                if ($application->payment_status === Application::PAYMENT_SUBMITTED) {
                    $updatePayload['payment_status'] = Application::PAYMENT_VERIFIED;
                }
            }

            $application->update($updatePayload);

            if ($isApproved) {
                $application->documents()
                    ->where('document_type', ApplicationDocument::TYPE_PAYMENT_RECEIPT)
                    ->where('status', ApplicationDocument::STATUS_PENDING)
                    ->update([
                        'status' => ApplicationDocument::STATUS_VERIFIED,
                        'verified_by' => $officer->id,
                        'verified_at' => now(),
                    ]);

                $generatedAssignment = $this->ensureExaminationAssigned($application, $officer);
            }

            $examNote = '';
            if ($isApproved && $application->exam_code) {
                $examNote = " Exam Code issued: {$application->exam_code}.";
            }

            $application->statusHistories()->create([
                'from_status' => $previousStatus,
                'to_status' => $decision,
                'activity' => $isApproved ? 'Application approved & Exam Code issued' : 'Application rejected',
                'description' => ! empty($validated['officer_feedback'])
                    ? $validated['officer_feedback'].$examNote
                    : ($isApproved
                        ? "Application has been approved by the Office of Admissions.{$examNote}"
                        : 'Application has been rejected by the Office of Admissions.'),
                'updated_by' => $officer->id,
            ]);
        });

        $this->loadFullApplication($application->refresh());

        $isApproved = $decision === Application::STATUS_APPROVED;
        $label = $isApproved ? 'approved' : 'rejected';

        app(AuditLogService::class)->record(
            $officer,
            $isApproved ? 'application.approved' : 'application.rejected',
            ucfirst($label)." application {$application->reference_number}"
                .($isApproved && $application->exam_code ? " (Exam Code: {$application->exam_code})." : '.'),
            'Application',
            $application->id,
            [
                'reference_number' => $application->reference_number,
                'from_status' => $previousStatus,
                'decision' => $decision,
                'exam_code' => $application->exam_code,
            ],
            $request
        );

        DashboardCache::bump();
        app(NotificationService::class)->notifyAdmissionDecision($application);
        if ($generatedAssignment) {
            app(NotificationService::class)->notifyExaminationScheduled($generatedAssignment);
        }

        return response()->json([
            'message' => "Application {$label} successfully.",
            'data' => $this->formatApplication($application, includeTimeline: true),
        ]);
    }

    private function scopedFacultyId(User $officer): ?int
    {
        return RoleCache::scopedFacultyId($officer);
    }

    private function ensureFacultyScope(Request $request, Application $application): ?JsonResponse
    {
        $scopedFacultyId = $this->scopedFacultyId($request->user());

        if ($scopedFacultyId !== null && (int) $application->faculty_id !== $scopedFacultyId) {
            return response()->json([
                'message' => 'You are not authorized to manage applications outside your assigned faculty.',
            ], 403);
        }

        return null;
    }

    private function loadFullApplication(Application $application): void
    {
        $application->load([
            'user:id,name,email',
            'faculty',
            'major',
            'reviewer:id,name',
            'personalInfo',
            'academicBackground',
            'documents.verifier:id,name',
            'examinationAssignment.examination',
            'statusHistories.actor:id,name',
        ]);
    }

    private function ensureExaminationAssigned(Application $application, User $officer): ?ExaminationAssignment
    {
        $existing = $application->examinationAssignment()->with('examination')->first();
        if ($existing) {
            return null;
        }

        $examination = Examination::query()
            ->where('academic_year', $application->academic_year)
            ->where('status', Examination::STATUS_SCHEDULED)
            ->where(function (Builder $q) use ($application) {
                if ($application->faculty_id !== null) {
                    $q->where('faculty_id', $application->faculty_id)
                        ->orWhereNull('faculty_id');
                } else {
                    $q->whereNull('faculty_id');
                }
            })
            ->orderByRaw('CASE WHEN faculty_id IS NOT NULL THEN 0 ELSE 1 END')
            ->orderBy('exam_date')
            ->first();

        if (! $examination) {
            $facultyName = $application->faculty()->value('name');
            $examTitle = $facultyName
                ? "{$facultyName} Entrance Examination ({$application->academic_year})"
                : "University Entrance Examination ({$application->academic_year})";

            $examination = Examination::create([
                'academic_year' => $application->academic_year,
                'faculty_id' => $application->faculty_id,
                'major_id' => null,
                'name' => $examTitle,
                'exam_date' => now()->addDays(14)->toDateString(),
                'start_time' => '08:00 AM',
                'end_time' => '11:00 AM',
                'session_name' => 'Morning Session (Session A)',
                'center_name' => 'Main Campus Examination Center',
                'building' => 'Building A',
                'room_number' => 'Room A-201',
                'center_address' => 'Russian Federation Blvd, Phnom Penh',
                'status' => Examination::STATUS_SCHEDULED,
                'created_by' => $officer->id,
            ]);
        }

        $nextSeatIndex = app(SequenceService::class)->next(
            "exam_seat:{$examination->id}",
            static fn (): int => ExaminationAssignment::query()
                ->where('examination_id', $examination->id)
                ->count()
        );
        $seatNumber = sprintf('S-%03d', $nextSeatIndex);

        $assignment = ExaminationAssignment::create([
            'examination_id' => $examination->id,
            'application_id' => $application->id,
            'seat_number' => $seatNumber,
            'room_number' => $examination->room_number,
            'attendance_status' => ExaminationAssignment::ATTENDANCE_ASSIGNED,
            'result_status' => ExaminationAssignment::RESULT_PENDING,
        ]);

        return $assignment->load(['examination', 'application']);
    }

    private function formatApplicationSummary(Application $application): array
    {
        return [
            'id' => $application->id,
            'reference_number' => $application->reference_number,
            'academic_year' => $application->academic_year,
            'status' => $application->status,
            'status_label' => $application->statusLabel(),
            'applicant_name' => $application->personalInfo?->full_name_english
                ?: $application->user?->name,
            'applicant_email' => $application->user?->email,
            'faculty' => $application->faculty?->toArray(),
            'major' => $application->major?->toArray(),
            'reviewer' => $application->reviewer?->toArray(),
            'submitted_at' => $application->submitted_at?->toIso8601String(),
            'updated_at' => $application->updated_at?->toIso8601String(),
        ];
    }

    private function formatApplicationListItem(Application $application): array
    {
        $payload = $application->toArray();
        $payload['status_label'] = $application->statusLabel();

        return $payload;
    }

    private function formatApplication(Application $application, bool $includeTimeline = false): array
    {
        $payload = $application->toArray();
        $payload['status_label'] = $application->statusLabel();
        $payload['progress'] = $application->getStepProgress();

        if ($application->relationLoaded('documents')) {
            $payload['documents'] = $application->documents->map(function (ApplicationDocument $document) {
                $docPayload = $document->toArray();
                $docPayload['type_label'] = $document->typeLabel();
                $docPayload['status_label'] = $document->statusLabel();
                $docPayload['formatted_file_size'] = $document->formattedFileSize();

                return $docPayload;
            })->values()->all();
        }

        if ($includeTimeline) {
            $payload['timeline'] = $application->buildTimeline();
        }

        return $payload;
    }
}
