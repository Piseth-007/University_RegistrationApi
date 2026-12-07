<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationAcademicBackground extends Model
{
    use HasFactory;

    protected $fillable = [
        'application_id',
        'high_school_name_khmer',
        'high_school_name_english',
        'province_city',
        'district_khan',
        'school_type',
        'graduation_year',
        'examination_status',
        'examination_year',
        'examination_center',
        'candidate_number',
        'total_examination_score',
        'grade_result',
        'highest_education_level',
        'previous_institution',
        'additional_qualifications',
    ];

    protected function casts(): array
    {
        return [
            'total_examination_score' => 'decimal:2',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function isComplete(): bool
    {
        $requiredFields = [
            'high_school_name_english',
            'province_city',
            'school_type',
            'graduation_year',
            'examination_status',
            'highest_education_level',
        ];

        foreach ($requiredFields as $field) {
            if (blank($this->{$field})) {
                return false;
            }
        }

        if ($this->examination_status === 'Passed') {
            foreach (['examination_year', 'grade_result'] as $examField) {
                if (blank($this->{$examField})) {
                    return false;
                }
            }
        }

        return true;
    }
}
