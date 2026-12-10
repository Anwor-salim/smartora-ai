<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DentalSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'dental_treatment_plan_id',
        'dental_patient_id',
        'appointment_id',
        'session_number',
        'title',
        'doctor_name',
        'session_date',
        'notes',
        'post_care_instructions',
        'paid_in_session',
        'status',
        'next_session_date',
        'next_session_time',
    ];

    protected $casts = [
        'session_number' => 'integer',
        'session_date' => 'date',
        'next_session_date' => 'date',
        'paid_in_session' => 'float',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(DentalTreatmentPlan::class, 'dental_treatment_plan_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(DentalPatient::class, 'dental_patient_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(DentalAttachment::class)->orderByDesc('id');
    }
}
