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
        'national_id_or_passport',
        'email',
        'phone',
        'current_address',
        'province_city',
        'district_khan',
        'commune_sangkat',
        'village',
        'father_full_name',
        'father_occupation',
        'mother_full_name',
        'mother_occupation',
        'emergency_contact_name',
        'emergency_contact_phone',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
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
            'national_id_or_passport',
            'email',
            'phone',
            'current_address',
            'province_city',
            'district_khan',
            'emergency_contact_name',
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
