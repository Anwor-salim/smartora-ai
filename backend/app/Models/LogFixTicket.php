<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogFixTicket extends Model
{
    use HasFactory;

    public const STATUS_ANALYZING = 'analyzing';
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';
    public const STATUS_FIXING = 'fixing';
    public const STATUS_PR_OPEN = 'pr_open';
    public const STATUS_FIXED = 'fixed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'log_fingerprint',
        'log_file',
        'log_level',
        'log_timestamp',
        'log_message',
        'log_context',
        'status',
        'severity',
        'needs_code_fix',
        'analysis_summary',
        'root_cause',
        'proposed_plan',
        'affected_files',
        'admin_note',
        'fix_mode',
        'fix_summary',
        'git_branch',
        'git_commit',
        'git_diff',
        'pr_url',
        'pr_number',
        'verification_output',
        'agent_logs',
        'error_message',
        'created_by',
        'approved_by',
        'analyzed_at',
        'approved_at',
        'completed_at',
    ];

    protected $casts = [
        'needs_code_fix' => 'boolean',
        'affected_files' => 'array',
        'pr_number' => 'integer',
        'analyzed_at' => 'datetime',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
