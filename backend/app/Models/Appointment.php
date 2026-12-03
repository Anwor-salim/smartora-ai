<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appointment extends Model
{
    use HasFactory;

    public const ACTIVE_STATUSES = ['pending', 'approved'];

    protected $fillable = [
        'company_id',
        'conversation_id',
        'booking_code',
        'channel',
        'customer_phone',
        'doctor_name',
        'stadium_name',
        'clinic_specialty',
        'shift',
        'customer_name',
        'appointment_date',
        'appointment_time',
        'duration_hours',
        'is_recurring',
        'recurring_group_id',
        'renewal_reminder_sent_at',
        'queue_number',
        'form_data',
        'deposit_required',
        'deposit_type',
        'deposit_amount',
        'deposit_currency',
        'deposit_status',
        'entry_fee_amount',
        'entry_paid_amount',
        'entry_payment_status',
        'entry_paid_at',
        'entry_voucher_number',
        'deposit_reference',
        'deposit_receipt_path',
        'deposit_receipt_mime',
        'deposit_submitted_at',
        'status',
        'rejection_reason',
        'sheet_row_number',
        'sheet_synced_at',
        'customer_notified_at',
        'notified_status',
        'reminder_24h_sent_at',
        'reminder_2h_sent_at',
        'approved_at',
        'rejected_at',
        'cancelled_at',
        'completed_at',
    ];

    protected $casts = [
        'appointment_date' => 'date',
        'form_data' => 'array',
        'is_recurring' => 'boolean',
        'deposit_required' => 'boolean',
        'deposit_amount' => 'float',
        'deposit_submitted_at' => 'datetime',
        'renewal_reminder_sent_at' => 'datetime',
        'sheet_synced_at' => 'datetime',
        'customer_notified_at' => 'datetime',
        'reminder_24h_sent_at' => 'datetime',
        'reminder_2h_sent_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'completed_at' => 'datetime',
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
            'approved' => 'مؤكد',
            'rejected' => 'مرفوض',
            'cancelled' => 'ملغي',
            'completed' => 'مكتمل',
            default => 'قيد المراجعة',
        };
    }

    public function shiftLabelArabic(): ?string
    {
        return match ($this->shift) {
            'morning' => 'الفترة الصباحية',
            'evening' => 'الفترة المسائية',
            default => null,
        };
    }

    public function depositStatusLabelArabic(): string
    {
        if (!$this->deposit_required) {
            return 'بدون عربون';
        }

        return match ($this->deposit_status) {
            'submitted' => 'بانتظار مراجعة الإيصال',
            'verified' => 'تم تأكيد العربون',
            'rejected' => 'العربون مرفوض',
            'pending' => 'بانتظار العربون',
            default => 'بدون عربون',
        };
    }

    public function receiptSignedUrl(): ?string
    {
        if (empty($this->deposit_receipt_path)) {
            return null;
        }

        $hash = hash_hmac('sha256', "{$this->id}|{$this->deposit_receipt_path}", (string) config('app.key'));

        return url("/api/booking-receipts/{$this->id}/{$hash}");
    }
}
