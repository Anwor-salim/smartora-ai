<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'conversation_id',
        'lead_code',
        'channel',
        'customer_phone',
        'customer_name',
        'interest',
        'budget',
        'city',
        'notes',
        'status',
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
            'new' => 'جديد',
            'contacted' => 'تم التواصل',
            'qualified' => 'مهتم',
            'won' => 'تم الإغلاق / عميل',
            'lost' => 'ملغي / غير مهتم',
            default => $this->status,
        };
    }

    public static function generateCode(int $companyId): string
    {
        $prefix = 'LD-' . $companyId . '-' . now()->format('md') . '-';
        $count = static::where('company_id', $companyId)
            ->where('lead_code', 'like', $prefix . '%')
            ->count();

        $seq = $count + 1;
        while (static::where('lead_code', $prefix . str_pad((string) $seq, 2, '0', STR_PAD_LEFT))->exists()) {
            $seq++;
        }

        return $prefix . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
    }
}
