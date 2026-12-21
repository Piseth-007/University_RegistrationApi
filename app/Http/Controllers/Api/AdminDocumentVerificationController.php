<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Document\VerifyDocumentRequest;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\DashboardCache;
use App\Support\QuerySearch;
use App\Support\RoleCache;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminDocumentVerificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $scopedFacultyId = $this->scopedFacultyId($request->user());

        $baseQuery = ApplicationDocument::query()
            ->whereHas('application', function ($q) use ($scopedFacultyId) {
                $q->where('status', '!=', Application::STATUS_DRAFT);
                if ($scopedFacultyId !== null) {
                    $q->where('faculty_id', $scopedFacultyId);
                }
            });

        $query = (clone $baseQuery)
            ->with([
                'application:id,user_id,reference_number,academic_year,status,faculty_id,major_id,payment_status,payment_amount,payment_method,payment_reference',
                'application.user:id,name,email',
                'application.personalInfo:id,application_id,full_name_english,full_name_khmer',
                'application.faculty:id,name,slug',
                'application.major:id,name,slug',
                'verifier:id,name',
            ])
            ->latest('id');

        if ($status = $request->query('status')) {
            if ($status !== 'ALL') {
                $query->where('status', $status);
            }
        }

        if ($documentType = $request->query('document_type')) {
            if ($documentType !== 'ALL') {
                $query->where('document_type', $documentType);
            }
        }

        if ($applicationId = $request->query('application_id')) {
            $query->where('application_id', (int) $applicationId);
        }

        if ($scopedFacultyId === null && ($facultyParam = $request->query('faculty_id'))) {
            if ($facultyParam !== 'ALL') {
                $query->whereHas('application', function ($appQuery) use ($facultyParam) {
                    if (is_numeric($facultyParam)) {
                        $appQuery->where('faculty_id', (int) $facultyParam);
                    } else {
                        $appQuery->whereHas('faculty', fn ($fq) => $fq->where('slug', $facultyParam));
                    }
                });
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                QuerySearch::whereLike($q, 'original_name', $search);
                $q->orWhereHas('application', function ($aq) use ($search) {
                    QuerySearch::whereLike($aq, 'reference_number', $search);
                    $aq->orWhereHas('user', function ($uq) use ($search) {
                        QuerySearch::whereLike($uq, 'name', $search);
                        QuerySearch::orWhereLike($uq, 'email', $search);
                    })->orWhereHas('personalInfo', function ($pq) use ($search) {
                        QuerySearch::whereLike($pq, 'full_name_english', $search);
                    });
                });
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        $includeSummary = filter_var($request->query('include_summary', '1'), FILTER_VALIDATE_BOOLEAN);
        $summary = null;

        if ($includeSummary) {
            $statusCounts = ApplicationDocument::query()
                ->join('applications', 'application_documents.application_id', '=', 'applications.id')
                ->where('applications.status', '!=', Application::STATUS_DRAFT)
                ->when($scopedFacultyId !== null, fn ($q) => $q->where('applications.faculty_id', $scopedFacultyId))
                ->selectRaw('application_documents.status, COUNT(*) as aggregate')
                ->groupBy('application_documents.status')
                ->pluck('aggregate', 'status');

            $summary = [
                'total' => (int) $statusCounts->sum(),
                'pending' => (int) ($statusCounts[ApplicationDocument::STATUS_PENDING] ?? 0),
                'verified' => (int) ($statusCounts[ApplicationDocument::STATUS_VERIFIED] ?? 0),
                'rejected' => (int) ($statusCounts[ApplicationDocument::STATUS_REJECTED] ?? 0),
                'needs_replacement' => (int) ($statusCounts[ApplicationDocument::STATUS_NEEDS_REPLACEMENT] ?? 0),
            ];
        }

        $items = collect($paginator->items())
            ->map(fn (ApplicationDocument $doc) => $this->formatDocument($doc))
            ->values();

        $response = [
            'message' => 'Documents retrieved successfully.',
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

    public function show(Request $request, ApplicationDocument $document): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $document)) {
            return $denied;
        }

        $document->load([
            'application:id,user_id,reference_number,academic_year,status,faculty_id,major_id,payment_status,payment_amount,payment_method,payment_reference',
            'application.user:id,name,email',
            'application.personalInfo:id,application_id,full_name_english,full_name_khmer',
            'application.faculty:id,name,slug',
            'application.major:id,name,slug',
            'verifier:id,name',
            'histories.actor:id,name',
        ]);

        return response()->json([
            'message' => 'Document retrieved successfully.',
            'data' => $this->formatDocument($document),
        ]);
    }

    public function download(Request $request, ApplicationDocument $document): StreamedResponse|JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $document)) {
            return $denied;
        }

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($document->disk);

        if (! $storage->exists($document->file_path)) {
            return response()->json([
                'message' => 'The document file could not be found in storage.',
            ], 404);
        }

        return $storage->download($document->file_path, $document->original_name);
    }

    public function verify(VerifyDocumentRequest $request, ApplicationDocument $document): JsonResponse
    {
        if ($denied = $this->ensureFacultyScope($request, $document)) {
            return $denied;
        }

        $validated = $request->validated();
        $newStatus = $validated['status'];
        $previousStatus = $document->status;
        $officer = $request->user();

        DB::transaction(function () use ($request, $document, $validated, $newStatus, $previousStatus, $officer) {
            $document->update([
                'status' => $newStatus,
                'review_note' => $validated['review_note'] ?? $document->review_note,
                'rejection_reason' => $newStatus === ApplicationDocument::STATUS_VERIFIED
                    ? null
                    : ($validated['rejection_reason'] ?? null),
                'verified_by' => $officer->id,
                'verified_at' => now(),
            ]);

            $action = match ($newStatus) {
                ApplicationDocument::STATUS_VERIFIED => 'Document verified',
                ApplicationDocument::STATUS_REJECTED => 'Document rejected',
                ApplicationDocument::STATUS_NEEDS_REPLACEMENT => 'Replacement requested',
                default => 'Document status updated',
            };

            $document->histories()->create([
                'action' => $action,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'actor_id' => $officer->id,
                'comment' => $validated['rejection_reason'] ?? $validated['review_note'] ?? null,
            ]);

            if ($document->document_type === ApplicationDocument::TYPE_PAYMENT_RECEIPT && $document->application) {
                $document->application->update([
                    'payment_status' => $newStatus === ApplicationDocument::STATUS_VERIFIED
                        ? Application::PAYMENT_VERIFIED
                        : Application::PAYMENT_REJECTED,
                ]);
            }

            $shouldFlagApplication = $request->boolean('flag_application_for_correction')
                && in_array($newStatus, [
                    ApplicationDocument::STATUS_REJECTED,
                    ApplicationDocument::STATUS_NEEDS_REPLACEMENT,
                ], true);

            if ($shouldFlagApplication) {
                $application = $document->application;

                if ($application && in_array($application->status, [
                    Application::STATUS_SUBMITTED,
                    Application::STATUS_UNDER_REVIEW,
                    Application::STATUS_RESUBMITTED,
                ], true)) {
                    $previousAppStatus = $application->status;

                    $application->update([
                        'status' => Application::STATUS_NEED_CORRECTION,
                        'reviewed_by' => $officer->id,
                        'reviewed_at' => $application->reviewed_at ?? now(),
                        'officer_feedback' => $validated['rejection_reason'],
                        'correction_reason' => $validated['rejection_reason'],
                        'required_document_or_info' => $document->typeLabel(),
                        'correction_deadline' => $validated['correction_deadline'] ?? $application->correction_deadline,
                    ]);

                    $application->statusHistories()->create([
                        'from_status' => $previousAppStatus,
                        'to_status' => Application::STATUS_NEED_CORRECTION,
                        'activity' => 'Document correction requested',
                        'description' => "Officer requested correction for {$document->typeLabel()}: {$validated['rejection_reason']}",
                        'updated_by' => $officer->id,
                    ]);
                }
            }
        });

        $document->refresh()->load([
            'application:id,user_id,reference_number,academic_year,status,faculty_id,major_id,payment_status,payment_amount,payment_method,payment_reference',
            'application.user:id,name,email',
            'application.personalInfo:id,application_id,full_name_english,full_name_khmer',
            'application.faculty:id,name,slug',
            'application.major:id,name,slug',
            'verifier:id,name',
            'histories.actor:id,name',
        ]);

        DashboardCache::bump();
        app(NotificationService::class)->notifyDocumentVerified($document);

        return response()->json([
            'message' => 'Document verification updated successfully.',
            'data' => $this->formatDocument($document),
        ]);
    }

    private function scopedFacultyId(User $officer): ?int
    {
        return RoleCache::scopedFacultyId($officer);
    }

    private function ensureFacultyScope(Request $request, ApplicationDocument $document): ?JsonResponse
    {
        $scopedFacultyId = $this->scopedFacultyId($request->user());
        $document->loadMissing('application');

        if ($scopedFacultyId !== null && (int) ($document->application?->faculty_id ?? 0) !== $scopedFacultyId) {
            return response()->json([
                'message' => 'You are not authorized to access documents outside your assigned faculty.',
            ], 403);
        }

        return null;
    }

    private function formatDocument(ApplicationDocument $document): array
    {
        $payload = $document->toArray();
        $payload['type_label'] = $document->typeLabel();
        $payload['status_label'] = $document->statusLabel();
        $payload['formatted_file_size'] = $document->formattedFileSize();

        return $payload;
    }
}
