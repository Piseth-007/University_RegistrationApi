<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Major extends Model
{
    use HasFactory;

    public const STUDY_MODE_OPTIONS = [
        'Morning',
        'Evening',
        'Night',
    ];

    protected $fillable = [
        'faculty_id',
        'slug',
        'name',
        'degree_level',
        'study_modes',
        'admission_requirements',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'study_modes' => 'array',
            'admission_requirements' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Major $major): void {
            $modes = self::normalizeStudyModes($major->study_modes);
            $major->study_modes = $modes !== [] ? $modes : ['Morning'];
        });
    }

    /**
     * Normalize an array of study mode strings into a unique, trimmed list.
     *
     * @param  array<int, mixed>|null  $modes
     * @return array<int, string>
     */
    public static function normalizeStudyModes(?array $modes): array
    {
        $normalized = [];

        foreach ($modes ?? [] as $mode) {
            $value = trim((string) $mode);
            if ($value !== '' && ! in_array($value, $normalized, true)) {
                $normalized[] = $value;
            }
        }

        return $normalized;
    }

    /**
     * Return all study modes assigned to this major.
     *
     * @return array<int, string>
     */
    public function availableStudyModes(): array
    {
        return self::normalizeStudyModes($this->study_modes);
    }

    /**
     * Find a matching assigned study mode (case-insensitive) for this major.
     */
    public function findMatchingStudyMode(?string $requestedMode): ?string
    {
        $needle = trim((string) $requestedMode);
        if ($needle === '') {
            return null;
        }

        foreach ($this->availableStudyModes() as $assignedMode) {
            if (strcasecmp($assignedMode, $needle) === 0) {
                return $assignedMode;
            }
        }

        return null;
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }
}
