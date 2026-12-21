<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BufferCommentLog extends Model
{
    use HasFactory;

    public const STATUS_REPLIED = 'replied';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'company_id',
        'engagement_id',
        'channel_id',
        'channel_service',
        'post_id',
        'author_username',
        'comment_text',
        'reply_text',
        'status',
        'error_message',
        'conversation_id',
        'replied_at',
    ];

    protected $casts = [
        'replied_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
