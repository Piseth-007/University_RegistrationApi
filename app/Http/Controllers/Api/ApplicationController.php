<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Application\StoreApplicationRequest;
use App\Http\Requests\Application\SubmitApplicationRequest;
use App\Http\Requests\Application\UpdateAcademicBackgroundRequest;
use App\Http\Requests\Application\UpdatePaymentRequest;
use App\Http\Requests\Application\UpdatePersonalInfoRequest;
use App\Http\Requests\Application\UpdateProgramSelectionRequest;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Major;
use App\Services\BakongKhqrService;
use App\Services\NotificationService;
use App\Support\DashboardCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ApplicationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $applications = $request->user()
            ->applications()
            ->with(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents'])
            ->latest('id')
            ->get()
            ->map(fn (Application $application) => $this->formatApplication($application));

        return response()->json([
            'message' => 'Applications retrieved successfully.',
            'data' => $applications,
        ]);
    }

    public function store(StoreApplicationRequest $request): JsonResponse
    {
        $user = $request->user();
        $academicYear = $request->validated('academic_year') ?: Application::defaultAcademicYear();

        $existingDraft = $user->applications()
            ->where('academic_year', $academicYear)
            ->where('status', Application::STATUS_DRAFT)
            ->with(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents', 'examinationAssignment.examination', 'statusHistories.actor:id,name'])
            ->first();

        if ($existingDraft) {
            return response()->json([
                'message' => "You already have an active draft application for the {$academicYear} academic year.",
                'data' => $this->formatApplication($existingDraft, includeTimeline: true),
            ], 409);
        }

        // Find the most recent previous application to copy personal info, academic background & supporting documents
        $copyFromId = $request->validated('copy_from_application_id');
        $sourceApplication = null;
        if ($copyFromId) {
            $sourceApplication = $user->applications()
                ->where('id', $copyFromId)
                ->with(['personalInfo', 'academicBackground', 'documents'])
                ->first();
        }
        if (! $sourceApplication) {
            $sourceApplication = $user->applications()
                ->with(['personalInfo', 'academicBackground', 'documents'])
                ->latest('id')
                ->first();
        }

        $copiedFromPrevious = false;
        $preparedDocuments = [];
        $copiedFilesForCleanup = [];

        // Perform storage I/O outside DB::transaction so R2/disk copies never hold DB locks open
        if ($sourceApplication && $sourceApplication->documents->isNotEmpty()) {
            foreach ($sourceApplication->documents as $sourceDoc) {
                if ($sourceDoc->document_type === ApplicationDocument::TYPE_PAYMENT_RECEIPT) {
                    continue;
                }
                if (in_array($sourceDoc->status, [
                    ApplicationDocument::STATUS_REJECTED,
                    ApplicationDocument::STATUS_NEEDS_REPLACEMENT,
                ], true)) {
                    continue;
                }

                $disk = $sourceDoc->disk ?: (string) config('filesystems.documents_disk', 'local');
                $newPath = $sourceDoc->file_path;
                if ($sourceDoc->file_path && Storage::disk($disk)->exists($sourceDoc->file_path)) {
                    $ext = pathinfo($sourceDoc->file_path, PATHINFO_EXTENSION);
                    $targetPath = "applications/user-{$user->id}/documents/".Str::random(32).($ext ? ".{$ext}" : '');
                    if (Storage::disk($disk)->copy($sourceDoc->file_path, $targetPath)) {
                        $newPath = $targetPath;
                        $copiedFilesForCleanup[] = ['disk' => $disk, 'path' => $targetPath];
                    }
                }

                $preparedDocuments[] = [
                    'document_type' => $sourceDoc->document_type,
                    'original_name' => $sourceDoc->original_name,
                    'file_path' => $newPath,
                    'disk' => $disk,
                    'mime_type' => $sourceDoc->mime_type,
                    'file_size' => $sourceDoc->file_size,
                ];
            }
        }

        try {
            $application = DB::transaction(function () use ($user, $academicYear, $sourceApplication, $preparedDocuments, &$copiedFromPrevious) {
                $application = Application::create([
                    'user_id' => $user->id,
                    'reference_number' => Application::generateReferenceNumber($academicYear),
                    'academic_year' => $academicYear,
                    'status' => Application::STATUS_DRAFT,
                ]);

                if ($sourceApplication?->personalInfo) {
                    $personalData = collect($sourceApplication->personalInfo->toArray())
                        ->except(['id', 'application_id', 'created_at', 'updated_at'])
                        ->all();
                    $personalData['email'] = $personalData['email'] ?: $user->email;
                    $application->personalInfo()->create($personalData);
                    $copiedFromPrevious = true;
                } else {
                    $application->personalInfo()->create([
                        'email' => $user->email,
                    ]);
                }

                if ($sourceApplication?->academicBackground) {
                    $academicData = collect($sourceApplication->academicBackground->toArray())
                        ->except(['id', 'application_id', 'created_at', 'updated_at'])
                        ->all();
                    $application->academicBackground()->create($academicData);
                    $copiedFromPrevious = true;
                }

                foreach ($preparedDocuments as $docData) {
                    $newDoc = $application->documents()->create([
                        ...$docData,
                        'status' => ApplicationDocument::STATUS_PENDING,
                    ]);

                    $newDoc->histories()->create([
                        'action' => 'Document copied from previous application',
                        'previous_status' => null,
                        'new_status' => ApplicationDocument::STATUS_PENDING,
                        'actor_id' => $user->id,
                        'comment' => "Copied from application {$sourceApplication->reference_number}.",
                    ]);

                    $copiedFromPrevious = true;
                }

                $application->statusHistories()->create([
                    'from_status' => null,
                    'to_status' => Application::STATUS_DRAFT,
                    'activity' => 'Application created',
                    'description' => $copiedFromPrevious && $sourceApplication
                        ? "Application draft {$application->reference_number} initialized for the {$academicYear} Academic Year with details copied from {$sourceApplication->reference_number}."
                        : "Application draft {$application->reference_number} initialized for the {$academicYear} Academic Year.",
                    'updated_by' => $user->id,
                ]);

                return $application;
            });
        } catch (\Throwable $e) {
            foreach ($copiedFilesForCleanup as $copied) {
                Storage::disk($copied['disk'])->delete($copied['path']);
            }
            throw $e;
        }

        $application->load(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents', 'examinationAssignment.examination', 'statusHistories.actor:id,name']);

        return response()->json([
            'message' => $copiedFromPrevious
                ? 'New application created with your previous information copied.'
                : 'Application draft created successfully.',
            'copied_from_previous' => $copiedFromPrevious,
            'data' => $this->formatApplication($application, includeTimeline: true),
        ], 201);
    }

    public function current(Request $request): JsonResponse
    {
        $application = $request->user()
            ->applications()
            ->with(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents', 'examinationAssignment.examination', 'statusHistories.actor:id,name'])
            ->latest('id')
            ->first();

        if (! $application) {
            return response()->json([
                'message' => 'No application found for your account yet.',
            ], 404);
        }

        return response()->json([
            'message' => 'Current application retrieved successfully.',
            'data' => $this->formatApplication($application, includeTimeline: true),
        ]);
    }

    public function show(Request $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        $application->load(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents', 'examinationAssignment.examination', 'statusHistories.actor:id,name']);

        return response()->json([
            'message' => 'Application retrieved successfully.',
            'data' => $this->formatApplication($application, includeTimeline: true),
        ]);
    }

    public function updatePersonalInfo(UpdatePersonalInfoRequest $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        if ($locked = $this->ensureEditable($application)) {
            return $locked;
        }

        $data = collect($request->validated())->except('save_as_draft')->all();

        $application->personalInfo()->updateOrCreate(
            ['application_id' => $application->id],
            $data,
        );

        $application->load([
            'faculty',
            'major',
            'personalInfo',
            'academicBackground',
            'documents:id,application_id,document_type,original_name,status,file_size,rejection_reason,created_at',
        ]);

        return response()->json([
            'message' => $request->boolean('save_as_draft')
                ? 'Personal information draft saved successfully.'
                : 'Personal information updated successfully.',
            'data' => $this->formatApplication($application),
        ]);
    }

    public function updateAcademicBackground(UpdateAcademicBackgroundRequest $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        if ($locked = $this->ensureEditable($application)) {
            return $locked;
        }

        $data = collect($request->validated())->except('save_as_draft')->all();

        $application->academicBackground()->updateOrCreate(
            ['application_id' => $application->id],
            $data,
        );

        $application->load([
            'faculty',
            'major',
            'personalInfo',
            'academicBackground',
            'documents:id,application_id,document_type,original_name,status,file_size,rejection_reason,created_at',
        ]);

        return response()->json([
            'message' => $request->boolean('save_as_draft')
                ? 'Academic background draft saved successfully.'
                : 'Academic background updated successfully.',
            'data' => $this->formatApplication($application),
        ]);
    }

    public function updateProgram(UpdateProgramSelectionRequest $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        if ($locked = $this->ensureEditable($application)) {
            return $locked;
        }

        $validated = $request->validated();
        $major = Major::findOrFail($validated['major_id']);

        $duplicateMajor = $request->user()
            ->applications()
            ->where('id', '!=', $application->id)
            ->where('academic_year', $application->academic_year)
            ->where('status', '!=', Application::STATUS_REJECTED)
            ->where('major_id', $major->id)
            ->exists();

        if ($duplicateMajor) {
            return response()->json([
                'message' => 'You have already applied for this major in the current academic year. Please choose a different major.',
            ], 422);
        }
        $availableModes = $major->availableStudyModes();
        $resolvedStudyMode = ! empty($validated['study_mode'])
            ? ($major->findMatchingStudyMode($validated['study_mode']) ?? $validated['study_mode'])
            : ($availableModes[0] ?? 'Morning');

        $application->update([
            'faculty_id' => $validated['faculty_id'],
            'major_id' => $major->id,
            'degree_level' => $validated['degree_level'] ?? $major->degree_level,
            'study_mode' => $resolvedStudyMode,
        ]);

        $application->load(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents']);

        return response()->json([
            'message' => 'Faculty and major selection saved successfully.',
            'data' => $this->formatApplication($application),
        ]);
    }

    public function updatePayment(UpdatePaymentRequest $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        if ($locked = $this->ensureEditable($application)) {
            return $locked;
        }

        $validated = $request->validated();

        $application->update([
            'payment_method' => $validated['payment_method'],
            'payment_reference' => trim($validated['payment_reference']),
            'payment_amount' => $validated['payment_amount'] ?? ($application->payment_amount ?: 15.00),
            'payment_status' => Application::PAYMENT_SUBMITTED,
            'payment_submitted_at' => now(),
        ]);

        $application->load(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents']);

        return response()->json([
            'message' => 'Application fee payment details saved successfully.',
            'data' => $this->formatApplication($application),
        ]);
    }

    public function generateKhqr(
        Request $request,
        Application $application,
        BakongKhqrService $khqrService,
    ): JsonResponse {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        $currency = strtoupper((string) $request->query('currency', BakongKhqrService::CURRENCY_USD));
        // Use dynamic system fee unless the application already has a verified custom amount
        $feeUsd = $application->payment_status === Application::PAYMENT_VERIFIED && $application->payment_amount > 0
            ? (float) $application->payment_amount
            : null;

        $payload = $khqrService->generateIndividualKhqr(
            billNumber: $application->reference_number,
            currency: $currency,
            amountUsd: $feeUsd,
        );

        return response()->json([
            'message' => 'Bakong KHQR generated successfully.',
            'data' => $payload,
        ]);
    }

    public function verifyKhqr(
        Request $request,
        Application $application,
        BakongKhqrService $khqrService,
    ): JsonResponse {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        $validated = $request->validate([
            'md5' => ['required', 'string', 'size:32'],
        ]);

        $result = $khqrService->checkTransactionByMd5($validated['md5']);

        if ($result['paid']) {
            $application->update([
                'payment_method' => 'bakong_khqr',
                'payment_reference' => $result['transaction_hash'] ?: $validated['md5'],
                'payment_amount' => $result['amount'] ?? ($application->payment_amount ?: (float) config('bakong.default_fee_usd', 15.00)),
                'payment_status' => Application::PAYMENT_VERIFIED,
                'payment_submitted_at' => $application->payment_submitted_at ?? now(),
            ]);

            $application->refresh()->load(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents']);
        }

        return response()->json([
            'message' => $result['message'],
            'data' => [
                ...$result,
                'application' => $result['paid'] ? $this->formatApplication($application) : null,
            ],
        ]);
    }

    public function submit(SubmitApplicationRequest $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        if ($locked = $this->ensureEditable($application)) {
            return $locked;
        }

        $application->load(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents']);
        $progress = $application->getStepProgress();

        $missingSections = [];
        if (! $progress['personal_info_completed']) {
            $missingSections['personal_info'] = ['Personal information section is incomplete.'];
        }
        if (! $progress['academic_background_completed']) {
            $missingSections['academic_background'] = ['Academic background section is incomplete.'];
        }
        if (! $progress['program_selection_completed']) {
            $missingSections['program'] = ['Faculty and major selection is incomplete.'];
        }
        if (! $progress['documents_completed']) {
            $missingSections['documents'] = ['All required supporting documents must be uploaded before submitting.'];
        }
        if ($request->boolean('require_payment') && ! $progress['payment_completed']) {
            $missingSections['payment'] = ['Please complete the application fee payment and upload your payment slip.'];
        }

        if (! empty($missingSections)) {
            return response()->json([
                'message' => 'Please complete all required application sections before submitting.',
                'errors' => $missingSections,
            ], 422);
        }

        $previousStatus = $application->status;
        $nextStatus = $previousStatus === Application::STATUS_NEED_CORRECTION
            ? Application::STATUS_RESUBMITTED
            : Application::STATUS_SUBMITTED;

        DB::transaction(function () use ($request, $application, $previousStatus, $nextStatus) {
            $application->update([
                'status' => $nextStatus,
                'declaration_accepted' => true,
                'submitted_at' => now(),
            ]);

            $activity = $nextStatus === Application::STATUS_RESUBMITTED
                ? 'Corrected application resubmitted'
                : 'Application submitted';

            $programName = $application->major?->name
                ? " for {$application->major->name}"
                : '';

            $description = $nextStatus === Application::STATUS_RESUBMITTED
                ? "Corrected application {$application->reference_number} was resubmitted for Admissions Officer verification."
                : "Online application {$application->reference_number} completed and officially submitted{$programName}.";

            $application->statusHistories()->create([
                'from_status' => $previousStatus,
                'to_status' => $nextStatus,
                'activity' => $activity,
                'description' => $description,
                'updated_by' => $request->user()->id,
            ]);
        });

        $application->refresh()->load(['faculty', 'major', 'personalInfo', 'academicBackground', 'documents', 'examinationAssignment.examination', 'statusHistories.actor:id,name']);

        DashboardCache::bump();
        app(NotificationService::class)->notifyApplicationSubmitted(
            $application,
            $nextStatus === Application::STATUS_RESUBMITTED
        );

        return response()->json([
            'message' => $nextStatus === Application::STATUS_RESUBMITTED
                ? 'Application resubmitted successfully.'
                : 'Application submitted successfully.',
            'data' => $this->formatApplication($application, includeTimeline: true),
        ]);
    }

    public function status(Request $request, Application $application): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $application)) {
            return $denied;
        }

        $application->load(['faculty', 'major', 'personalInfo', 'academicBackground', 'statusHistories.actor:id,name']);

        $applicantName = $application->personalInfo?->full_name_english
            ?: $application->user?->name
            ?: $request->user()->name;

        return response()->json([
            'message' => 'Application status retrieved successfully.',
            'data' => [
                'summary' => [
                    'application_id' => $application->id,
                    'reference_number' => $application->reference_number,
                    'applicant_name' => $applicantName,
                    'academic_year' => $application->academic_year,
                    'selected_faculty' => $application->faculty?->name,
                    'selected_major' => $application->major?->name,
                    'submission_date' => $application->submitted_at?->toIso8601String(),
                    'current_status' => $application->status,
                    'status_label' => $application->statusLabel(),
                ],
                'progress' => $application->getStepProgress(),
                'timeline' => $application->buildTimeline(),
                'officer_feedback' => [
                    'has_correction_request' => $application->status === Application::STATUS_NEED_CORRECTION,
                    'feedback_message' => $application->officer_feedback,
                    'correction_reason' => $application->correction_reason,
                    'required_document_or_info' => $application->required_document_or_info,
                    'correction_deadline' => $application->correction_deadline?->toDateString(),
                    'no_feedback_message' => $application->defaultNoFeedbackMessage(),
                ],
                'history_logs' => $application->statusHistories->map(fn ($log) => [
                    'id' => $log->id,
                    'from_status' => $log->from_status,
                    'to_status' => $log->to_status,
                    'activity' => $log->activity,
                    'description' => $log->description,
                    'updated_by' => $log->actor?->name ?? 'University Registration System',
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->values(),
            ],
        ]);
    }

    private function ensureOwner(Request $request, Application $application): ?JsonResponse
    {
        if ((int) $application->user_id !== (int) $request->user()->id) {
            return response()->json([
                'message' => 'You are not authorized to access this application.',
            ], 403);
        }

        return null;
    }

    private function ensureEditable(Application $application): ?JsonResponse
    {
        if (! $application->isEditable()) {
            return response()->json([
                'message' => "This application cannot be edited while its status is '{$application->statusLabel()}'.",
            ], 422);
        }

        return null;
    }

    private function formatApplication(Application $application, bool $includeTimeline = false): array
    {
        $payload = $application->toArray();
        $payload['status_label'] = $application->statusLabel();
        $payload['progress'] = $application->getStepProgress();

        if ($application->relationLoaded('documents')) {
            $receipt = $application->documents
                ->firstWhere('document_type', ApplicationDocument::TYPE_PAYMENT_RECEIPT);
            $payload['payment_receipt'] = $receipt ? [
                'id' => $receipt->id,
                'original_name' => $receipt->original_name,
                'status' => $receipt->status,
                'status_label' => $receipt->statusLabel(),
                'formatted_file_size' => $receipt->formattedFileSize(),
                'rejection_reason' => $receipt->rejection_reason,
                'uploaded_at' => $receipt->uploaded_at ?? $receipt->created_at?->toIso8601String(),
            ] : null;
        }

        if ($includeTimeline) {
            $payload['timeline'] = $application->buildTimeline();
        }

        return $payload;
    }
}
