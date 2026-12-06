<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\CustomerFeedback;
use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Support\Collection;

class AutomationService
{
    public function __construct(
        protected ChannelMessageService $channelMessageService
    ) {}

    /**
     * Send a CSAT / Google Maps rating prompt to a customer after service completion.
     */
    public function sendFeedbackRequest(
        Company $company,
        string $customerPhone,
        ?string $customerName = null,
        string $channel = 'whatsapp',
        string $referenceType = 'manual',
        ?int $referenceId = null,
        ?string $referenceCode = null,
        ?Conversation $conversation = null
    ): ?CustomerFeedback {
        if (!$company->hasModule('feedback')) {
            return null;
        }

        $cleanPhone = trim($customerPhone);
        if ($cleanPhone === '') {
            return null;
        }

        if ($referenceId !== null) {
            $existing = CustomerFeedback::where('company_id', $company->id)
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        if (!$conversation) {
            $conversation = Conversation::firstOrCreate(
                [
                    'company_id' => $company->id,
                    'customer_phone' => $cleanPhone,
                ],
                [
                    'channel' => $channel,
                    'customer_name' => $customerName ?: 'عميل',
                    'status' => 'active',
                    'conversation_state' => 'browsing',
                ]
            );
        }

        $feedback = CustomerFeedback::create([
            'company_id' => $company->id,
            'conversation_id' => $conversation->id,
            'customer_name' => $customerName ?: $conversation->customer_name,
            'customer_phone' => $cleanPhone,
            'channel' => $channel ?: ($conversation->channel ?: 'whatsapp'),
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reference_code' => $referenceCode,
            'status' => 'pending',
            'google_review_sent' => false,
            'requested_at' => Carbon::now(),
        ]);

        $ctx = is_array($conversation->context_data) ? $conversation->context_data : [];
        $ctx['pending_feedback_id'] = $feedback->id;
        $ctx['pending_feedback_at'] = Carbon::now()->toIso8601String();

        $conversation->update([
            'conversation_state' => 'awaiting_feedback',
            'context_data' => $ctx,
        ]);

        $displayName = $feedback->customer_name ?: 'عميلنا العزيز';
        $customTemplate = trim((string) ($company->settings['feedback_prompt_template'] ?? ''));

        $message = $customTemplate !== ''
            ? strtr($customTemplate, [
                '{name}' => $displayName,
                '{company}' => $company->name,
                '{code}' => $referenceCode ?: '',
            ])
            : "شكراً لتعاملك مع {$company->name} يا {$displayName}! ⭐\n"
              . "كيف تقيّم تجربتك معنا من 1 إلى 5؟\n"
              . 'أرسل رقم التقييم (مثلاً: 5) ويمكنك إضافة أي ملاحظة في نفس الرسالة.';

        $this->channelMessageService->sendToCustomer(
            $company,
            $cleanPhone,
            $message,
            $feedback->channel,
            $conversation
        );

        return $feedback;
    }

    /**
     * Process due 24h/2h appointment reminders and abandoned booking/order follow-ups.
     *
     * @return array{reminders_24h: int, reminders_2h: int, abandoned_followups: int}
     */
    public function processDueReminders(?Company $onlyCompany = null): array
    {
        $this->processExpiredAndPendingAppointments($onlyCompany);

        $counts = [
            'reminders_24h' => 0,
            'reminders_2h' => 0,
            'abandoned_followups' => 0,
            'stadium_renewals' => 0,
        ];

        /** @var Collection<int, Company> $companies */
        $companies = $onlyCompany
            ? collect([$onlyCompany])
            : Company::where('status', 'active')->get();

        foreach ($companies as $company) {
            if (!$company->isSubscriptionActive()) {
                continue;
            }

            $settings = is_array($company->settings) ? $company->settings : [];
            $timezone = (string) ($settings['timezone'] ?? 'Asia/Riyadh');
            if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
                $timezone = 'Asia/Riyadh';
            }

            if ($company->hasModule('stadium_booking') || $company->industry_type === 'stadium') {
                $counts['stadium_renewals'] += $this->processStadiumRenewalReminders($company, $timezone);
            }

            if (!$company->hasModule('reminders')) {
                continue;
            }

            $rem24Enabled = (bool) ($settings['reminders_24h_enabled'] ?? true);
            $rem2hEnabled = (bool) ($settings['reminders_2h_enabled'] ?? true);
            $abandonedEnabled = (bool) ($settings['abandoned_followup_enabled'] ?? false);
            $template = trim((string) ($settings['reminder_template'] ?? ''));

            $nowTz = Carbon::now($timezone);
            $todayStr = $nowTz->toDateString();
            $maxDateStr = $nowTz->copy()->addDays(2)->toDateString();

            if ($rem24Enabled || $rem2hEnabled) {
                $appointments = Appointment::with('conversation')
                    ->where('company_id', $company->id)
                    ->where('status', 'approved')
                    ->whereDate('appointment_date', '>=', $todayStr)
                    ->whereDate('appointment_date', '<=', $maxDateStr)
                    ->get();

                foreach ($appointments as $appt) {
                    $apptAt = $this->parseAppointmentTimestamp($appt, $timezone);
                    if (!$apptAt) {
                        continue;
                    }

                    $minutesUntil = $nowTz->diffInMinutes($apptAt, false);
                    if ($minutesUntil < 15) {
                        continue;
                    }

                    $dateStr = $appt->appointment_date?->format('Y-m-d') ?: '';
                    $timeStr = $appt->appointment_time ?: '09:00';
                    $custName = $appt->customer_name ?: 'عميلنا العزيز';

                    if ($rem24Enabled && $appt->reminder_24h_sent_at === null && $minutesUntil > 180 && $minutesUntil <= 1560) {
                        $msg = $this->formatReminderMessage(
                            $template,
                            $company->name,
                            $custName,
                            $dateStr,
                            $timeStr,
                            (string) $appt->booking_code,
                            '24h'
                        );

                        $this->channelMessageService->sendToCustomer(
                            $company,
                            $appt->customer_phone,
                            $msg,
                            $appt->channel ?: 'whatsapp',
                            $appt->conversation
                        );

                        $appt->update(['reminder_24h_sent_at' => Carbon::now()]);
                        $counts['reminders_24h']++;
                    } elseif ($rem2hEnabled && $appt->reminder_2h_sent_at === null && $minutesUntil >= 15 && $minutesUntil <= 150) {
                        $msg = $this->formatReminderMessage(
                            $template,
                            $company->name,
                            $custName,
                            $dateStr,
                            $timeStr,
                            (string) $appt->booking_code,
                            '2h'
                        );

                        $this->channelMessageService->sendToCustomer(
                            $company,
                            $appt->customer_phone,
                            $msg,
                            $appt->channel ?: 'whatsapp',
                            $appt->conversation
                        );

                        $appt->update(['reminder_2h_sent_at' => Carbon::now()]);
                        $counts['reminders_2h']++;
                    }
                }
            }

            if ($abandonedEnabled) {
                $staleConvs = Conversation::where('company_id', $company->id)
                    ->where('ai_paused', false)
                    ->whereIn('conversation_state', ['booking', 'ordering'])
                    ->where('last_interaction_at', '<=', Carbon::now()->subMinutes(60))
                    ->where('last_interaction_at', '>=', Carbon::now()->subHours(26))
                    ->get();

                foreach ($staleConvs as $conv) {
                    $ctx = is_array($conv->context_data) ? $conv->context_data : [];
                    if (!empty($ctx['abandoned_followup_sent_at'])) {
                        continue;
                    }
                    if (empty($ctx['booking_draft']) && empty($ctx['order_draft'])) {
                        continue;
                    }

                    // Strict Meta 24-hour compliance: never send Instagram/Messenger DM follow-up >= 23h after last customer message
                    if (in_array($conv->channel, ['instagram', 'messenger'], true)) {
                        $lastCustomerMsg = $conv->messages()
                            ->where('sender', 'customer')
                            ->latest('id')
                            ->first();
                        $lastInboundAt = $lastCustomerMsg?->created_at ?? $conv->last_interaction_at;
                        if (!$lastInboundAt || $lastInboundAt->lt(Carbon::now()->subHours(23))) {
                            continue;
                        }
                    } elseif ($conv->last_interaction_at && $conv->last_interaction_at->lt(Carbon::now()->subHours(12))) {
                        continue;
                    }

                    $orderItemsNote = trim((string) ($ctx['order_draft']['items'] ?? ''));
                    $label = $conv->conversation_state === 'ordering'
                        ? ($orderItemsNote !== '' ? "طلبك ({$orderItemsNote})" : 'طلبك')
                        : 'حجز موعدك';
                    $name = $conv->customer_name ?: 'عميلنا العزيز';
                    $msg = "مرحباً {$name} 👋\n"
                        . "لاحظنا أنك لم تكمل {$label} لدى {$company->name}.\n"
                        . 'إذا رغبت بالمتابعة أو تعديل التفاصيل، أرسل لنا رسالة هنا وسنكمل لك فوراً!';

                    $this->channelMessageService->sendToCustomer(
                        $company,
                        $conv->customer_phone,
                        $msg,
                        $conv->channel ?: 'whatsapp',
                        $conv
                    );

                    $ctx['abandoned_followup_sent_at'] = Carbon::now()->toIso8601String();
                    $conv->update(['context_data' => $ctx]);
                    $counts['abandoned_followups']++;
                }
            }
        }

        return $counts;
    }

    /**
     * Auto-complete past-date approved appointments and auto-cancel pending appointments after 23h
     * (before Meta's 24h messaging window expires) with a customer notification.
     */
    public function processExpiredAndPendingAppointments(?Company $onlyCompany = null): array
    {
        $stats = ['completed_past' => 0, 'cancelled_pending_24h' => 0];

        $companies = $onlyCompany
            ? collect([$onlyCompany])
            : Company::where('status', 'active')->get();

        foreach ($companies as $company) {
            $tz = (string) ($company->timezone ?: 'Asia/Riyadh');
            $today = Carbon::now($tz)->toDateString();

            // 1. Past-date approved appointments -> completed
            $stats['completed_past'] += Appointment::where('company_id', $company->id)
                ->where('status', 'approved')
                ->whereDate('appointment_date', '<', $today)
                ->update(['status' => 'completed']);

            // 2. Past-date pending appointments -> cancelled
            Appointment::where('company_id', $company->id)
                ->where('status', 'pending')
                ->whereDate('appointment_date', '<', $today)
                ->update([
                    'status' => 'cancelled',
                    'rejection_reason' => 'انتهى تاريخ الموعد دون مراجعة',
                ]);

            // 3. Pending appointments >= 23 hours old -> cancel & notify within Meta 24h window
            $cutoff = now()->subHours(23);
            $stalePending = Appointment::where('company_id', $company->id)
                ->where('status', 'pending')
                ->where('created_at', '<=', $cutoff)
                ->get();

            foreach ($stalePending as $appt) {
                $appt->status = 'cancelled';
                $appt->rejection_reason = 'انتهت مهلة المراجعة (24 ساعة) دون تأكيد';
                $appt->save();
                $stats['cancelled_pending_24h']++;

                if (!empty($appt->customer_phone)) {
                    $msg = "نعتذر منك، لم تتم مراجعة وتأكيد موعدك (#{$appt->booking_code}) خلال 24 ساعة فتم إلغاؤه تلقائياً. يمكنك إعادة الحجز في أي وقت.";
                    try {
                        $this->whatsApp->sendTextMessage($company, $appt->customer_phone, $msg);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Failed to send 24h auto-cancel notice', [
                            'appointment_id' => $appt->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        return $stats;
    }

    protected function formatReminderMessage(
        string $customTemplate,
        string $companyName,
        string $customerName,
        string $date,
        string $time,
        string $code,
        string $window
    ): string {
        if ($customTemplate !== '') {
            return strtr($customTemplate, [
                '{name}' => $customerName,
                '{company}' => $companyName,
                '{date}' => $date,
                '{time}' => $time,
                '{code}' => $code,
            ]);
        }

        $prefix = $window === '2h'
            ? "⏰ تذكير عاجل بموعدك القريب في {$companyName}"
            : "📅 تذكير بموعدك غداً في {$companyName}";

        return "{$prefix}\n"
            . "مرحباً {$customerName}، نود تذكيرك بموعدك:\n"
            . "• التاريخ: {$date}\n"
            . "• الوقت: {$time}\n"
            . "• رقم الحجز: {$code}\n"
            . 'في حال رغبت بإلغاء أو تعديل الموعد يرجى إبلاغنا هنا.';
    }

    protected function parseAppointmentTimestamp(Appointment $appt, string $timezone): ?Carbon
    {
        if (!$appt->appointment_date) {
            return null;
        }

        $dateStr = $appt->appointment_date->toDateString();
        $rawTime = trim((string) ($appt->appointment_time ?? ''));
        $rawTime = strtr($rawTime, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);

        $hour = 9;
        $minute = 0;

        if ($rawTime !== '' && preg_match('/(\d{1,2})(?::(\d{2}))?/u', $rawTime, $m)) {
            $h = (int) $m[1];
            $min = isset($m[2]) ? (int) $m[2] : 0;
            $isPm = (bool) preg_match('/(pm|م|مساء|عصراً|ظهراً)/ui', $rawTime);
            $isAm = (bool) preg_match('/(am|ص|صباح)/ui', $rawTime);

            if ($isPm && $h < 12) {
                $h += 12;
            } elseif ($isAm && $h === 12) {
                $h = 0;
            }

            if ($h >= 0 && $h <= 23 && $min >= 0 && $min <= 59) {
                $hour = $h;
                $minute = $min;
            }
        }

        return Carbon::createFromFormat('Y-m-d H:i', sprintf('%s %02d:%02d', $dateStr, $hour, $minute), $timezone);
    }

    /**
     * Send 2-day advance renewal alerts for recurring stadium weekly bookings.
     */
    protected function processStadiumRenewalReminders(Company $company, string $timezone): int
    {
        $targetLastDate = Carbon::now($timezone)->addDays(2)->toDateString();

        $dueGroupIds = Appointment::where('company_id', $company->id)
            ->where('is_recurring', true)
            ->whereNotNull('recurring_group_id')
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->whereNull('renewal_reminder_sent_at')
            ->selectRaw('recurring_group_id, MAX(appointment_date) as last_date')
            ->groupBy('recurring_group_id')
            ->get()
            ->filter(fn ($row) => $row->last_date && Carbon::parse($row->last_date)->toDateString() === $targetLastDate)
            ->pluck('recurring_group_id');

        $sent = 0;
        foreach ($dueGroupIds as $groupId) {
            $lastApt = Appointment::where('company_id', $company->id)
                ->where('recurring_group_id', $groupId)
                ->orderByDesc('appointment_date')
                ->first();

            if (!$lastApt) {
                continue;
            }

            $custName = $lastApt->customer_name ?: 'عميلنا العزيز';
            $stadiumName = $lastApt->stadium_name ?: 'الملعب';
            $msg = "⚽ تذكير بتجديد الحجز الدائم في {$company->name}\n"
                . "مرحباً {$custName}، نود إشعارك أن آخر موعد في اشتراكك الأسبوعي ({$groupId}) لـ «{$stadiumName}» سيكون بتاريخ {$targetLastDate} الساعة {$lastApt->appointment_time}.\n"
                . 'إذا رغبت بتجديد الحجز الدائم للشهر القادم في نفس الموعد، أرسل لنا «تجديد» الآن!';

            if ($lastApt->customer_phone) {
                $this->channelMessageService->sendToCustomer(
                    $company,
                    $lastApt->customer_phone,
                    $msg,
                    $lastApt->channel ?: 'whatsapp',
                    $lastApt->conversation
                );
            }

            \App\Models\SystemNotification::create([
                'company_id' => $company->id,
                'type' => 'stadium_renewal_due',
                'title' => 'قرب انتهاء حجز ملعب دائم',
                'message' => "الحجز الدائم {$groupId} ({$custName} - {$stadiumName}) ينتهي بتاريخ {$targetLastDate}",
                'data' => [
                    'recurring_group_id' => $groupId,
                    'last_date' => $targetLastDate,
                ],
            ]);

            Appointment::where('company_id', $company->id)
                ->where('recurring_group_id', $groupId)
                ->update(['renewal_reminder_sent_at' => Carbon::now()]);

            $sent++;
        }

        return $sent;
    }
}
