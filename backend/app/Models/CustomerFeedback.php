<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerFeedback extends Model
{
    use HasFactory;

    protected $table = 'customer_feedbacks';

    protected $fillable = [
        'company_id',
        'conversation_id',
        'customer_name',
        'customer_phone',
        'channel',
        'reference_type',
        'reference_id',
        'reference_code',
        'rating',
        'comment',
        'status',
        'google_review_sent',
        'requested_at',
        'submitted_at',
    ];

    protected $casts = [
        'rating' => 'integer',
        'google_review_sent' => 'boolean',
        'requested_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function statusLabelArabic(): string
    {
        return match ($this->status) {
            'submitted' => 'تم التقييم',
            'alerted' => 'تنبيه تقييم منخفض',
            default => 'بانتظار الرد',
        };
    }
}
