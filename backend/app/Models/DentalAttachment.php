<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DentalAttachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'dental_patient_id',
        'dental_session_id',
        'title',
        'category',
        'file_path',
        'mime_type',
        'file_size',
    ];

    protected $casts = [
        'file_size' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(DentalPatient::class, 'dental_patient_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(DentalSession::class, 'dental_session_id');
    }
}
