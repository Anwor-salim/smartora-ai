<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstagramPost extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'catalog_item_id',
        'post_type',
        'caption',
        'media_urls',
        'instagram_container_id',
        'instagram_media_id',
        'permalink',
        'status',
        'scheduled_at',
        'published_at',
        'error_message',
        'comments_count',
        'dm_inquiries_count',
        'orders_count',
        'orders_revenue',
    ];

    protected $casts = [
        'media_urls' => 'array',
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
        'comments_count' => 'integer',
        'dm_inquiries_count' => 'integer',
        'orders_count' => 'integer',
        'orders_revenue' => 'float',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function statusLabelArabic(): string
    {
        return match ($this->status) {
            'published' => 'تم النشر',
            'scheduled' => 'مجدول',
            'failed' => 'فشل النشر',
            default => 'مسودة',
        };
    }
}
