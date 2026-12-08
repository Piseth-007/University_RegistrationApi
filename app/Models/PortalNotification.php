<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PortalNotification extends Model
{
    use HasFactory;

    public const CATEGORY_ADMISSION = 'admission';
    public const CATEGORY_DOCUMENTS = 'documents';
    public const CATEGORY_EXAMINATION = 'examination';
    public const CATEGORY_RESULTS = 'results';
    public const CATEGORY_ANNOUNCEMENT = 'announcement';

    public const CATEGORIES = [
        self::CATEGORY_ADMISSION,
        self::CATEGORY_DOCUMENTS,
        self::CATEGORY_EXAMINATION,
        self::CATEGORY_RESULTS,
        self::CATEGORY_ANNOUNCEMENT,
    ];

    protected $fillable = [
        'user_id',
        'application_id',
        'category',
        'title',
        'short_description',
        'full_message',
        'sender_office',
        'action_label',
        'action_route',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function categoryLabel(): string
    {
        return match ($this->category) {
            self::CATEGORY_ADMISSION => 'Admission',
            self::CATEGORY_DOCUMENTS => 'Documents',
            self::CATEGORY_EXAMINATION => 'Examination',
            self::CATEGORY_RESULTS => 'Results',
            self::CATEGORY_ANNOUNCEMENT => 'University Announcements',
            default => Str::headline($this->category),
        };
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
