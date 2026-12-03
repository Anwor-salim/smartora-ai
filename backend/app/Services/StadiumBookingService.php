<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\SystemNotification;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StadiumBookingService
{
    protected function readSettings(Company $company): array
    {
        $settings = is_array($company->settings) ? $company->settings : [];
        if (isset($settings['stadiums']) || isset($settings['stadium_weekly_schedule']) || isset($settings['stadium_blocked_slots']) || isset($settings['stadium_deposit'])) {
            return $settings;
        }
        if (isset($company->booking_settings) && is_array($company->booking_settings)) {
            return $company->booking_settings;
        }
        return $settings;
    }

    public function getStadiums(Company $company): array
    {
        $settings = $this->readSettings($company);
        $stadiums = (array) ($settings['stadiums'] ?? []);
        if (!empty($stadiums)) {
            return array_values(array_map(function ($s) {
                return [
                    'name' => trim((string) ($s['name'] ?? 'الملعب الرئيسي')),
                    'size' => trim((string) ($s['size'] ?? 'سداسي')),
                    'price_1h' => (float) ($s['price_1h'] ?? 100),
                    'price_2h' => (float) ($s['price_2h'] ?? 180),
                    'is_active' => array_key_exists('is_active', $s) ? (bool) $s['is_active'] : true,
                ];
            }, $stadiums));
        }

        return [
            [
                'name' => 'الملعب الرئيسي',
                'size' => 'سداسي',
                'price_1h' => 100,
                'price_2h' => 180,
                'is_active' => true,
            ],
        ];
    }

    public function getWeeklySchedule(Company $company): array
    {
        $settings = $this->readSettings($company);
        $weekly = (array) ($settings['stadium_weekly_schedule'] ?? []);
        $normalized = [];

        for ($d = 0; $d <= 6; $d++) {
            $day = (array) ($weekly[(string) $d] ?? $weekly[$d] ?? []);
            $open = isset($day['open_hour']) ? max(0, min(23, (int) $day['open_hour'])) : 16;
            $close = isset($day['close_hour']) ? max($open + 1, min(26, (int) $day['close_hour'])) : 25;
            $normalized[(string) $d] = [
                'enabled' => array_key_exists('enabled', $day) ? (bool) $day['enabled'] : true,
                'open_hour' => $open,
                'close_hour' => $close,
            ];
        }

        return $normalized;
    }

    public function getDaySchedule(Company $company, int $dayOfWeek): array
    {
        $weekly = $this->getWeeklySchedule($company);
        return $weekly[(string) $dayOfWeek] ?? ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25];
    }

    public function getDepositConfig(Company $company): array
    {
        $settings = $this->readSettings($company);
        $deposit = (array) ($settings['stadium_deposit'] ?? []);

        return [
            'enabled' => !empty($deposit['enabled']),
            'amount' => isset($deposit['amount']) && is_numeric($deposit['amount']) ? (float) $deposit['amount'] : null,
            'currency' => (string) ($deposit['currency'] ?? 'SAR'),
            'instructions' => (string) ($deposit['instructions'] ?? ''),
        ];
    }

    public function getBlockedSlots(Company $company): array
    {
        $settings = $this->readSettings($company);
        return array_values(array_filter(array_map('strval', (array) ($settings['stadium_blocked_slots'] ?? []))));
    }

    public function makeBlockKey(string $stadiumName, string $date, string $hourTime): string
    {
        return trim($stadiumName) . '|' . trim($date) . '|' . $this->normalizeHourKey($hourTime);
    }

    public function toggleBlockedSlot(Company $company, string $stadiumName, string $date, string $hourTime): bool
    {
        $key = $this->makeBlockKey($stadiumName, $date, $hourTime);
        $settings = is_array($company->settings) ? $company->settings : [];
        $blocked = array_values(array_filter(array_map('strval', (array) ($settings['stadium_blocked_slots'] ?? []))));

        if (in_array($key, $blocked, true)) {
            $blocked = array_values(array_filter($blocked, fn ($item) => $item !== $key));
            $nowBlocked = false;
        } else {
            $blocked[] = $key;
            $nowBlocked = true;
        }

        $settings['stadium_blocked_slots'] = $blocked;
        $company->update(['settings' => $settings]);

        return $nowBlocked;
    }

    public function getOccupiedHours(Company $company, Carbon $date, ?string $stadiumName = null, ?array $scheduleOverride = null): array
    {
        $schedule = $scheduleOverride ?? $this->getDaySchedule($company, $date->dayOfWeek);
        $openHour = (int) ($schedule['open_hour'] ?? 16);

        $query = Appointment::where('company_id', $company->id)
            ->whereDate('appointment_date', $date->toDateString())
            ->whereNotIn('status', ['cancelled', 'rejected']);

        if ($stadiumName) {
            $query->where(function ($q) use ($stadiumName) {
                $q->where('stadium_name', $stadiumName)->orWhereNull('stadium_name');
            });
        }

        $occupied = [];
        foreach ($query->get(['appointment_time', 'duration_hours']) as $apt) {
            $startHour = $this->parseLogicalHour((string) $apt->appointment_time, $openHour);
            if ($startHour === null) {
                continue;
            }
            $dur = max(1, (int) ($apt->duration_hours ?? 1));
            for ($i = 0; $i < $dur; $i++) {
                $occupied[$startHour + $i] = true;
            }
        }

        // Include maintenance/private blocked slots
        $dateStr = $date->toDateString();
        $targetStadium = $stadiumName ?: ($this->getStadiums($company)[0]['name'] ?? 'الملعب الرئيسي');
        foreach ($this->getBlockedSlots($company) as $blockKey) {
            $parts = explode('|', $blockKey);
            if (count($parts) === 3 && $parts[0] === $targetStadium && $parts[1] === $dateStr) {
                $bh = $this->parseLogicalHour($parts[2], $openHour);
                if ($bh !== null) {
                    $occupied[$bh] = true;
                }
            }
        }

        return $occupied;
    }

    public function getAvailableSlots(Company $company, Carbon $date, int $durationHours = 1, ?string $stadiumName = null): array
    {
        $durationHours = $durationHours === 2 ? 2 : 1;
        $schedule = $this->getDaySchedule($company, $date->dayOfWeek);
        if (!$schedule['enabled']) {
            return [];
        }

        $stadiums = $this->getStadiums($company);
        $selectedStadium = collect($stadiums)->firstWhere('name', $stadiumName) ?? $stadiums[0];
        $targetStadiumName = $selectedStadium['name'] ?? 'الملعب الرئيسي';
        $price = $durationHours === 2
            ? (float) ($selectedStadium['price_2h'] ?? 180)
            : (float) ($selectedStadium['price_1h'] ?? 100);

        $open = max(0, min(23, $schedule['open_hour']));
        $close = max($open + 1, min(26, $schedule['close_hour']));
        $occupied = $this->getOccupiedHours($company, $date, $targetStadiumName, $schedule);

        $slots = [];
        for ($h = $open; $h <= $close - $durationHours; $h++) {
            $free = true;
            for ($offset = 0; $offset < $durationHours; $offset++) {
                if (!empty($occupied[$h + $offset])) {
                    $free = false;
                    break;
                }
            }
            if ($free) {
                $slots[] = [
                    'start_hour' => $h,
                    'end_hour' => $h + $durationHours,
                    'start_time' => $this->formatClockHour($h),
                    'end_time' => $this->formatClockHour($h + $durationHours),
                    'duration_hours' => $durationHours,
                    'price' => $price,
                    'label' => $this->formatHourRange($h, $h + $durationHours),
                ];
            }
        }

        return $slots;
    }

    public function getDailyGrid(Company $company, Carbon $date): array
    {
        $schedule = $this->getDaySchedule($company, $date->dayOfWeek);
        $stadiums = array_values(array_filter($this->getStadiums($company), fn ($s) => !empty($s['is_active'])));
        if (empty($stadiums)) {
            $stadiums = $this->getStadiums($company);
        }

        if (!$schedule['enabled']) {
            return [
                'date' => $date->toDateString(),
                'day_enabled' => false,
                'stadiums' => $stadiums,
                'rows' => [],
            ];
        }

        $open = max(0, min(23, $schedule['open_hour']));
        $close = max($open + 1, min(26, $schedule['close_hour']));
        $dateStr = $date->toDateString();

        $appointments = Appointment::where('company_id', $company->id)
            ->whereDate('appointment_date', $dateStr)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->get();

        $blockedSet = array_flip($this->getBlockedSlots($company));
        $rows = [];

        for ($h = $open; $h < $close; $h++) {
            $timeKey = $this->formatClockHour($h);
            $cells = [];

            foreach ($stadiums as $st) {
                $stName = $st['name'];
                $blockKey = $this->makeBlockKey($stName, $dateStr, $timeKey);

                $matchedApt = null;
                $isContinuation = false;

                foreach ($appointments as $apt) {
                    if ($apt->stadium_name && $apt->stadium_name !== $stName) {
                        continue;
                    }
                    $aptStart = $this->parseLogicalHour((string) $apt->appointment_time, $open);
                    if ($aptStart === null) {
                        continue;
                    }
                    $dur = max(1, (int) ($apt->duration_hours ?? 1));
                    if ($h >= $aptStart && $h < ($aptStart + $dur)) {
                        $matchedApt = $apt;
                        $isContinuation = ($h > $aptStart);
                        break;
                    }
                }

                if ($matchedApt) {
                    $cells[$stName] = [
                        'status' => $matchedApt->is_recurring ? 'recurring' : 'booked',
                        'appointment' => [
                            'id' => $matchedApt->id,
                            'booking_code' => $matchedApt->booking_code,
                            'customer_name' => $matchedApt->customer_name,
                            'customer_phone' => $matchedApt->customer_phone,
                            'duration_hours' => (int) ($matchedApt->duration_hours ?? 1),
                            'is_recurring' => (bool) $matchedApt->is_recurring,
                            'recurring_group_id' => $matchedApt->recurring_group_id,
                            'status' => $matchedApt->status,
                            'deposit_status' => $matchedApt->deposit_status,
                            'start_time' => $matchedApt->appointment_time,
                            'is_continuation' => $isContinuation,
                        ],
                    ];
                } elseif (isset($blockedSet[$blockKey])) {
                    $cells[$stName] = [
                        'status' => 'blocked',
                        'appointment' => null,
                    ];
                } else {
                    $cells[$stName] = [
                        'status' => 'available',
                        'appointment' => null,
                    ];
                }
            }

            $rows[] = [
                'hour' => $h,
                'time' => $timeKey,
                'label' => $this->formatHourRange($h, $h + 1),
                'cells' => $cells,
            ];
        }

        return [
            'date' => $dateStr,
            'day_enabled' => true,
            'open_hour' => $open,
            'close_hour' => $close,
            'stadiums' => $stadiums,
            'rows' => $rows,
        ];
    }

    public function bookStadium(Company $company, array $data): array
    {
        $durationHours = ((int) ($data['duration_hours'] ?? 1)) === 2 ? 2 : 1;
        $recurringWeeks = max(1, min(12, (int) ($data['recurring_weeks'] ?? 1)));
        $isRecurring = $recurringWeeks > 1 || !empty($data['is_recurring']);
        $skipConflicts = !empty($data['skip_conflicts']);

        $stadiums = $this->getStadiums($company);
        $stadiumName = $data['stadium_name'] ?? ($stadiums[0]['name'] ?? 'الملعب الرئيسي');
        $selectedStadium = collect($stadiums)->firstWhere('name', $stadiumName) ?? $stadiums[0];

        $startDate = Carbon::parse($data['appointment_date'])->startOfDay();
        $schedule = $this->getDaySchedule($company, $startDate->dayOfWeek);
        $openHour = (int) ($schedule['open_hour'] ?? 16);
        $startHour = $this->parseLogicalHour((string) ($data['appointment_time'] ?? ''), $openHour);

        if ($startHour === null) {
            return ['ok' => false, 'message' => 'يرجى تحديد ساعة بداية صالحة للحجز (مثال: 20:00).'];
        }

        $targetDates = [];
        $conflicts = [];
        for ($w = 0; $w < $recurringWeeks; $w++) {
            $d = $startDate->copy()->addWeeks($w);
            $daySchedule = $this->getDaySchedule($company, $d->dayOfWeek);
            $dayClose = (int) ($daySchedule['close_hour'] ?? 25);

            $hasConflict = !$daySchedule['enabled'] || ($startHour < (int) $daySchedule['open_hour']) || ($startHour + $durationHours > $dayClose);
            if (!$hasConflict) {
                $occupied = $this->getOccupiedHours($company, $d, $stadiumName, $daySchedule);
                for ($offset = 0; $offset < $durationHours; $offset++) {
                    if (!empty($occupied[$startHour + $offset])) {
                        $hasConflict = true;
                        break;
                    }
                }
            }

            if ($hasConflict) {
                $conflicts[] = $d->toDateString();
            } else {
                $targetDates[] = $d;
            }
        }

        if (!empty($conflicts) && (!$skipConflicts || empty($targetDates))) {
            return [
                'ok' => false,
                'conflicts' => $conflicts,
                'message' => 'يوجد تعارض في المواعيد التالية: ' . implode('، ', $conflicts),
            ];
        }

        $phone = PhoneNormalizer::normalize((string) ($data['customer_phone'] ?? ''))
            ?? preg_replace('/\D+/', '', (string) ($data['customer_phone'] ?? ''));

        $conversation = Conversation::firstOrCreate(
            ['company_id' => $company->id, 'customer_phone' => $phone ?: 'stadium_guest'],
            [
                'customer_name' => $data['customer_name'] ?? 'عميل ملعب',
                'channel' => $data['channel'] ?? 'stadium_portal',
                'status' => 'active',
                'last_message_at' => now(),
            ]
        );

        $depositCfg = $this->getDepositConfig($company);
        $depositRequired = $depositCfg['enabled'];
        $depositReceiptPath = $data['deposit_receipt_path'] ?? null;
        $depositReference = $data['deposit_reference'] ?? null;
        $depositStatus = 'none';
        if ($depositRequired || $depositReceiptPath || $depositReference) {
            $depositStatus = ($depositReceiptPath || $depositReference) ? 'submitted' : 'pending';
        }

        $groupId = $isRecurring ? 'REC-' . strtoupper(Str::random(6)) : null;
        $normalizedTime = $this->formatClockHour($startHour);
        $unitPrice = $durationHours === 2
            ? (float) ($selectedStadium['price_2h'] ?? 180)
            : (float) ($selectedStadium['price_1h'] ?? 100);
        $created = [];

        DB::transaction(function () use (
            $company,
            $conversation,
            $targetDates,
            $data,
            $stadiumName,
            $normalizedTime,
            $durationHours,
            $isRecurring,
            $groupId,
            $phone,
            $depositRequired,
            $depositCfg,
            $depositReference,
            $depositReceiptPath,
            $depositStatus,
            $unitPrice,
            &$created
        ) {
            foreach ($targetDates as $d) {
                $created[] = Appointment::create([
                    'company_id' => $company->id,
                    'conversation_id' => $conversation->id,
                    'booking_code' => 'APT-' . strtoupper(Str::random(6)),
                    'channel' => $data['channel'] ?? 'stadium_portal',
                    'customer_phone' => $phone,
                    'customer_name' => $data['customer_name'] ?? null,
                    'stadium_name' => $stadiumName,
                    'appointment_date' => $d->toDateString(),
                    'appointment_time' => $normalizedTime,
                    'duration_hours' => $durationHours,
                    'is_recurring' => $isRecurring,
                    'recurring_group_id' => $groupId,
                    'status' => $data['status'] ?? 'pending',
                    'deposit_required' => $depositRequired,
                    'deposit_amount' => $depositCfg['amount'],
                    'deposit_currency' => $depositCfg['currency'],
                    'deposit_reference' => $depositReference,
                    'deposit_receipt_path' => $depositReceiptPath,
                    'deposit_receipt_mime' => $data['deposit_receipt_mime'] ?? null,
                    'deposit_submitted_at' => ($depositReceiptPath || $depositReference) ? now() : null,
                    'deposit_status' => $depositStatus,
                    'form_data' => array_merge((array) ($data['form_data'] ?? []), [
                        'unit_price' => $unitPrice,
                    ]),
                ]);
            }
        });

        SystemNotification::create([
            'company_id' => $company->id,
            'type' => 'appointment_created',
            'title' => $isRecurring ? 'حجز ملعب دائم جديد' : 'حجز ملعب جديد',
            'message' => ($data['customer_name'] ?? 'عميل') . " - {$stadiumName} ({$durationHours} ساعة)",
            'data' => [
                'recurring_group_id' => $groupId,
                'count' => count($created),
            ],
        ]);

        return [
            'ok' => true,
            'recurring_group_id' => $groupId,
            'skipped_conflicts' => $conflicts,
            'unit_price' => $unitPrice,
            'total_price' => $unitPrice * count($created),
            'appointments' => $created,
        ];
    }

    public function renewRecurringGroup(Company $company, string $groupId, int $weeks = 4): array
    {
        $latest = Appointment::where('company_id', $company->id)
            ->where('recurring_group_id', $groupId)
            ->orderByDesc('appointment_date')
            ->first();

        if (!$latest) {
            return ['ok' => false, 'message' => 'لم يتم العثور على مجموعة الحجز الدائم المطلوبة.'];
        }

        $nextStartDate = Carbon::parse($latest->appointment_date)->addWeek()->toDateString();

        return $this->bookStadium($company, [
            'customer_name' => $latest->customer_name,
            'customer_phone' => $latest->customer_phone,
            'appointment_date' => $nextStartDate,
            'appointment_time' => $latest->appointment_time,
            'duration_hours' => $latest->duration_hours ?: 1,
            'stadium_name' => $latest->stadium_name,
            'recurring_weeks' => max(1, min(12, $weeks)),
            'is_recurring' => true,
            'channel' => $latest->channel ?: 'stadium_portal',
        ]);
    }

    protected function normalizeHourKey(string $time): string
    {
        $h = $this->parseRawHour($time);
        return $h === null ? trim($time) : $this->formatClockHour($h);
    }

    protected function parseRawHour(string $time): ?int
    {
        $time = trim($time);
        if (preg_match('/^(\d{1,2})(?::\d{2})?/', $time, $m)) {
            $h = (int) $m[1];
            return ($h >= 0 && $h <= 25) ? $h : null;
        }
        return null;
    }

    protected function parseLogicalHour(string $time, int $openHour = 16): ?int
    {
        $h = $this->parseRawHour($time);
        if ($h === null) {
            return null;
        }
        if ($openHour >= 12 && $h < 6) {
            return $h + 24;
        }
        return $h;
    }

    public function formatClockHour(int $h): string
    {
        return sprintf('%02d:00', $h % 24);
    }

    public function formatHourRange(int $start, int $end): string
    {
        return $this->formatHour($start) . ' - ' . $this->formatHour($end);
    }

    public function formatHour(int $h): string
    {
        $hNorm = $h % 24;
        $period = $hNorm < 12 ? 'ص' : 'م';
        $display = $hNorm % 12;
        if ($display === 0) {
            $display = 12;
        }
        return "{$display}:00 {$period}";
    }
}
