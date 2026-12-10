<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DentalTreatmentPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'dental_patient_id',
        'title',
        'tooth_number',
        'procedure_type',
        'doctor_name',
        'planned_sessions_count',
        'total_cost',
        'paid_amount',
        'status',
    ];

    protected $casts = [
        'planned_sessions_count' => 'integer',
        'total_cost' => 'float',
        'paid_amount' => 'float',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(DentalPatient::class, 'dental_patient_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(DentalSession::class)->orderBy('session_number')->orderBy('id');
    }
}
