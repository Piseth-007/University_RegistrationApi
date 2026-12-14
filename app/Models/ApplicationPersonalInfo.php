<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationPersonalInfo extends Model
{
    use HasFactory;

    protected $fillable = [
        'application_id',
        'full_name_khmer',
        'full_name_english',
        'gender',
        'date_of_birth',
        'nationality',
        'place_of_birth',
        'email',
        'phone',
        'current_address',
        'province_city',
        'district_khan',
        'commune_sangkat',
        'village',
        'siblings_total',
        'birth_order',
        'siblings_male',
        'siblings_female',
        'father_name_khmer',
        'father_full_name',
        'father_status',
        'father_date_of_birth',
        'father_nationality',
        'father_ethnicity',
        'father_occupation',
        'mother_name_khmer',
        'mother_full_name',
        'mother_status',
        'mother_date_of_birth',
        'mother_nationality',
        'mother_ethnicity',
        'mother_occupation',
        'emergency_contact_phone',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'father_date_of_birth' => 'date:Y-m-d',
            'mother_date_of_birth' => 'date:Y-m-d',
            'siblings_total' => 'integer',
            'birth_order' => 'integer',
            'siblings_male' => 'integer',
            'siblings_female' => 'integer',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function isComplete(): bool
    {
        $requiredFields = [
            'full_name_khmer',
            'full_name_english',
            'gender',
            'date_of_birth',
            'nationality',
            'place_of_birth',
            'email',
            'phone',
            'current_address',
            'province_city',
            'district_khan',
            'emergency_contact_phone',
        ];

        foreach ($requiredFields as $field) {
            if (blank($this->{$field})) {
                return false;
            }
        }

        return true;
    }
}
