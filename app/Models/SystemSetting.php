<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function defaults(): array
    {
        return [
            'active_academic_year' => Application::defaultAcademicYear(),
            'intake_name' => 'First Intake',
            'applications_open' => true,
            'application_open_date' => null,
            'application_deadline' => null,
            'results_publicly_visible' => true,
            'maintenance_mode' => false,
        ];
    }

    public static function allMerged(): array
    {
        $defaults = static::defaults();
        $stored = static::query()->pluck('value', 'key')->all();

        foreach ($stored as $key => $wrapped) {
            if (array_key_exists($key, $defaults)) {
                $defaults[$key] = is_array($wrapped) && array_key_exists('val', $wrapped)
                    ? $wrapped['val']
                    : $wrapped;
            }
        }

        return $defaults;
    }
}
