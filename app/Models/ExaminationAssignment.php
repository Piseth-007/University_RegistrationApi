<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ExaminationAssignment extends Model
{
    use HasFactory;

    public const ATTENDANCE_ASSIGNED = 'assigned';
    public const ATTENDANCE_PRESENT = 'present';
    public const ATTENDANCE_ABSENT = 'absent';

    public const ATTENDANCE_STATUSES = [
        self::ATTENDANCE_ASSIGNED,
        self::ATTENDANCE_PRESENT,
        self::ATTENDANCE_ABSENT,
    ];

    public const RESULT_PENDING = 'pending';
    public const RESULT_ACCEPTED = 'accepted';
    public const RESULT_NOT_ACCEPTED = 'not_accepted';

    public const RESULT_STATUSES = [
        self::RESULT_PENDING,
        self::RESULT_ACCEPTED,
        self::RESULT_NOT_ACCEPTED,
    ];

    protected $fillable = [
        'examination_id',
        'application_id',
        'seat_number',
        'room_number',
        'attendance_status',
        'scores',
        'total_score',
        'max_total_score',
        'percentage',
        'overall_grade',
        'result_status',
        'remarks',
        'graded_by',
        'graded_at',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'scores' => 'array',
            'total_score' => 'float',
            'max_total_score' => 'float',
            'percentage' => 'float',
            'graded_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function resultStatusLabel(): string
    {
        return match ($this->result_status) {
            self::RESULT_ACCEPTED => 'Accepted',
            self::RESULT_NOT_ACCEPTED => 'Not Accepted',
            self::RESULT_PENDING => 'Pending',
            default => Str::headline($this->result_status),
        };
    }

    public static function gradeForPercentage(float $percentage): string
    {
        return match (true) {
            $percentage >= 90 => 'A',
            $percentage >= 85 => 'A-',
            $percentage >= 80 => 'B+',
            $percentage >= 75 => 'B',
            $percentage >= 70 => 'B-',
            $percentage >= 65 => 'C+',
            $percentage >= 60 => 'C',
            $percentage >= 55 => 'C-',
            $percentage >= 50 => 'D+',
            $percentage >= 45 => 'D',
            default => 'F',
        };
    }
}
