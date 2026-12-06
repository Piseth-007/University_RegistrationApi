<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Major extends Model
{
    use HasFactory;

    protected $fillable = [
        'faculty_id',
        'slug',
        'name',
        'degree_level',
        'study_mode',
        'duration',
        'degree_awarded',
        'summary',
        'introduction',
        'learning_objectives',
        'curriculum',
        'admission_requirements',
        'career_opportunities',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'learning_objectives' => 'array',
            'curriculum' => 'array',
            'admission_requirements' => 'array',
            'career_opportunities' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }
}
