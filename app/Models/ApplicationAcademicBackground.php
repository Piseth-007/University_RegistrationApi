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
        'high_school_graduation_year',
        'high_school_province_city',
        'secondary_school_name',
        'secondary_school_graduation_year',
        'secondary_school_province_city',
        'primary_school_name',
        'primary_school_graduation_year',
        'primary_school_province_city',
        'bacll_grade',
        'bacll_year',
        'examination_place',
        'examination_date',
        'certificate_number',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function isComplete(): bool
    {
        $requiredFields = [
            'high_school_name_khmer',
            'high_school_graduation_year',
            'high_school_province_city',
            'bacll_grade',
            'bacll_year',
            'examination_place',
        ];

        foreach ($requiredFields as $field) {
            if (blank($this->{$field})) {
                return false;
            }
        }

        return true;
    }
}
