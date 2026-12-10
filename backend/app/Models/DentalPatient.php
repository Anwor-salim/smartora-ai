<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DentalPatient extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'name',
        'phone',
        'gender',
        'age',
        'medical_alerts',
        'notes',
    ];

    protected $casts = [
        'age' => 'integer',
        'medical_alerts' => 'array',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function treatmentPlans(): HasMany
    {
        return $this->hasMany(DentalTreatmentPlan::class)->orderByDesc('id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(DentalSession::class)->orderByDesc('session_date')->orderByDesc('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(DentalAttachment::class)->orderByDesc('id');
    }
}
