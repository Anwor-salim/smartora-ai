<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialPost extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'company_id',
        'catalog_item_id',
        'created_by',
        'provider',
        'channel_id',
        'channel_name',
        'channel_service',
        'post_type',
        'text',
        'media_urls',
        'metadata',
        'scheduling_mode',
        'scheduled_at',
        'status',
        'buffer_post_id',
        'buffer_due_at',
        'error_message',
        'raw_response',
        'published_at',
    ];

    protected $casts = [
        'media_urls' => 'array',
        'metadata' => 'array',
        'raw_response' => 'array',
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
