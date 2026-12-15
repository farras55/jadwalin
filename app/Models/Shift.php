<?php

namespace App\Models;

use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use Auditable, HasFactory;

    protected $fillable = [
        'company_id',
        'department_id',
        'template_id',
        'title',
        'start_time',
        'end_time',
        'quota',
        'is_open_shift',
        'is_global_broadcast',
        'requires_approval',
        'is_holiday',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'quota' => 'integer',
            'is_open_shift' => 'boolean',
            'is_global_broadcast' => 'boolean',
            'requires_approval' => 'boolean',
            'is_holiday' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ShiftTemplate::class, 'template_id');
    }

    public function shiftAssignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    public function openShiftClaims(): HasMany
    {
        return $this->hasMany(OpenShiftClaim::class);
    }

    /**
     * Cek apakah waktu selesai shift sudah terlewat.
     */
    public function hasEnded(?string $timezone = null): bool
    {
        $tz = $timezone ?? $this->company?->timezone ?? config('app.timezone', 'Asia/Jakarta');
        $rawEndTime = $this->getRawOriginal('end_time');
        $endTime = $rawEndTime
            ? Carbon::parse($rawEndTime, $tz)
            : $this->end_time->copy()->setTimezone($tz);

        return $endTime->lte(Carbon::now($tz));
    }
}
