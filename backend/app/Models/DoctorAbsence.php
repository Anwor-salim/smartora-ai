<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorAbsence extends Model
{
    use HasFactory;

    public const ACTIVE_STATUSES = ['active', 'acknowledged'];

    protected $fillable = [
        'company_id',
        'user_id',
        'doctor_id',
        'doctor_name',
        'absence_date',
        'shift',
        'shift_label',
        'shift_start_time',
        'reason',
        'affected_appointments_count',
        'status',
        'submitted_at',
        'acknowledged_at',
        'cancelled_at',
        'cancelled_by',
        'patients_notified_at',
    ];

    protected $casts = [
        'absence_date' => 'date:Y-m-d',
        'affected_appointments_count' => 'integer',
        'submitted_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'patients_notified_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function statusLabelArabic(): string
    {
        return match ($this->status) {
            'acknowledged' => 'تم الاطلاع من الإدارة',
            'cancelled' => 'ملغي من الإدارة',
            default => 'بانتظار مراجعة الإدارة',
        };
    }
}
