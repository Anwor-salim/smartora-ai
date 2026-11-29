<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Complaint extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'conversation_id',
        'ticket_code',
        'channel',
        'customer_phone',
        'customer_name',
        'subject',
        'details',
        'custom_fields',
        'priority',
        'status',
        'resolution_note',
        'resolved_at',
    ];

    protected $casts = [
        'custom_fields' => 'array',
        'resolved_at' => 'datetime',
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
            'open' => 'مفتوحة',
            'in_progress' => 'قيد المعالجة',
            'resolved' => 'تم الحل',
            'closed' => 'مغلقة',
            default => $this->status,
        };
    }

    public function priorityLabelArabic(): string
    {
        return $this->priority === 'urgent' ? 'عاجل' : 'عادي';
    }

    public static function generateCode(int $companyId): string
    {
        $prefix = 'TKT-' . $companyId . '-' . now()->format('md') . '-';
        $count = static::where('company_id', $companyId)
            ->where('ticket_code', 'like', $prefix . '%')
            ->count();

        $seq = $count + 1;
        while (static::where('ticket_code', $prefix . str_pad((string) $seq, 2, '0', STR_PAD_LEFT))->exists()) {
            $seq++;
        }

        return $prefix . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
    }
}
