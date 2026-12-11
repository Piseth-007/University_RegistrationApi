<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Document\VerifyDocumentRequest;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminDocumentVerificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ApplicationDocument::query()
            ->whereHas('application', fn ($q) => $q->where('status', '!=', Application::STATUS_DRAFT))
            ->with([
                'application:id,user_id,reference_number,academic_year,status,faculty_id,major_id',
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

        if ($facultyParam = $request->query('faculty_id')) {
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
            $like = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(original_name) LIKE ?', [$like])
                    ->orWhereHas('application', function ($aq) use ($like) {
                        $aq->whereRaw('LOWER(reference_number) LIKE ?', [$like])
                            ->orWhereHas('user', function ($uq) use ($like) {
                                $uq->whereRaw('LOWER(name) LIKE ?', [$like])
                                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                            })
                            ->orWhereHas('personalInfo', function ($pq) use ($like) {
                                $pq->whereRaw('LOWER(full_name_english) LIKE ?', [$like]);
                            });
                    });
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        $statusCounts = ApplicationDocument::query()
            ->whereHas('application', fn ($q) => $q->where('status', '!=', Application::STATUS_DRAFT))
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $summary = [
            'total' => (int) $statusCounts->sum(),
            'pending' => (int) ($statusCounts[ApplicationDocument::STATUS_PENDING] ?? 0),
            'verified' => (int) ($statusCounts[ApplicationDocument::STATUS_VERIFIED] ?? 0),
            'rejected' => (int) ($statusCounts[ApplicationDocument::STATUS_REJECTED] ?? 0),
            'needs_replacement' => (int) ($statusCounts[ApplicationDocument::STATUS_NEEDS_REPLACEMENT] ?? 0),
        ];

        $items = collect($paginator->items())
            ->map(fn (ApplicationDocument $doc) => $this->formatDocument($doc))
            ->values();

        return response()->json([
            'message' => 'Documents retrieved successfully.',
            'summary' => $summary,
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(ApplicationDocument $document): JsonResponse
    {
        $document->load([
            'application:id,user_id,reference_number,academic_year,status,faculty_id,major_id',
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

    public function download(ApplicationDocument $document): StreamedResponse|JsonResponse
    {
        if (! Storage::disk($document->disk)->exists($document->file_path)) {
            return response()->json([
                'message' => 'The document file could not be found in storage.',
            ], 404);
        }

        return Storage::disk($document->disk)->download($document->file_path, $document->original_name);
    }

    public function verify(VerifyDocumentRequest $request, ApplicationDocument $document): JsonResponse
    {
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
            'application:id,user_id,reference_number,academic_year,status,faculty_id,major_id',
            'application.user:id,name,email',
            'application.personalInfo:id,application_id,full_name_english,full_name_khmer',
            'application.faculty:id,name,slug',
            'application.major:id,name,slug',
            'verifier:id,name',
            'histories.actor:id,name',
        ]);

        app(NotificationService::class)->notifyDocumentVerified($document);

        return response()->json([
            'message' => 'Document verification updated successfully.',
            'data' => $this->formatDocument($document),
        ]);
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
