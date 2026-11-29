<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'conversation_id',
        'order_code',
        'channel',
        'customer_phone',
        'customer_name',
        'items_summary',
        'delivery_address',
        'payment_method',
        'estimated_total',
        'notes',
        'status',
        'admin_notes',
    ];

    protected $casts = [
        'estimated_total' => 'decimal:2',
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
            'new' => 'طلب جديد',
            'processing' => 'قيد التجهيز',
            'shipped' => 'قيد التوصيل',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
            default => $this->status,
        };
    }

    public static function generateCode(int $companyId): string
    {
        $prefix = 'ORD-' . $companyId . '-' . now()->format('md') . '-';
        $count = static::where('company_id', $companyId)
            ->where('order_code', 'like', $prefix . '%')
            ->count();

        $seq = $count + 1;
        while (static::where('order_code', $prefix . str_pad((string) $seq, 2, '0', STR_PAD_LEFT))->exists()) {
            $seq++;
        }

        return $prefix . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
    }
}
