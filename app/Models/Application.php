<?php

namespace App\Models;

use App\Services\SequenceService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Application extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_NEED_CORRECTION = 'need_correction';
    public const STATUS_RESUBMITTED = 'resubmitted';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_NEED_CORRECTION,
        self::STATUS_RESUBMITTED,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    public const EDITABLE_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_NEED_CORRECTION,
    ];

    public const PAYMENT_UNPAID = 'unpaid';
    public const PAYMENT_SUBMITTED = 'submitted';
    public const PAYMENT_VERIFIED = 'verified';
    public const PAYMENT_REJECTED = 'rejected';

    protected $fillable = [
        'user_id',
        'reference_number',
        'exam_code',
        'academic_year',
        'status',
        'faculty_id',
        'major_id',
        'degree_level',
        'study_mode',
        'payment_method',
        'payment_reference',
        'payment_amount',
        'payment_status',
        'payment_submitted_at',
        'declaration_accepted',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'decided_at',
        'officer_feedback',
        'correction_reason',
        'required_document_or_info',
        'correction_deadline',
    ];

    protected function casts(): array
    {
        return [
            'declaration_accepted' => 'boolean',
            'payment_amount' => 'float',
            'payment_submitted_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'decided_at' => 'datetime',
            'correction_deadline' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function major(): BelongsTo
    {
        return $this->belongsTo(Major::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function personalInfo(): HasOne
    {
        return $this->hasOne(ApplicationPersonalInfo::class);
    }

    public function academicBackground(): HasOne
    {
        return $this->hasOne(ApplicationAcademicBackground::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class)->orderBy('id');
    }

    public function examinationAssignment(): HasOne
    {
        return $this->hasOne(ExaminationAssignment::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE_STATUSES, true);
    }

    public function isProgramSelected(): bool
    {
        return $this->faculty_id !== null && $this->major_id !== null;
    }

    public function uploadedRequiredDocumentTypesCount(?EloquentCollection $documents = null): int
    {
        $documents ??= $this->resolveDocumentsForProgress();

        return $documents
            ->whereIn('document_type', ApplicationDocument::REQUIRED_TYPES)
            ->whereNotIn('status', [
                ApplicationDocument::STATUS_REJECTED,
                ApplicationDocument::STATUS_NEEDS_REPLACEMENT,
            ])
            ->pluck('document_type')
            ->unique()
            ->count();
    }

    public function areRequiredDocumentsUploaded(): bool
    {
        return $this->uploadedRequiredDocumentTypesCount() >= count(ApplicationDocument::REQUIRED_TYPES);
    }

    public function hasValidPaymentReceipt(?EloquentCollection $documents = null): bool
    {
        $documents ??= $this->resolveDocumentsForProgress();

        return $documents
            ->where('document_type', ApplicationDocument::TYPE_PAYMENT_RECEIPT)
            ->whereNotIn('status', [
                ApplicationDocument::STATUS_REJECTED,
                ApplicationDocument::STATUS_NEEDS_REPLACEMENT,
            ])
            ->isNotEmpty();
    }

    public function isPaymentCompleted(?bool $hasValidReceipt = null): bool
    {
        return ! blank($this->payment_method)
            && ! blank($this->payment_reference)
            && $this->payment_status !== self::PAYMENT_REJECTED
            && ($hasValidReceipt ?? $this->hasValidPaymentReceipt());
    }

    public function getStepProgress(): array
    {
        $documents = $this->resolveDocumentsForProgress();
        $personalComplete = $this->personalInfo?->isComplete() ?? false;
        $academicComplete = $this->academicBackground?->isComplete() ?? false;
        $programComplete = $this->isProgramSelected();
        $requiredDocsTotal = count(ApplicationDocument::REQUIRED_TYPES);
        $uploadedRequiredDocs = $this->uploadedRequiredDocumentTypesCount($documents);
        $documentsComplete = $uploadedRequiredDocs >= $requiredDocsTotal;
        $hasValidReceipt = $this->hasValidPaymentReceipt($documents);
        $paymentComplete = $this->isPaymentCompleted($hasValidReceipt);
        $submitted = $this->status !== self::STATUS_DRAFT;

        $completedSteps = (int) $personalComplete
            + (int) $academicComplete
            + (int) $programComplete
            + (int) $documentsComplete
            + (int) $submitted;

        return [
            'personal_info_completed' => $personalComplete,
            'academic_background_completed' => $academicComplete,
            'program_selection_completed' => $programComplete,
            'documents_completed' => $documentsComplete,
            'payment_completed' => $paymentComplete,
            'payment_receipt_uploaded' => $hasValidReceipt,
            'uploaded_required_documents_count' => $uploadedRequiredDocs,
            'required_documents_count' => $requiredDocsTotal,
            'submitted' => $submitted,
            'ready_to_submit' => $personalComplete && $academicComplete && $programComplete && $documentsComplete,
            'completed_steps' => $completedSteps,
            'total_steps' => 5,
            'completion_percentage' => (int) round(($completedSteps / 5) * 100),
        ];
    }

    private function resolveDocumentsForProgress(): EloquentCollection
    {
        if ($this->relationLoaded('documents')) {
            return $this->documents;
        }

        $documents = $this->documents()
            ->select(['id', 'application_id', 'document_type', 'status'])
            ->get();

        $this->setRelation('documents', $documents);

        return $documents;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_SUBMITTED => 'Submitted',
            self::STATUS_UNDER_REVIEW => 'Under Review',
            self::STATUS_NEED_CORRECTION => 'Need Correction',
            self::STATUS_RESUBMITTED => 'Resubmitted',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_REJECTED => 'Rejected',
            default => Str::headline($this->status),
        };
    }

    public function buildTimeline(): array
    {
        $status = $this->status;

        return [
            [
                'step_number' => 1,
                'key' => 'draft',
                'title' => 'Draft',
                'description' => 'Student creates an account and completes the application form.',
                'state' => $status === self::STATUS_DRAFT ? 'in_progress' : 'completed',
                'date' => $this->created_at?->toIso8601String(),
            ],
            [
                'step_number' => 2,
                'key' => 'submitted',
                'title' => 'Submitted',
                'description' => 'Student submits the application successfully.',
                'state' => match ($status) {
                    self::STATUS_DRAFT => 'pending',
                    self::STATUS_SUBMITTED => 'in_progress',
                    default => 'completed',
                },
                'date' => $this->submitted_at?->toIso8601String(),
            ],
            [
                'step_number' => 3,
                'key' => 'under_review',
                'title' => 'Under Review',
                'description' => "Admission Officer checks the applicant's information and documents.",
                'state' => match ($status) {
                    self::STATUS_DRAFT, self::STATUS_SUBMITTED => 'pending',
                    self::STATUS_UNDER_REVIEW, self::STATUS_RESUBMITTED => 'in_progress',
                    default => 'completed',
                },
                'date' => $this->reviewed_at?->toIso8601String(),
            ],
            [
                'step_number' => 4,
                'key' => 'need_correction',
                'title' => 'Need Correction',
                'description' => 'Admission Officer requests corrections if information or documents are incomplete.',
                'state' => match ($status) {
                    self::STATUS_NEED_CORRECTION => 'need_correction',
                    self::STATUS_RESUBMITTED => 'completed',
                    default => 'conditional',
                },
                'date' => $this->correction_deadline?->toDateString(),
            ],
            [
                'step_number' => 5,
                'key' => 'decision',
                'title' => 'Approved / Rejected',
                'description' => 'Final admission decision confirmed by the Office of Admissions.',
                'state' => match ($status) {
                    self::STATUS_APPROVED => 'approved',
                    self::STATUS_REJECTED => 'rejected',
                    default => 'pending',
                },
                'date' => $this->decided_at?->toIso8601String(),
            ],
        ];
    }

    public function defaultNoFeedbackMessage(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Your application is currently saved as a draft. Please complete all required sections and submit your application to begin official review.',
            self::STATUS_SUBMITTED => 'Your application has been submitted and is waiting in queue for an Admission Officer. No additional action is required at this time.',
            self::STATUS_UNDER_REVIEW => 'Your application is currently being reviewed. No additional action is required.',
            self::STATUS_NEED_CORRECTION => 'Please review the Admission Officer feedback and update your application before the correction deadline.',
            self::STATUS_RESUBMITTED => 'Your corrected application has been received and is currently being reviewed. No additional action is required.',
            self::STATUS_APPROVED => 'Your application has been officially approved by the Office of Admissions. Your dossier is locked and no further edits are required.',
            self::STATUS_REJECTED => 'Your application review has concluded and was not approved for this intake. Please contact the Admission Office if you have questions regarding eligibility.',
            default => 'No additional feedback at this time.',
        };
    }

    public static function generateReferenceNumber(?string $academicYear = null): string
    {
        $yearPrefix = $academicYear ? substr(preg_replace('/\D/', '', $academicYear) ?: (string) now()->year, 0, 4) : (string) now()->year;
        $prefix = "APP-{$yearPrefix}-";
        $sequence = app(SequenceService::class);

        $seedResolver = static function () use ($prefix): int {
            $latest = static::query()
                ->where('reference_number', 'like', "{$prefix}%")
                ->orderByDesc('reference_number')
                ->value('reference_number');

            if ($latest && preg_match('/(\d+)$/', $latest, $matches)) {
                return (int) $matches[1];
            }

            return 0;
        };

        $nextNumber = $sequence->next("app_ref:{$yearPrefix}", $seedResolver);
        $candidate = sprintf('%s%05d', $prefix, $nextNumber);

        while (static::query()->where('reference_number', $candidate)->exists()) {
            $nextNumber = $sequence->next("app_ref:{$yearPrefix}", $seedResolver);
            $candidate = sprintf('%s%05d', $prefix, $nextNumber);
        }

        return $candidate;
    }

    public static function defaultAcademicYear(): string
    {
        $year = (int) now()->year;

        return sprintf('%d-%d', $year, $year + 1);
    }

    public static function generateExamCode(?string $academicYear = null): string
    {
        $yearPrefix = $academicYear
            ? substr(preg_replace('/\D/', '', $academicYear) ?: (string) now()->year, 0, 4)
            : (string) now()->year;
        $prefix = "EX-{$yearPrefix}-";
        $sequence = app(SequenceService::class);

        $seedResolver = static function () use ($prefix): int {
            $latest = static::query()
                ->where('exam_code', 'like', "{$prefix}%")
                ->orderByDesc('exam_code')
                ->value('exam_code');

            if ($latest && preg_match('/(\d+)$/', $latest, $matches)) {
                return (int) $matches[1];
            }

            return 0;
        };

        $nextNumber = $sequence->next("exam_code:{$yearPrefix}", $seedResolver);
        $candidate = sprintf('%s%05d', $prefix, $nextNumber);

        while (static::query()->where('exam_code', $candidate)->exists()) {
            $nextNumber = $sequence->next("exam_code:{$yearPrefix}", $seedResolver);
            $candidate = sprintf('%s%05d', $prefix, $nextNumber);
        }

        return $candidate;
    }
}
