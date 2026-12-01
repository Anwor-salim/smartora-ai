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
        'admin_notes',
        'comments_count',
        'likes_count',
        'views_count',
        'reach_count',
        'saved_count',
        'shares_count',
        'replies_count',
        'exits_count',
        'comments_enabled',
        'is_story_expired',
        'dm_inquiries_count',
        'orders_count',
        'orders_revenue',
        'last_synced_at',
    ];

    protected $casts = [
        'media_urls' => 'array',
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'comments_count' => 'integer',
        'likes_count' => 'integer',
        'views_count' => 'integer',
        'reach_count' => 'integer',
        'saved_count' => 'integer',
        'shares_count' => 'integer',
        'replies_count' => 'integer',
        'exits_count' => 'integer',
        'comments_enabled' => 'boolean',
        'is_story_expired' => 'boolean',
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
