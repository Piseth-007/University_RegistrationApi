<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ApplicationDocument extends Model
{
    use HasFactory;

    public const TYPE_PORTRAIT_PHOTO = 'portrait_photo';
    public const TYPE_NATIONAL_ID = 'national_id';
    public const TYPE_HIGH_SCHOOL_CERTIFICATE = 'high_school_certificate';
    public const TYPE_HIGH_SCHOOL_EXAM_RESULT = 'high_school_exam_result';
    public const TYPE_BIRTH_CERTIFICATE = 'birth_certificate';
    public const TYPE_PAYMENT_RECEIPT = 'payment_receipt';
    public const TYPE_OTHER = 'other';

    public const REQUIRED_TYPES = [
        self::TYPE_PORTRAIT_PHOTO,
        self::TYPE_NATIONAL_ID,
        self::TYPE_HIGH_SCHOOL_CERTIFICATE,
        self::TYPE_HIGH_SCHOOL_EXAM_RESULT,
    ];

    public const STANDARD_TYPES = [
        self::TYPE_PORTRAIT_PHOTO,
        self::TYPE_NATIONAL_ID,
        self::TYPE_HIGH_SCHOOL_CERTIFICATE,
        self::TYPE_HIGH_SCHOOL_EXAM_RESULT,
        self::TYPE_BIRTH_CERTIFICATE,
    ];

    public const SINGLETON_TYPES = [
        self::TYPE_PORTRAIT_PHOTO,
        self::TYPE_NATIONAL_ID,
        self::TYPE_HIGH_SCHOOL_CERTIFICATE,
        self::TYPE_HIGH_SCHOOL_EXAM_RESULT,
        self::TYPE_BIRTH_CERTIFICATE,
        self::TYPE_PAYMENT_RECEIPT,
    ];

    public const ALL_TYPES = [
        self::TYPE_PORTRAIT_PHOTO,
        self::TYPE_NATIONAL_ID,
        self::TYPE_HIGH_SCHOOL_CERTIFICATE,
        self::TYPE_HIGH_SCHOOL_EXAM_RESULT,
        self::TYPE_BIRTH_CERTIFICATE,
        self::TYPE_PAYMENT_RECEIPT,
        self::TYPE_OTHER,
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_NEEDS_REPLACEMENT = 'needs_replacement';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_VERIFIED,
        self::STATUS_REJECTED,
        self::STATUS_NEEDS_REPLACEMENT,
    ];

    public const VERIFICATION_DECISION_STATUSES = [
        self::STATUS_VERIFIED,
        self::STATUS_REJECTED,
        self::STATUS_NEEDS_REPLACEMENT,
    ];

    protected $fillable = [
        'application_id',
        'document_type',
        'original_name',
        'file_path',
        'disk',
        'mime_type',
        'file_size',
        'status',
        'review_note',
        'rejection_reason',
        'verified_by',
        'verified_at',
    ];

    protected $hidden = [
        'file_path',
        'disk',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ApplicationDocumentHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending',
            self::STATUS_VERIFIED => 'Verified',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_NEEDS_REPLACEMENT => 'Needs Replacement',
            default => Str::headline($this->status),
        };
    }

    public function typeLabel(): string
    {
        return self::slotDefinitions()[$this->document_type]['title'] ?? Str::headline($this->document_type);
    }

    public function formattedFileSize(): string
    {
        if ($this->file_size >= 1048576) {
            return round($this->file_size / 1048576, 2).' MB';
        }

        return max(1, (int) round($this->file_size / 1024)).' KB';
    }

    public static function slotDefinitions(): array
    {
        return [
            self::TYPE_PORTRAIT_PHOTO => [
                'document_type' => self::TYPE_PORTRAIT_PHOTO,
                'title' => 'Student Portrait Photo',
                'required' => true,
                'accepted_mimes' => ['jpg', 'jpeg', 'png'],
                'max_size_kb' => 2048,
            ],
            self::TYPE_NATIONAL_ID => [
                'document_type' => self::TYPE_NATIONAL_ID,
                'title' => 'National ID Card',
                'required' => true,
                'accepted_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
                'max_size_kb' => 5120,
            ],
            self::TYPE_HIGH_SCHOOL_CERTIFICATE => [
                'document_type' => self::TYPE_HIGH_SCHOOL_CERTIFICATE,
                'title' => 'High School Certificate',
                'required' => true,
                'accepted_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
                'max_size_kb' => 5120,
            ],
            self::TYPE_HIGH_SCHOOL_EXAM_RESULT => [
                'document_type' => self::TYPE_HIGH_SCHOOL_EXAM_RESULT,
                'title' => 'High School Examination Result',
                'required' => true,
                'accepted_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
                'max_size_kb' => 5120,
            ],
            self::TYPE_BIRTH_CERTIFICATE => [
                'document_type' => self::TYPE_BIRTH_CERTIFICATE,
                'title' => 'Birth Certificate',
                'required' => false,
                'accepted_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
                'max_size_kb' => 5120,
            ],
            self::TYPE_PAYMENT_RECEIPT => [
                'document_type' => self::TYPE_PAYMENT_RECEIPT,
                'title' => 'Application Fee Payment Slip',
                'required' => false,
                'accepted_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
                'max_size_kb' => 5120,
            ],
            self::TYPE_OTHER => [
                'document_type' => self::TYPE_OTHER,
                'title' => 'Other Supporting Documents',
                'required' => false,
                'accepted_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
                'max_size_kb' => 5120,
            ],
        ];
    }
}
