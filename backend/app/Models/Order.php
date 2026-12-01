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
        'catalog_item_id',
        'instagram_post_id',
        'instagram_media_id',
        'conversation_id',
        'order_code',
        'channel',
        'source',
        'customer_phone',
        'customer_name',
        'items_summary',
        'line_items',
        'quantity',
        'variant_choice',
        'delivery_address',
        'payment_method',
        'estimated_total',
        'notes',
        'custom_fields',
        'status',
        'admin_notes',
    ];

    protected $casts = [
        'estimated_total' => 'float',
        'quantity' => 'integer',
        'line_items' => 'array',
        'custom_fields' => 'array',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function instagramPost(): BelongsTo
    {
        return $this->belongsTo(InstagramPost::class);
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
            'ready' => 'جاهز',
            'shipped' => 'قيد التوصيل',
            'completed' => 'تم التسليم',
            'rejected' => 'مرفوض',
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
