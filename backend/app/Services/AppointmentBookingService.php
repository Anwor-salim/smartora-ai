<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\DoctorAbsence;
use App\Models\SystemNotification;
use App\Support\BookingSettings;
use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AppointmentBookingService
{
    public function __construct(
        protected GoogleSheetsService $sheetsService,
        protected ChannelMessageService $channelService,
    ) {}

    public function getCompanyTimezone(Company $company): string
    {
        $tz = (string) ($company->settings['timezone'] ?? 'Asia/Riyadh');
        return in_array($tz, DateTimeZone::listIdentifiers(), true) ? $tz : 'Asia/Riyadh';
    }

    /**
     * Refresh dynamic column headers from the company's Google Sheet (or fallback custom fields).
     *
     * @return array{
     *   all: array<int, string>,
     *   system_map: array<string, int>,
     *   customer_fields: array<int, array{label: string, type: string, index: int}>,
     *   source: string
     * }
     */
    public function refreshSheetHeaders(Company $company, bool $force = false): array
    {
        $settings = is_array($company->settings) ? $company->settings : [];
        $sheetId = $this->sheetsService->extractSpreadsheetId(
            $settings['booking_sheet_id'] ?? ($settings['booking_sheet_url'] ?? '')
        );
        $sheetTab = trim((string) ($settings['booking_sheet_tab'] ?? ''));
        $source = 'fallback';

        if ($sheetId && $this->sheetsService->isConfigured()) {
            $syncedAtStr = $settings['booking_sheet_headers_synced_at'] ?? null;
            $isStale = $force || empty($settings['booking_sheet_headers']) || empty($syncedAtStr);
            if (!$isStale && is_string($syncedAtStr)) {
                try {
                    $isStale = Carbon::parse($syncedAtStr)->lt(Carbon::now()->subMinutes(5));
                } catch (\Throwable) {
                    $isStale = true;
                }
            }

            if ($isStale) {
                $liveHeaders = $this->sheetsService->readHeaderRow($sheetId, $sheetTab);
                if (is_array($liveHeaders) && !empty($liveHeaders)) {
                    $settings['booking_sheet_id'] = $sheetId;
                    $settings['booking_sheet_headers'] = $liveHeaders;
                    $settings['booking_sheet_headers_synced_at'] = Carbon::now()->toIso8601String();
                    $company->update(['settings' => $settings]);
                    $source = 'google_sheets';
                }
            } else {
                $source = 'google_sheets_cached';
            }
        }

        if (!empty($settings['booking_sheet_headers']) && is_array($settings['booking_sheet_headers'])) {
            $classified = $this->sheetsService->classifyHeaders($settings['booking_sheet_headers']);
            $classified['source'] = $source;
            return $classified;
        }

        // Fallback to structured booking fields (or legacy booking_custom_fields)
        $bookingCfg = BookingSettings::forCompany($company);
        $structuredFields = $bookingCfg['fields'] ?? [];
        $customFields = array_values(array_filter(array_map(fn($f) => trim((string) ($f['label'] ?? '')), $structuredFields)));

        if (empty($customFields)) {
            $customFields = ['الاسم', 'التاريخ', 'الوقت'];
        }

        $fallbackHeaders = array_merge(
            ['رقم الحجز', 'رقم الدور', 'رقم الواتساب'],
            $customFields,
            ['الحالة', 'تاريخ التسجيل']
        );

        $classified = $this->sheetsService->classifyHeaders($fallbackHeaders);
        $metaByLabel = [];
        foreach ($structuredFields as $sf) {
            $metaByLabel[$sf['label']] = $sf;
        }
        foreach ($classified['customer_fields'] as &$cf) {
            if (isset($metaByLabel[$cf['label']])) {
                $cf['required'] = (bool) ($metaByLabel[$cf['label']]['required'] ?? true);
                $cf['prompt'] = (string) ($metaByLabel[$cf['label']]['prompt'] ?? '');
                if (!empty($metaByLabel[$cf['label']]['type'])) {
                    $cf['type'] = $metaByLabel[$cf['label']]['type'];
                }
            } else {
                $cf['required'] = true;
                $cf['prompt'] = '';
            }
        }
        unset($cf);

        $classified['source'] = 'custom_fields';
        return $classified;
    }

    public function findActiveAppointment(Company $company, string $customerPhone): ?Appointment
    {
        $today = Carbon::now($this->getCompanyTimezone($company))->toDateString();

        return Appointment::where('company_id', $company->id)
            ->where('customer_phone', $customerPhone)
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->whereDate('appointment_date', '>=', $today)
            ->orderBy('appointment_date')
            ->first();
    }

    /**
     * In doctor/shift schedule mode, allow at most 2 active bookings per customer on the same date,
     * provided they are in different shifts (1 morning + 1 evening).
     */
    public function checkCustomerDailyShiftConflict(
        Company $company,
        string $customerPhone,
        string $dateString,
        ?string $shift
    ): ?array {
        $sameDay = Appointment::where('company_id', $company->id)
            ->where('customer_phone', $customerPhone)
            ->whereDate('appointment_date', $dateString)
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->orderBy('id')
            ->get();

        if ($sameDay->count() >= 2) {
            return [
                'reason' => 'customer_daily_limit',
                'existing' => $sameDay->first(),
                'count' => $sameDay->count(),
            ];
        }

        if ($shift !== null) {
            $sameShift = $sameDay->firstWhere('shift', $shift);
            if ($sameShift) {
                return [
                    'reason' => 'customer_shift_conflict',
                    'existing' => $sameShift,
                    'shift' => $shift,
                ];
            }
        }

        return null;
    }

    public function getWorkingDays(Company $company): array
    {
        $days = $company->settings['booking_working_days'] ?? null;
        if (is_array($days) && !empty($days)) {
            return array_values($days);
        }

        return ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'];
    }

    public function isNextWeekAllowed(Company $company): bool
    {
        $settings = is_array($company->settings) ? $company->settings : [];

        return array_key_exists('booking_allow_next_week', $settings)
            ? (bool) $settings['booking_allow_next_week']
            : true;
    }

    public function isSameDayAllowed(Company $company): bool
    {
        $settings = is_array($company->settings) ? $company->settings : [];

        return array_key_exists('booking_allow_same_day', $settings)
            ? (bool) $settings['booking_allow_same_day']
            : true;
    }

    public function isPastDate(Company $company, Carbon $date): bool
    {
        $tz = $this->getCompanyTimezone($company);
        $today = Carbon::now($tz)->startOfDay();
        $target = $date->copy()->setTimezone($tz)->startOfDay();

        return $target->lt($today);
    }

    public function isSameDayBlocked(Company $company, Carbon $date): bool
    {
        if ($this->isSameDayAllowed($company)) {
            return false;
        }

        $tz = $this->getCompanyTimezone($company);
        $today = Carbon::now($tz)->startOfDay();
        $target = $date->copy()->setTimezone($tz)->startOfDay();

        return $target->equalTo($today);
    }

    /**
     * Get the current booking week bounds [start, end] in the company's timezone.
     *
     * @return array{start: Carbon, end: Carbon}
     */
    public function getCurrentWeekBounds(Company $company, ?Carbon $now = null): array
    {
        $tz = $this->getCompanyTimezone($company);
        $ref = ($now ? $now->copy()->setTimezone($tz) : Carbon::now($tz))->startOfDay();

        $workingDays = $this->getWorkingDays($company);
        $startsSaturday = in_array('sat', $workingDays, true);

        $weekStart = $startsSaturday
            ? $ref->copy()->startOfWeek(Carbon::SATURDAY)->startOfDay()
            : $ref->copy()->startOfWeek(Carbon::SUNDAY)->startOfDay();
        $weekEnd = $weekStart->copy()->addDays(6)->startOfDay();

        return ['start' => $weekStart, 'end' => $weekEnd];
    }

    public function isDateBeyondCurrentWeek(Company $company, Carbon $date): bool
    {
        if ($this->isNextWeekAllowed($company)) {
            return false;
        }

        $tz = $this->getCompanyTimezone($company);
        $target = $date->copy()->setTimezone($tz)->startOfDay();
        $bounds = $this->getCurrentWeekBounds($company);

        return $target->gt($bounds['end']);
    }

    public function isWorkingDay(Company $company, Carbon $date): bool
    {
        $dateStr = $date->toDateString();
        $overrides = $company->settings['booking_date_overrides'] ?? [];
        if (is_array($overrides) && array_key_exists($dateStr, $overrides)) {
            return (int) $overrides[$dateStr] > 0;
        }

        $dayMap = [
            0 => 'sun',
            1 => 'mon',
            2 => 'tue',
            3 => 'wed',
            4 => 'thu',
            5 => 'fri',
            6 => 'sat',
        ];
        $dayCode = $dayMap[(int) $date->dayOfWeek] ?? 'sun';

        return in_array($dayCode, $this->getWorkingDays($company), true);
    }

    public function getDailyLimit(Company $company, Carbon $date): int
    {
        $dateStr = $date->toDateString();
        $overrides = $company->settings['booking_date_overrides'] ?? [];
        if (is_array($overrides) && array_key_exists($dateStr, $overrides)) {
            return max(0, (int) $overrides[$dateStr]);
        }

        return max(1, (int) ($company->settings['booking_daily_limit'] ?? 10));
    }

    public function countBookedForDate(Company $company, Carbon $date): int
    {
        return Appointment::where('company_id', $company->id)
            ->whereDate('appointment_date', $date->toDateString())
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->count();
    }

    public function getRemainingSlots(Company $company, Carbon $date): int
    {
        if ($this->isPastDate($company, $date) || $this->isSameDayBlocked($company, $date) || $this->isDateBeyondCurrentWeek($company, $date)) {
            return 0;
        }

        if (!$this->isWorkingDay($company, $date)) {
            return 0;
        }

        $limit = $this->getDailyLimit($company, $date);
        $booked = $this->countBookedForDate($company, $date);

        return max(0, $limit - $booked);
    }

    /**
     * Find the nearest upcoming working day with available booking slots.
     *
     * @return array{
     *   date: Carbon,
     *   date_string: string,
     *   arabic_day: string,
     *   remaining: int,
     *   limit: int,
     *   skipped_days: array<int, array{date: string, day: string, reason: string}>
     * }|null
     */
    public function findNextAvailableDate(Company $company, Carbon $fromDate, int $maxLookaheadDays = 30): ?array
    {
        $skipped = [];
        $cursor = $fromDate->copy()->startOfDay();
        $horizonRange = $this->getAllowedBookingDateRange($company, $fromDate);
        $horizonMax = $horizonRange['max_date'] ?? null;
        $weekEnd = !$this->isNextWeekAllowed($company)
            ? $this->getCurrentWeekBounds($company)['end']
            : null;
        if ($horizonMax !== null && ($weekEnd === null || $horizonMax->lt($weekEnd))) {
            $weekEnd = $horizonMax;
        }

        for ($i = 0; $i < $maxLookaheadDays; $i++) {
            if ($weekEnd !== null && $cursor->gt($weekEnd)) {
                break;
            }

            $isWorking = $this->isWorkingDay($company, $cursor);
            $remaining = $this->getRemainingSlots($company, $cursor);

            if ($isWorking && $remaining > 0) {
                return [
                    'date' => $cursor->copy(),
                    'date_string' => $cursor->toDateString(),
                    'arabic_day' => $this->arabicDayName($cursor),
                    'remaining' => $remaining,
                    'limit' => $this->getDailyLimit($company, $cursor),
                    'skipped_days' => $skipped,
                ];
            }

            $skipped[] = [
                'date' => $cursor->toDateString(),
                'day' => $this->arabicDayName($cursor),
                'reason' => $isWorking ? 'full' : 'closed',
            ];
            $cursor->addDay();
        }

        return null;
    }

    protected function evaluateWindowRule(array $win, ?Carbon $now = null, string $fallbackTz = 'Asia/Aden'): array
    {
        $tz = !empty($win['timezone']) ? (string) $win['timezone'] : $fallbackTz;
        $localNow = ($now ? $now->copy() : Carbon::now())->setTimezone($tz);

        if (($win['manual_override'] ?? 'auto') === 'force_open') {
            return [
                'open' => true,
                'reason' => 'force_open',
                'message' => '',
                'window' => $win,
                'local_time' => $localNow->format('Y-m-d H:i'),
            ];
        }

        if (($win['manual_override'] ?? 'auto') === 'force_closed') {
            return [
                'open' => false,
                'reason' => 'force_closed',
                'message' => (string) ($win['closed_message'] ?? ''),
                'window' => $win,
                'local_time' => $localNow->format('Y-m-d H:i'),
            ];
        }

        $dayKey = strtolower($localNow->format('D'));
        $currentHm = $localNow->format('H:i');
        $inDay = in_array($dayKey, (array) ($win['days'] ?? ['sat']), true);
        $inHours = $currentHm >= (string) ($win['start_time'] ?? '09:00') && $currentHm <= (string) ($win['end_time'] ?? '12:00');
        $isOpen = $inDay && $inHours;

        return [
            'open' => $isOpen,
            'reason' => $isOpen ? 'within_window' : 'outside_window',
            'message' => $isOpen ? '' : (string) ($win['closed_message'] ?? ''),
            'window' => $win,
            'local_time' => $localNow->format('Y-m-d H:i'),
        ];
    }

    public function getRegistrationWindowStatus(Company $company, ?Carbon $now = null): array
    {
        $cfg = BookingSettings::forCompany($company);
        $win = $cfg['registration_window'];
        $tz = $win['timezone'] ?: $this->getCompanyTimezone($company);
        $localNow = ($now ? $now->copy() : Carbon::now())->setTimezone($tz);

        if (empty($win['enabled'])) {
            return [
                'open' => true,
                'reason' => 'unrestricted',
                'message' => '',
                'window' => $win,
                'local_time' => $localNow->format('Y-m-d H:i'),
            ];
        }

        return $this->evaluateWindowRule($win, $now, $tz);
    }

    public function getDoctorRegistrationWindowStatus(Company $company, array $doctor, ?Carbon $now = null): array
    {
        $docWin = BookingSettings::sanitizeDoctorRegistrationWindow(
            is_array($doctor['registration_window'] ?? null) ? $doctor['registration_window'] : null,
            $this->getCompanyTimezone($company)
        );
        $mode = $docWin['mode'] ?? 'inherit';

        if ($mode === 'always_open') {
            $localNow = ($now ? $now->copy() : Carbon::now())->setTimezone($docWin['timezone']);
            return [
                'open' => true,
                'reason' => 'doctor_always_open',
                'message' => '',
                'window' => $docWin,
                'local_time' => $localNow->format('Y-m-d H:i'),
            ];
        }

        if ($mode === 'custom') {
            $res = $this->evaluateWindowRule($docWin, $now, $this->getCompanyTimezone($company));
            if (!$res['open'] && trim((string) $res['message']) === '') {
                $dayLabels = BookingSettings::dayLabelsArabic();
                $daysText = implode('، ', array_map(fn ($d) => $dayLabels[$d] ?? $d, (array) $docWin['days']));
                $docName = $doctor['name'] ?? 'الطبيب';
                $res['message'] = "عذراً، التسجيل لعيادة {$docName} مغلق حالياً.\nيُفتح التسجيل ({$daysText}) من {$docWin['start_time']} إلى {$docWin['end_time']}.";
            }
            return $res;
        }

        return $this->getRegistrationWindowStatus($company, $now);
    }

    public function hasAnyOpenDoctorRegistrationWindow(Company $company, ?Carbon $now = null): bool
    {
        foreach ($this->getActiveDoctors($company) as $doc) {
            if (!empty($this->getDoctorRegistrationWindowStatus($company, $doc, $now)['open'])) {
                return true;
            }
        }
        return false;
    }

    public function getAllowedBookingDateRange(Company $company, ?Carbon $now = null): array
    {
        $cfg = BookingSettings::forCompany($company);
        $horizon = $cfg['horizon'];
        $tz = $cfg['registration_window']['timezone'] ?: $this->getCompanyTimezone($company);
        $today = ($now ? $now->copy() : Carbon::now())->setTimezone($tz)->startOfDay();
        $mode = (string) ($horizon['mode'] ?? 'unlimited');

        if ($mode === 'current_week_sat_thu') {
            if ($today->dayOfWeek === Carbon::FRIDAY) {
                $weekSat = $today->copy()->addDay();
                $weekThu = $weekSat->copy()->addDays(5);
                return [
                    'mode' => $mode,
                    'min_date' => $weekSat->copy(),
                    'max_date' => $weekThu->copy(),
                    'week_start' => $weekSat->copy(),
                    'week_end' => $weekThu->copy(),
                ];
            }

            $daysSinceSat = ($today->dayOfWeek - Carbon::SATURDAY + 7) % 7;
            $weekSat = $today->copy()->subDays($daysSinceSat);
            $weekThu = $weekSat->copy()->addDays(5);
            $minDate = $today->gt($weekSat) ? $today->copy() : $weekSat->copy();

            return [
                'mode' => $mode,
                'min_date' => $minDate,
                'max_date' => $weekThu->copy(),
                'week_start' => $weekSat->copy(),
                'week_end' => $weekThu->copy(),
            ];
        }

        if ($mode === 'rolling_days') {
            $maxDays = max(1, (int) ($horizon['max_days'] ?? 7));
            return [
                'mode' => $mode,
                'min_date' => $today->copy(),
                'max_date' => $today->copy()->addDays($maxDays - 1),
            ];
        }

        return [
            'mode' => 'unlimited',
            'min_date' => $today->copy(),
            'max_date' => null,
        ];
    }

    public function isDateWithinHorizon(Company $company, Carbon $date, ?Carbon $now = null): bool
    {
        $range = $this->getAllowedBookingDateRange($company, $now);
        $tz = $range['min_date']->timezoneName;
        $targetStr = $date->copy()->setTimezone($tz)->toDateString();

        if ($targetStr < $range['min_date']->toDateString()) {
            return false;
        }
        if ($range['max_date'] !== null && $targetStr > $range['max_date']->toDateString()) {
            return false;
        }

        return true;
    }

    public function isDoctorScheduleEnabled(Company $company): bool
    {
        $cfg = BookingSettings::forCompany($company);
        return !empty($cfg['schedule']['enabled']) && !empty($this->getActiveDoctors($company));
    }

    public function getActiveDoctors(Company $company): array
    {
        $cfg = BookingSettings::forCompany($company);
        return array_values(array_filter(
            (array) ($cfg['schedule']['doctors'] ?? []),
            fn ($doc) => !empty($doc['active']) && !empty($doc['name']) && !empty($doc['slots'])
        ));
    }

    public function getEffectiveQueueStartFrom(Company $company, ?string $doctorName = null): int
    {
        $cfg = BookingSettings::forCompany($company);
        $defaultStart = max(1, (int) ($cfg['schedule']['default_queue_start_from'] ?? 1));

        if ($doctorName) {
            foreach ((array) ($cfg['schedule']['doctors'] ?? []) as $doc) {
                if (($doc['name'] ?? '') === $doctorName && !empty($doc['queue_start_from'])) {
                    return max(1, (int) $doc['queue_start_from']);
                }
            }
        }

        return $defaultStart;
    }

    public function getReservedSlotsStatus(Company $company, Carbon $date, ?string $doctorName = null, ?string $shift = null): array
    {
        $startFrom = $this->getEffectiveQueueStartFrom($company, $doctorName);
        if ($startFrom <= 1) {
            return [
                'start_from' => 1,
                'reserved_slots' => [],
            ];
        }

        $query = Appointment::where('company_id', $company->id)
            ->whereDate('appointment_date', $date->toDateString())
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->where('queue_number', '<', $startFrom);

        if ($doctorName && $shift) {
            $query->where('doctor_name', $doctorName)->where('shift', $shift);
        }

        $taken = $query->pluck('queue_number')->map(fn ($n) => (int) $n)->all();
        $slots = [];
        for ($q = 1; $q < $startFrom; $q++) {
            $slots[] = [
                'queue_number' => $q,
                'available' => !in_array($q, $taken, true),
            ];
        }

        return [
            'start_from' => $startFrom,
            'reserved_slots' => $slots,
        ];
    }

    public function getDoctorSlotCapacity(Company $company, array $doctor, string $dayKey, string $shift): int
    {
        $cfg = BookingSettings::forCompany($company);
        $defaultCap = (int) ($cfg['schedule']['default_slot_capacity'] ?? 15);
        $slot = $doctor['slots'][$dayKey][$shift] ?? null;

        if (is_array($slot) && !empty($slot['capacity']) && (int) $slot['capacity'] > 0) {
            return (int) $slot['capacity'];
        }

        return max(1, $defaultCap);
    }

    public function countBookedForDoctorSlot(Company $company, string $doctorName, Carbon $date, string $shift): int
    {
        return Appointment::where('company_id', $company->id)
            ->whereDate('appointment_date', $date->toDateString())
            ->where('doctor_name', $doctorName)
            ->where('shift', $shift)
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->count();
    }

    public function getAvailableSlotsForDoctor(Company $company, array $doctor, ?Carbon $fromDate = null, bool $onlyAvailable = true): array
    {
        $cfg = BookingSettings::forCompany($company);
        $schedule = $cfg['schedule'];
        $shiftsCfg = $schedule['shifts'] ?? [];
        $range = $this->getAllowedBookingDateRange($company, $fromDate);
        $cursor = $range['min_date']->copy();
        $end = $range['max_date'] ? $range['max_date']->copy() : $cursor->copy()->addDays(13);

        $slots = [];
        $tz = $this->getCompanyTimezone($company);
        $now = Carbon::now($tz);
        $activeAbsencesMap = DoctorAbsence::where('company_id', $company->id)
            ->where(function ($q) use ($doctor) {
                $q->where('doctor_id', (string) ($doctor['id'] ?? ''))
                    ->orWhere('doctor_name', (string) ($doctor['name'] ?? ''));
            })
            ->whereDate('absence_date', '>=', $cursor->toDateString())
            ->whereDate('absence_date', '<=', $end->toDateString())
            ->whereIn('status', DoctorAbsence::ACTIVE_STATUSES)
            ->get()
            ->mapWithKeys(fn (DoctorAbsence $a) => [($a->absence_date?->format('Y-m-d') . '|' . $a->shift) => true])
            ->all();
        $guard = 0;
        while ($cursor->lte($end) && $guard < 45) {
            $guard++;
            $dayKey = strtolower($cursor->format('D'));
            $docDaySlots = $doctor['slots'][$dayKey] ?? [];

            foreach (['morning', 'evening'] as $shiftKey) {
                $slotEntry = $docDaySlots[$shiftKey] ?? null;
                if (empty($slotEntry['enabled'])) {
                    continue;
                }
                if (!empty($activeAbsencesMap[$cursor->toDateString() . '|' . $shiftKey])) {
                    continue;
                }

                $cap = $this->getDoctorSlotCapacity($company, $doctor, $dayKey, $shiftKey);
                $startFrom = $this->getEffectiveQueueStartFrom($company, $doctor['name']);
                $booked = $this->countBookedForDoctorSlot($company, $doctor['name'], $cursor, $shiftKey);
                $maxPublicQueue = (int) Appointment::where('company_id', $company->id)
                    ->whereDate('appointment_date', $cursor->toDateString())
                    ->where('doctor_name', $doctor['name'])
                    ->where('shift', $shiftKey)
                    ->whereIn('status', Appointment::ACTIVE_STATUSES)
                    ->where('queue_number', '>=', $startFrom)
                    ->max('queue_number');
                $nextPublicQueue = max($startFrom, $maxPublicQueue + 1);
                $remaining = $nextPublicQueue > $cap ? 0 : ($cap - $nextPublicQueue + 1);

                if ($onlyAvailable && $remaining <= 0) {
                    continue;
                }

                $shiftStart = !empty($slotEntry['start_time'])
                    ? (string) $slotEntry['start_time']
                    : (string) ($shiftsCfg[$shiftKey]['default_time'] ?? ($shiftKey === 'morning' ? '08:00' : '16:00'));
                $shiftEnd = !empty($slotEntry['end_time'])
                    ? (string) $slotEntry['end_time']
                    : (string) ($shiftsCfg[$shiftKey]['end_time'] ?? ($shiftKey === 'morning' ? '12:00' : '20:00'));

                if ($cursor->isSameDay($now)) {
                    try {
                        $endDt = Carbon::parse($cursor->toDateString() . ' ' . $shiftEnd, $tz);
                        if ($now->gte($endDt) || ($shiftKey === 'morning' && $now->hour >= 12)) {
                            continue;
                        }
                    } catch (\Throwable) {
                        // Ignore malformed time
                    }
                }

                $slots[] = [
                    'date' => $cursor->copy(),
                    'date_string' => $cursor->toDateString(),
                    'day_key' => $dayKey,
                    'arabic_day' => $this->arabicDayName($cursor),
                    'shift' => $shiftKey,
                    'shift_label' => (string) ($shiftsCfg[$shiftKey]['label'] ?? ($shiftKey === 'morning' ? 'الفترة الصباحية' : 'الفترة المسائية')),
                    'default_time' => $shiftStart,
                    'start_time' => $shiftStart,
                    'end_time' => $shiftEnd,
                    'time_range' => "{$shiftStart} - {$shiftEnd}",
                    'capacity' => $cap,
                    'booked' => $booked,
                    'remaining' => $remaining,
                    'doctor_name' => $doctor['name'],
                    'clinic_specialty' => (string) ($doctor['specialty'] ?? ''),
                ];
            }

            $cursor->addDay();
        }

        return $slots;
    }

    public function matchDoctorFromMessage(Company $company, string $message): ?array
    {
        $doctors = $this->getActiveDoctors($company);
        if (empty($doctors)) {
            return null;
        }

        $trimmed = strtr(trim($message), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        if (preg_match('/^(?:رقم\s*)?(\d{1,2})$/u', $trimmed, $numMatch)) {
            $idx = (int) $numMatch[1] - 1;
            if ($idx >= 0 && isset($doctors[$idx])) {
                return $doctors[$idx];
            }
        }

        $normMsg = $this->normalizeDoctorSearchText($trimmed);
        if ($normMsg === '') {
            return null;
        }

        $bestMatch = null;
        $bestScore = 0;

        foreach ($doctors as $doc) {
            $normDoc = $this->normalizeDoctorSearchText($doc['name']);
            if ($normDoc === '') {
                continue;
            }

            if (mb_strpos($normMsg, $normDoc) !== false) {
                return $doc;
            }

            $tokens = array_values(array_filter(
                preg_split('/\s+/u', $normDoc) ?: [],
                fn (string $t) => mb_strlen($t) >= 3
            ));
            $hits = 0;
            foreach ($tokens as $tok) {
                if (preg_match('/(?:^|\s)(?:ال)?' . preg_quote(preg_replace('/^ال/u', '', $tok), '/') . '(?:\s|$)/u', $normMsg)) {
                    $hits += mb_strlen($tok);
                } elseif (mb_strpos($normMsg, $tok) !== false) {
                    $hits += mb_strlen($tok);
                }
            }

            if ($hits > $bestScore) {
                $bestScore = $hits;
                $bestMatch = $doc;
            }
        }

        return $bestScore >= 4 ? $bestMatch : null;
    }

    public function parseShiftFromMessage(string $message): ?string
    {
        $norm = $this->normalizeArabicText($message);
        $hasMorning = (bool) preg_match('/(صباح|صباحي|صباحيه|صباحا|\bam\b)/ui', $norm);
        $hasEvening = (bool) preg_match('/(مساء|مسائي|مسائيه|مساءا|عصر|\bpm\b)/ui', $norm);

        if ($hasMorning && !$hasEvening) {
            return 'morning';
        }
        if ($hasEvening && !$hasMorning) {
            return 'evening';
        }

        return null;
    }

    protected function normalizeDoctorSearchText(string $text): string
    {
        $norm = $this->normalizeArabicText($text);
        $norm = preg_replace('/(?:د\.\s*|دكتور(?:ة|ه)?\s+|الدكتور(?:ة|ه)?\s+|أ\.\s*|ا\.\s*)/u', ' ', $norm);
        $norm = preg_replace('/[.\-_،,؛:!?؟\/()\[\]]+/u', ' ', $norm);
        return trim(preg_replace('/\s+/u', ' ', (string) $norm));
    }

    /**
     * List upcoming bookable dates with remaining capacity, respecting working days,
     * same-day policy, and current-week-only restriction.
     *
     * @return array<int, array{date_string: string, arabic_day: string, remaining: int, limit: int}>
     */
    public function getAvailableDatesSummary(Company $company, int $limit = 7): array
    {
        $tz = $this->getCompanyTimezone($company);
        $cursor = Carbon::now($tz)->startOfDay();
        $weekEnd = !$this->isNextWeekAllowed($company)
            ? $this->getCurrentWeekBounds($company)['end']
            : null;

        $available = [];
        for ($i = 0; $i < 30 && count($available) < $limit; $i++) {
            if ($weekEnd !== null && $cursor->gt($weekEnd)) {
                break;
            }

            $remaining = $this->getRemainingSlots($company, $cursor);
            if ($remaining > 0) {
                $available[] = [
                    'date_string' => $cursor->toDateString(),
                    'arabic_day' => $this->arabicDayName($cursor),
                    'remaining' => $remaining,
                    'limit' => $this->getDailyLimit($company, $cursor),
                ];
            }

            $cursor->addDay();
        }

        return $available;
    }

    public function arabicDayName(Carbon $date): string
    {
        return match ((int) $date->dayOfWeek) {
            0 => 'الأحد',
            1 => 'الإثنين',
            2 => 'الثلاثاء',
            3 => 'الأربعاء',
            4 => 'الخميس',
            5 => 'الجمعة',
            6 => 'السبت',
            default => '',
        };
    }

    /**
     * Parse an Arabic or numeric date expression into a Carbon date in the company's timezone.
     */
    public function parseArabicDate(string $text, string $timezone = 'Asia/Riyadh'): ?Carbon
    {
        $eastern = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $western = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $clean = str_replace($eastern, $western, trim($text));
        $now = Carbon::now($timezone)->startOfDay();

        // 1. Explicit YYYY-MM-DD or YYYY/MM/DD
        if (preg_match('/\b(20\d{2})[-\/](\d{1,2})[-\/](\d{1,2})\b/', $clean, $m)) {
            try {
                return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, $timezone)->startOfDay();
            } catch (\Throwable) {
            }
        }

        // 2. Explicit DD/MM/YYYY, DD-MM-YYYY, or unambiguous MM/DD/YYYY, MM-DD-YYYY
        if (preg_match('/\b(\d{1,2})[-\/](\d{1,2})[-\/](20\d{2})\b/', $clean, $m)) {
            $first = (int) $m[1];
            $second = (int) $m[2];
            $year = (int) $m[3];
            $day = 0;
            $month = 0;

            if ($first >= 1 && $first <= 31 && $second >= 1 && $second <= 12) {
                $day = $first;
                $month = $second;
            } elseif ($first >= 1 && $first <= 12 && $second >= 13 && $second <= 31) {
                $month = $first;
                $day = $second;
            }

            if ($day >= 1 && $month >= 1 && checkdate($month, $day, $year)) {
                try {
                    return Carbon::create($year, $month, $day, 0, 0, 0, $timezone)->startOfDay();
                } catch (\Throwable) {
                }
            }
        }

        // 3. Explicit DD/MM, DD-MM, or unambiguous MM/DD, MM-DD (e.g. "11-27")
        if (preg_match('/\b(\d{1,2})[-\/](\d{1,2})\b/', $clean, $m)) {
            $first = (int) $m[1];
            $second = (int) $m[2];
            $day = 0;
            $month = 0;

            if ($first >= 1 && $first <= 31 && $second >= 1 && $second <= 12) {
                $day = $first;
                $month = $second;
            } elseif ($first >= 1 && $first <= 12 && $second >= 13 && $second <= 31) {
                $month = $first;
                $day = $second;
            }

            if ($day >= 1 && $month >= 1) {
                $year = $now->year;
                if (!checkdate($month, $day, $year) && checkdate($month, $day, $year + 1)) {
                    $year++;
                }
                if (checkdate($month, $day, $year)) {
                    try {
                        $candidate = Carbon::create($year, $month, $day, 0, 0, 0, $timezone)->startOfDay();
                        if ($candidate->lt($now->copy()->subDays(60))) {
                            $candidate->addYear();
                        }
                        return $candidate;
                    } catch (\Throwable) {
                    }
                }
            }
        }

        $norm = $this->normalizeArabicText($clean);

        // 4. Explicit Arabic/English month-name dates (e.g., "28 نوفمبر", "28 نوفمبر 2026", "28 Nov")
        $monthMap = [
            'يناير' => 1,
            'جانفي' => 1,
            'january' => 1,
            'jan' => 1,
            'فبراير' => 2,
            'فيفري' => 2,
            'february' => 2,
            'feb' => 2,
            'مارس' => 3,
            'march' => 3,
            'mar' => 3,
            'ابريل' => 4,
            'افريل' => 4,
            'april' => 4,
            'apr' => 4,
            'مايو' => 5,
            'ماي' => 5,
            'may' => 5,
            'يونيو' => 6,
            'جوان' => 6,
            'june' => 6,
            'jun' => 6,
            'يوليو' => 7,
            'جويلية' => 7,
            'جويليه' => 7,
            'july' => 7,
            'jul' => 7,
            'اغسطس' => 8,
            'اوت' => 8,
            'august' => 8,
            'aug' => 8,
            'سبتمبر' => 9,
            'september' => 9,
            'sept' => 9,
            'sep' => 9,
            'اكتوبر' => 10,
            'october' => 10,
            'oct' => 10,
            'نوفمبر' => 11,
            'november' => 11,
            'nov' => 11,
            'ديسمبر' => 12,
            'december' => 12,
            'dec' => 12,
        ];
        $monthPattern = implode('|', array_keys($monthMap));
        if (preg_match('/\b(\d{1,2})\s+(?:من\s+)?(' . $monthPattern . ')(?:\s+(20\d{2}))?\b/ui', $norm, $mm)) {
            $day = (int) $mm[1];
            $month = $monthMap[$mm[2]] ?? 0;
            $hasExplicitYear = !empty($mm[3]);
            $year = $hasExplicitYear ? (int) $mm[3] : $now->year;
            if ($day >= 1 && $day <= 31 && $month >= 1 && $month <= 12 && checkdate($month, $day, $year)) {
                try {
                    $candidate = Carbon::create($year, $month, $day, 0, 0, 0, $timezone)->startOfDay();
                    if (!$hasExplicitYear && $candidate->lt($now->copy()->subDays(60))) {
                        $candidate->addYear();
                    }
                    return $candidate;
                } catch (\Throwable) {
                }
            }
        }

        // 5. Explicit day-of-month ONLY when preceded by تاريخ / بتاريخ / يوم (never bare numbers like age 28)
        if (preg_match('/(?:بتاريخ|تاريخ|يوم)\s*[:\-]?\s*(\d{1,2})(?!\s*[\/\-]\s*\d)(?!\s*(?:سنه|عام|ساعه|صباح|مساء|عصر|ظهر|ليل))/u', $norm, $dm)) {
            $day = (int) $dm[1];
            if ($day >= 1 && $day <= 31) {
                if (checkdate($now->month, $day, $now->year)) {
                    $candidate = Carbon::create($now->year, $now->month, $day, 0, 0, 0, $timezone)->startOfDay();
                    if ($candidate->gte($now)) {
                        return $candidate;
                    }
                }
                $nextMonth = $now->copy()->startOfMonth()->addMonth();
                if (checkdate($nextMonth->month, $day, $nextMonth->year)) {
                    return Carbon::create($nextMonth->year, $nextMonth->month, $day, 0, 0, 0, $timezone)->startOfDay();
                }
            }
        }

        // 6. Relative Arabic date terms
        if (preg_match('/(بعد بكره|بعد بكرا|بعد غد)/u', $norm)) {
            return $now->copy()->addDays(2);
        }
        if (preg_match('/(بكره|بكرا|غدا|tomorrow)/u', $norm)) {
            return $now->copy()->addDay();
        }
        if (preg_match('/\b(اليوم|today)\b/u', $norm)) {
            return $now->copy();
        }

        // 5. Arabic / English weekday names
        $weekdays = [
            0 => '/(الاحد|احد|\bsunday\b)/u',
            1 => '/(الاثنين|اثنين|\bmonday\b)/u',
            2 => '/(الثلاثاء|الثلاثا|ثلاثاء|\btuesday\b)/u',
            3 => '/(الاربعاء|الاربعا|اربعاء|\bwednesday\b)/u',
            4 => '/(الخميس|خميس|\bthursday\b)/u',
            5 => '/(الجمعه|جمعه|\bfriday\b)/u',
            6 => '/(السبت|سبت|\bsaturday\b)/u',
        ];

        foreach ($weekdays as $targetDow => $pattern) {
            if (preg_match($pattern, $norm)) {
                $daysAhead = ($targetDow - (int) $now->dayOfWeek + 7) % 7;
                if ($daysAhead === 0 && preg_match('/(الجاي|القادم|المقبل|next)/u', $norm)) {
                    $daysAhead = 7;
                }
                return $now->copy()->addDays($daysAhead);
            }
        }

        return null;
    }

    /**
     * Atomically create an appointment (enforcing duplicate prevention and daily capacity),
     * record notification, sync row to Google Sheet, and optionally alert reception.
     *
     * @return array{
     *   ok: bool,
     *   reason?: string,
     *   existing?: Appointment,
     *   requested_date?: Carbon,
     *   next_available?: array|null,
     *   appointment?: Appointment,
     *   sheet_synced?: bool
     * }
     */
    public function createAppointment(
        Company $company,
        Conversation $conversation,
        array $formData,
        Carbon $date,
        ?string $time = null,
        ?string $customerName = null,
        ?array $depositData = null,
        ?array $doctorSlot = null,
        ?int $requestedQueueNumber = null
    ): array {
        $tz = $this->getCompanyTimezone($company);
        $targetDate = $date->copy()->setTimezone($tz)->startOfDay();
        $dateString = $targetDate->toDateString();

        $txResult = DB::transaction(function () use ($company, $conversation, $formData, $targetDate, $dateString, $time, $customerName, $depositData, $doctorSlot, $requestedQueueNumber) {
            $doctorName = $doctorSlot['doctor_name'] ?? null;
            $shift = $doctorSlot['shift'] ?? null;

            if ($doctorName && $shift) {
                $conflict = $this->checkCustomerDailyShiftConflict($company, $conversation->customer_phone, $dateString, $shift);
                if ($conflict !== null) {
                    return [
                        'ok' => false,
                        'reason' => $conflict['reason'],
                        'existing' => $conflict['existing'],
                        'requested_date' => $targetDate,
                        'shift' => $shift,
                    ];
                }
            } else {
                $existing = $this->findActiveAppointment($company, $conversation->customer_phone);
                if ($existing) {
                    return [
                        'ok' => false,
                        'reason' => 'duplicate',
                        'existing' => $existing,
                    ];
                }
            }

            if ($this->isPastDate($company, $targetDate)) {
                return [
                    'ok' => false,
                    'reason' => 'past_date',
                    'requested_date' => $targetDate,
                    'next_available' => $this->findNextAvailableDate($company, Carbon::now($this->getCompanyTimezone($company))->startOfDay()),
                ];
            }

            if ($this->isSameDayBlocked($company, $targetDate)) {
                return [
                    'ok' => false,
                    'reason' => 'same_day_blocked',
                    'requested_date' => $targetDate,
                    'next_available' => $this->findNextAvailableDate($company, Carbon::now($this->getCompanyTimezone($company))->startOfDay()->addDay()),
                ];
            }

            $horizonRange = $this->getAllowedBookingDateRange($company);
            if (($horizonRange['mode'] ?? 'unlimited') !== 'unlimited' && !$this->isDateWithinHorizon($company, $targetDate)) {
                return [
                    'ok' => false,
                    'reason' => 'outside_horizon',
                    'requested_date' => $targetDate,
                    'max_date' => $horizonRange['max_date'],
                    'next_available' => $this->findNextAvailableDate($company, $horizonRange['min_date']),
                ];
            }

            if (($horizonRange['mode'] ?? 'unlimited') === 'unlimited' && $this->isDateBeyondCurrentWeek($company, $targetDate)) {
                return [
                    'ok' => false,
                    'reason' => 'next_week_blocked',
                    'requested_date' => $targetDate,
                    'week_end' => $this->getCurrentWeekBounds($company)['end'],
                    'next_available' => $this->findNextAvailableDate($company, Carbon::now($this->getCompanyTimezone($company))->startOfDay()),
                ];
            }

            $doctorName = $doctorSlot['doctor_name'] ?? null;
            $clinicSpecialty = $doctorSlot['clinic_specialty'] ?? null;
            $shift = $doctorSlot['shift'] ?? null;

            if ($doctorName && $shift) {
                // Check active doctor absence for this date & shift
                $hasActiveAbsence = DoctorAbsence::where('company_id', $company->id)
                    ->whereDate('absence_date', $dateString)
                    ->where('doctor_name', $doctorName)
                    ->where('shift', $shift)
                    ->whereIn('status', DoctorAbsence::ACTIVE_STATUSES)
                    ->exists();
                if ($hasActiveAbsence) {
                    return [
                        'ok' => false,
                        'reason' => 'doctor_absent',
                        'message' => "نعتذر منك، د. {$doctorName} اعتذر عن الحضور في هذه الفترة بتاريخ {$dateString}. يرجى اختيار موعد أو طبيب آخر.",
                        'requested_date' => $targetDate,
                        'doctor_name' => $doctorName,
                        'shift' => $shift,
                    ];
                }

                $slotCapacity = max(1, (int) ($doctorSlot['capacity'] ?? 15));
                $startFrom = $this->getEffectiveQueueStartFrom($company, $doctorName);

                if ($requestedQueueNumber !== null && $requestedQueueNumber >= 1) {
                    $alreadyTaken = Appointment::where('company_id', $company->id)
                        ->whereDate('appointment_date', $dateString)
                        ->where('doctor_name', $doctorName)
                        ->where('shift', $shift)
                        ->where('queue_number', $requestedQueueNumber)
                        ->whereIn('status', Appointment::ACTIVE_STATUSES)
                        ->lockForUpdate()
                        ->exists();

                    if ($alreadyTaken) {
                        return [
                            'ok' => false,
                            'reason' => 'queue_number_taken',
                            'message' => "الدور رقم #{$requestedQueueNumber} محجوز مسبقاً لهذا الطبيب في هذه الفترة.",
                        ];
                    }
                    $queueNumber = $requestedQueueNumber;
                } else {
                    $maxQueue = (int) Appointment::where('company_id', $company->id)
                        ->whereDate('appointment_date', $dateString)
                        ->where('doctor_name', $doctorName)
                        ->where('shift', $shift)
                        ->whereIn('status', Appointment::ACTIVE_STATUSES)
                        ->lockForUpdate()
                        ->max('queue_number');
                    $queueNumber = max($startFrom, $maxQueue + 1);

                    if ($queueNumber > $slotCapacity) {
                        return [
                            'ok' => false,
                            'reason' => 'doctor_slot_full',
                            'message' => "تم اكتمال عدد الحجوزات عند الدكتور {$doctorName} في هذا الموعد.",
                            'requested_date' => $targetDate,
                            'doctor_name' => $doctorName,
                            'shift' => $shift,
                        ];
                    }
                }
            } else {
                $startFrom = $this->getEffectiveQueueStartFrom($company);

                if ($requestedQueueNumber !== null && $requestedQueueNumber >= 1) {
                    $alreadyTaken = Appointment::where('company_id', $company->id)
                        ->whereDate('appointment_date', $dateString)
                        ->where('queue_number', $requestedQueueNumber)
                        ->whereIn('status', Appointment::ACTIVE_STATUSES)
                        ->lockForUpdate()
                        ->exists();

                    if ($alreadyTaken) {
                        return [
                            'ok' => false,
                            'reason' => 'queue_number_taken',
                            'message' => "الدور رقم #{$requestedQueueNumber} محجوز مسبقاً في هذا التاريخ.",
                        ];
                    }
                    $queueNumber = $requestedQueueNumber;
                } else {
                    if ($this->getRemainingSlots($company, $targetDate) <= 0) {
                        return [
                            'ok' => false,
                            'reason' => 'day_full',
                            'requested_date' => $targetDate,
                            'next_available' => $this->findNextAvailableDate($company, $targetDate->copy()->addDay()),
                        ];
                    }

                    $maxQueue = (int) Appointment::where('company_id', $company->id)
                        ->whereDate('appointment_date', $dateString)
                        ->whereIn('status', Appointment::ACTIVE_STATUSES)
                        ->lockForUpdate()
                        ->max('queue_number');
                    $queueNumber = max($startFrom, $maxQueue + 1);
                }
            }

            $bookingCode = 'BK-' . $company->id . '-' . $targetDate->format('md') . '-' . str_pad((string) $queueNumber, 2, '0', STR_PAD_LEFT);
            if (Appointment::where('booking_code', $bookingCode)->exists()) {
                $bookingCode .= '-' . strtoupper(Str::random(3));
            }

            $hasDeposit = !empty($depositData['required']);
            $approvalMode = (string) ($company->settings['booking_approval_mode'] ?? 'reception_approval');
            $initialStatus = ($hasDeposit || $approvalMode !== 'auto_confirm') ? 'pending' : 'approved';

            $fallbackConvName = trim((string) $conversation->customer_name);
            if (
                $fallbackConvName === ''
                || mb_strlen($fallbackConvName) > 50
                || preg_match('/(شكوى|شكوي|مشكلة|مشكله|تأخر|تاخر|المفروض|تردون|تذكير|\?|؟)/u', $fallbackConvName)
            ) {
                $fallbackConvName = 'عميل ' . $conversation->customer_phone;
            }

            $resolvedName = $customerName ?: $this->extractNameFromFormData($formData) ?: $fallbackConvName;
            if ($resolvedName && $resolvedName !== $conversation->customer_name && str_starts_with((string) $conversation->customer_name, 'عميل ')) {
                $conversation->update(['customer_name' => $resolvedName]);
            }

            $appointment = Appointment::create([
                'company_id' => $company->id,
                'conversation_id' => $conversation->id,
                'booking_code' => $bookingCode,
                'channel' => $conversation->channel ?: 'whatsapp',
                'customer_phone' => $conversation->customer_phone,
                'doctor_name' => $doctorName,
                'clinic_specialty' => $clinicSpecialty ?: null,
                'shift' => $shift,
                'customer_name' => $resolvedName,
                'appointment_date' => $dateString,
                'appointment_time' => $time,
                'queue_number' => $queueNumber,
                'form_data' => $formData,
                'deposit_required' => $hasDeposit,
                'deposit_type' => $hasDeposit ? ($depositData['type'] ?? null) : null,
                'deposit_amount' => $hasDeposit ? ($depositData['amount'] ?? null) : null,
                'deposit_currency' => $hasDeposit ? ($depositData['currency'] ?? null) : null,
                'deposit_status' => $hasDeposit ? ($depositData['status'] ?? 'submitted') : 'none',
                'deposit_reference' => $hasDeposit ? ($depositData['reference'] ?? null) : null,
                'deposit_receipt_path' => $hasDeposit ? ($depositData['receipt_path'] ?? null) : null,
                'deposit_receipt_mime' => $hasDeposit ? ($depositData['receipt_mime'] ?? null) : null,
                'deposit_submitted_at' => $hasDeposit ? Carbon::now() : null,
                'status' => $initialStatus,
                'approved_at' => $initialStatus === 'approved' ? Carbon::now() : null,
                'notified_status' => $initialStatus === 'approved' ? 'approved' : null,
                'customer_notified_at' => $initialStatus === 'approved' ? Carbon::now() : null,
            ]);

            $dayName = $this->arabicDayName($targetDate);
            $notifTitle = $hasDeposit
                ? "طلب حجز جديد مع إيصال عربون ({$bookingCode})"
                : ($initialStatus === 'approved'
                    ? "حجز مؤكد جديد ({$bookingCode})"
                    : "طلب حجز جديد بانتظار المراجعة ({$bookingCode})");
            $shiftText = $shift === 'morning' ? 'صباحاً' : ($shift === 'evening' ? 'مساءً' : '');
            $notifMsg = "العميل: {$resolvedName} ({$conversation->customer_phone})"
                . ($doctorName ? " | الطبيب: {$doctorName}" : '')
                . ($shiftText ? " ({$shiftText})" : '')
                . " | الموعد: {$dayName} {$dateString}"
                . ($time ? " الساعة {$time}" : '')
                . " | الدور #{$queueNumber}"
                . ($hasDeposit ? ' | مرفق إثبات العربون للمراجعة' : '');

            SystemNotification::create([
                'company_id' => $company->id,
                'title' => $notifTitle,
                'message' => $notifMsg,
                'type' => 'new_appointment',
                'data' => [
                    'appointment_id' => $appointment->id,
                    'booking_code' => $bookingCode,
                    'date' => $dateString,
                    'doctor_name' => $doctorName,
                    'shift' => $shift,
                    'queue_number' => $queueNumber,
                    'status' => $initialStatus,
                ],
            ]);

            return [
                'ok' => true,
                'appointment' => $appointment,
            ];
        });

        if (!$txResult['ok']) {
            return $txResult;
        }

        /** @var Appointment $appointment */
        $appointment = $txResult['appointment'];
        $sheetSynced = $this->syncAppointmentToSheet($appointment);

        $dayName = $this->arabicDayName($targetDate);
        $receptionText = "📋 *طلب حجز جديد في {$company->name}*\n"
            . "• الكود: *{$appointment->booking_code}*\n"
            . "• العميل: {$appointment->customer_name} ({$appointment->customer_phone})\n"
            . "• الموعد: {$dayName} {$dateString}" . ($time ? " — {$time}" : '') . "\n"
            . "• الدور: *#{$appointment->queue_number}*\n"
            . ($appointment->deposit_required ? "• العربون: *مرفق بانتظار المراجعة 🧾*\n" : '')
            . "• الحالة: {$appointment->statusLabelArabic()}";

        $this->channelService->notifyReception($company, $receptionText);

        return [
            'ok' => true,
            'appointment' => $appointment->fresh(),
            'sheet_synced' => $sheetSynced,
        ];
    }

    /**
     * Modify an existing active appointment (partial or full fields update).
     *
     * @return array{ok: bool, reason?: string, appointment?: Appointment, requested_date?: Carbon, next_available?: ?array}
     */
    public function updateAppointment(
        Appointment $appointment,
        ?Carbon $newDate = null,
        ?string $newTime = null,
        ?array $mergedFormData = null,
        ?string $newCustomerName = null
    ): array {
        $company = $appointment->company;
        if (!$company) {
            return ['ok' => false, 'reason' => 'company_not_found'];
        }

        $tz = $this->getCompanyTimezone($company);
        $currentDateStr = $appointment->appointment_date?->toDateString();
        $targetDate = $newDate ? $newDate->copy()->setTimezone($tz)->startOfDay() : null;
        $newDateStr = $targetDate?->toDateString();
        $dateChanged = $newDateStr !== null && $newDateStr !== $currentDateStr;

        $txResult = DB::transaction(function () use ($appointment, $company, $targetDate, $newDateStr, $dateChanged, $newTime, $mergedFormData, $newCustomerName) {
            $updates = [];

            if ($dateChanged && $targetDate && $newDateStr) {
                if ($this->isPastDate($company, $targetDate)) {
                    return [
                        'ok' => false,
                        'reason' => 'past_date',
                        'requested_date' => $targetDate,
                        'next_available' => $this->findNextAvailableDate($company, Carbon::now($this->getCompanyTimezone($company))->startOfDay()),
                    ];
                }

                if ($this->isSameDayBlocked($company, $targetDate)) {
                    return [
                        'ok' => false,
                        'reason' => 'same_day_blocked',
                        'requested_date' => $targetDate,
                        'next_available' => $this->findNextAvailableDate($company, Carbon::now($this->getCompanyTimezone($company))->startOfDay()->addDay()),
                    ];
                }

                if ($this->isDateBeyondCurrentWeek($company, $targetDate)) {
                    return [
                        'ok' => false,
                        'reason' => 'next_week_blocked',
                        'requested_date' => $targetDate,
                        'week_end' => $this->getCurrentWeekBounds($company)['end'],
                        'next_available' => $this->findNextAvailableDate($company, Carbon::now($this->getCompanyTimezone($company))->startOfDay()),
                    ];
                }

                if ($this->getRemainingSlots($company, $targetDate) <= 0) {
                    return [
                        'ok' => false,
                        'reason' => 'day_full',
                        'requested_date' => $targetDate,
                        'next_available' => $this->findNextAvailableDate($company, $targetDate->copy()->addDay()),
                    ];
                }

                $maxQueue = (int) Appointment::where('company_id', $company->id)
                    ->whereDate('appointment_date', $newDateStr)
                    ->where('id', '!=', $appointment->id)
                    ->max('queue_number');

                $updates['appointment_date'] = $newDateStr;
                $updates['queue_number'] = $maxQueue + 1;
            }

            if ($newTime !== null && trim($newTime) !== '') {
                $updates['appointment_time'] = trim($newTime);
            }

            if ($mergedFormData !== null) {
                $updates['form_data'] = $mergedFormData;
                $extractedName = $this->extractNameFromFormData($mergedFormData);
                if ($extractedName && !$newCustomerName) {
                    $newCustomerName = $extractedName;
                }
            }

            if ($newCustomerName !== null && trim($newCustomerName) !== '') {
                $updates['customer_name'] = trim($newCustomerName);
            }

            if (!empty($updates)) {
                $appointment->update($updates);
            }

            return [
                'ok' => true,
                'appointment' => $appointment->fresh(),
            ];
        });

        if (empty($txResult['ok'])) {
            return $txResult;
        }

        /** @var Appointment $updated */
        $updated = $txResult['appointment'];

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => "تعديل موعد ({$updated->booking_code})",
            'message' => "قام العميل {$updated->customer_name} ({$updated->customer_phone}) بتعديل موعده إلى "
                . ($updated->appointment_date?->toDateString() ?? '')
                . ($updated->appointment_time ? " الساعة {$updated->appointment_time}" : ''),
            'type' => 'appointment_updated',
            'data' => [
                'appointment_id' => $updated->id,
                'booking_code' => $updated->booking_code,
            ],
        ]);

        // Sync modified row cells back to Google Sheet when linked
        if ($updated->sheet_row_number) {
            try {
                $settings = is_array($company->settings) ? $company->settings : [];
                $sheetId = $this->sheetsService->extractSpreadsheetId(
                    $settings['booking_sheet_id'] ?? ($settings['booking_sheet_url'] ?? '')
                );
                if ($sheetId && $this->sheetsService->isConfigured()) {
                    $sheetTab = trim((string) ($settings['booking_sheet_tab'] ?? ''));
                    $schema = $this->refreshSheetHeaders($company);
                    $headers = $schema['all'] ?? [];
                    $rowValues = $this->buildSheetRowValues($updated, $headers, $schema['system_map'] ?? []);
                    foreach ($rowValues as $colIdx => $cellVal) {
                        $this->sheetsService->updateCell($sheetId, (int) $updated->sheet_row_number, $colIdx, (string) $cellVal, $sheetTab);
                    }
                    $updated->update(['sheet_synced_at' => Carbon::now()]);
                }
            } catch (\Throwable $e) {
                Log::warning("Failed syncing modified appointment {$updated->id} to Google Sheet: " . $e->getMessage());
            }
        }

        return [
            'ok' => true,
            'appointment' => $updated->fresh(),
        ];
    }

    /**
     * Append a newly created appointment row to the company's configured Google Sheet.
     */
    public function syncAppointmentToSheet(Appointment $appointment): bool
    {
        $company = $appointment->company;
        if (!$company) {
            return false;
        }

        $settings = is_array($company->settings) ? $company->settings : [];
        $sheetId = $this->sheetsService->extractSpreadsheetId(
            $settings['booking_sheet_id'] ?? ($settings['booking_sheet_url'] ?? '')
        );
        if (!$sheetId || !$this->sheetsService->isConfigured()) {
            return false;
        }

        $sheetTab = trim((string) ($settings['booking_sheet_tab'] ?? ''));
        $schema = $this->refreshSheetHeaders($company);
        $headers = $schema['all'] ?? [];
        if (empty($headers)) {
            return false;
        }

        $rowValues = $this->buildSheetRowValues($appointment, $headers, $schema['system_map'] ?? []);
        $rowNumber = $this->sheetsService->appendRow($sheetId, $rowValues, $sheetTab);

        if ($rowNumber === null) {
            return false;
        }

        $updates = ['sheet_synced_at' => Carbon::now()];
        if ($rowNumber > 0) {
            $updates['sheet_row_number'] = $rowNumber;
        }
        $appointment->update($updates);

        return true;
    }

    /**
     * Approve a pending appointment, update Google Sheet status cell, and notify customer once.
     */
    public function approveAppointment(Appointment $appointment, bool $syncToSheet = true): bool
    {
        $statusChanged = $appointment->status !== 'approved';
        $alreadyNotified = $appointment->notified_status === 'approved';

        $updates = [
            'status' => 'approved',
            'approved_at' => $appointment->approved_at ?: Carbon::now(),
            'rejection_reason' => null,
        ];
        if ($appointment->deposit_required) {
            $updates['deposit_status'] = 'verified';
        }
        $appointment->update($updates);

        if ($syncToSheet && $statusChanged) {
            $this->updateAppointmentStatusInSheet($appointment);
        }

        if (!$alreadyNotified) {
            $company = $appointment->company;
            $dateStr = $appointment->appointment_date?->toDateString() ?? '';
            $dayName = $appointment->appointment_date ? $this->arabicDayName($appointment->appointment_date) : '';

            $msg = "✅ *تم قبول وتأكيد موعدك في {$company->name}!*\n"
                . "• رقم الحجز: *{$appointment->booking_code}*\n";
            if ($appointment->doctor_name) {
                $msg .= "• الطبيب / العيادة: *{$appointment->doctor_name}*"
                    . ($appointment->clinic_specialty ? " ({$appointment->clinic_specialty})" : '') . "\n";
            }
            if ($appointment->shiftLabelArabic()) {
                $msg .= "• الفترة: *{$appointment->shiftLabelArabic()}*\n";
            }
            $msg .= "• اليوم والتاريخ: *{$dayName} ({$dateStr})*\n";
            if ($appointment->appointment_time) {
                $msg .= "• الوقت: *{$appointment->appointment_time}*\n";
            }
            $msg .= "• رقم الدور: *#{$appointment->queue_number}*\n";
            if ($appointment->deposit_required) {
                $msg .= "• العربون / الإيصال: *تمت المراجعة والتأكيد ✅*\n";
            }
            if ($company->address) {
                $msg .= "📍 الموقع: {$company->address}\n";
            }
            $msg .= "\nيسعدنا استقبالك ونتمنى لك دوام الصحة والعافية.";

            $this->channelService->sendToCustomer(
                $company,
                $appointment->customer_phone,
                $msg,
                $appointment->channel ?: 'whatsapp',
                $appointment->conversation
            );

            $appointment->update([
                'notified_status' => 'approved',
                'customer_notified_at' => Carbon::now(),
            ]);
        }

        return true;
    }

    /**
     * Reject an appointment, free the capacity slot, update Sheet, and notify customer once.
     */
    public function rejectAppointment(Appointment $appointment, ?string $reason = null, bool $syncToSheet = true): bool
    {
        $alreadyNotified = $appointment->notified_status === 'rejected';
        $cleanReason = trim((string) ($reason ?? ''));

        $rejectUpdates = [
            'status' => 'rejected',
            'rejected_at' => $appointment->rejected_at ?: Carbon::now(),
            'rejection_reason' => $cleanReason !== '' ? $cleanReason : null,
        ];
        if ($appointment->deposit_required) {
            $rejectUpdates['deposit_status'] = 'rejected';
        }
        $appointment->update($rejectUpdates);

        if ($syncToSheet) {
            $this->updateAppointmentStatusInSheet($appointment);
        }

        if (!$alreadyNotified) {
            $company = $appointment->company;
            $dateStr = $appointment->appointment_date?->toDateString() ?? '';
            $next = $appointment->appointment_date
                ? $this->findNextAvailableDate($company, $appointment->appointment_date->copy()->addDay())
                : null;

            $msg = "نعتذر منك، لم يتم قبول طلب الحجز (*{$appointment->booking_code}*) بتاريخ *{$dateStr}* في *{$company->name}*.";
            if ($cleanReason !== '') {
                $msg .= "\n• السبب: {$cleanReason}";
            }
            if ($next) {
                $msg .= "\n\n💡 أقرب موعد متاح حالياً هو *{$next['arabic_day']} ({$next['date_string']})*. يمكنك إرسال كلمة (حجز) لتسجيل موعد جديد.";
            }

            $this->channelService->sendToCustomer(
                $company,
                $appointment->customer_phone,
                $msg,
                $appointment->channel ?: 'whatsapp',
                $appointment->conversation
            );

            $appointment->update([
                'notified_status' => 'rejected',
                'customer_notified_at' => Carbon::now(),
            ]);
        }

        return true;
    }

    /**
     * Cancel an appointment (by customer in chat or by reception) and update Google Sheet.
     */
    public function cancelAppointment(Appointment $appointment, string $cancelledBy = 'customer', bool $syncToSheet = true): bool
    {
        $alreadyNotified = $appointment->notified_status === 'cancelled';

        $appointment->update([
            'status' => 'cancelled',
            'cancelled_at' => $appointment->cancelled_at ?: Carbon::now(),
        ]);

        if ($syncToSheet) {
            $this->updateAppointmentStatusInSheet($appointment);
        }

        if ($cancelledBy !== 'customer' && !$alreadyNotified) {
            $company = $appointment->company;
            $dateStr = $appointment->appointment_date?->toDateString() ?? '';
            $msg = "تم إلغاء حجزك رقم *{$appointment->booking_code}* بتاريخ *{$dateStr}* لدى *{$company->name}*. إذا رغبت في حجز موعد آخر أرسل (حجز) في أي وقت.";

            $this->channelService->sendToCustomer(
                $company,
                $appointment->customer_phone,
                $msg,
                $appointment->channel ?: 'whatsapp',
                $appointment->conversation
            );

            $appointment->update([
                'notified_status' => 'cancelled',
                'customer_notified_at' => Carbon::now(),
            ]);
        }

        return true;
    }

    /**
     * Two-way sync: read the company's Google Sheet and process any status changes made by reception directly in the Sheet.
     *
     * @return array{headers_count: int, approved: int, rejected: int, cancelled: int, skipped: bool}
     */
    public function syncCompanySheetStatuses(Company $company): array
    {
        $stats = ['headers_count' => 0, 'approved' => 0, 'rejected' => 0, 'cancelled' => 0, 'skipped' => false];
        $settings = is_array($company->settings) ? $company->settings : [];
        $sheetId = $this->sheetsService->extractSpreadsheetId(
            $settings['booking_sheet_id'] ?? ($settings['booking_sheet_url'] ?? '')
        );

        if (!$sheetId || !$this->sheetsService->isConfigured()) {
            $stats['skipped'] = true;
            return $stats;
        }

        $sheetTab = trim((string) ($settings['booking_sheet_tab'] ?? ''));
        $sheetData = $this->sheetsService->readAllRows($sheetId, $sheetTab);
        if (!$sheetData || empty($sheetData['headers'])) {
            $stats['skipped'] = true;
            return $stats;
        }

        $headers = $sheetData['headers'];
        $stats['headers_count'] = count($headers);

        $settings['booking_sheet_headers'] = $headers;
        $settings['booking_sheet_headers_synced_at'] = Carbon::now()->toIso8601String();
        $company->update(['settings' => $settings]);

        $classified = $this->sheetsService->classifyHeaders($headers);
        $systemMap = $classified['system_map'];

        if (!isset($systemMap['status'])) {
            return $stats;
        }

        $statusCol = $systemMap['status'];
        $codeCol = $systemMap['booking_code'] ?? null;
        $notesCol = $systemMap['admin_notes'] ?? null;

        foreach ($sheetData['rows'] as $rowNumber => $cells) {
            $rawStatus = trim((string) ($cells[$statusCol] ?? ''));
            if ($rawStatus === '') {
                continue;
            }

            $bookingCode = $codeCol !== null ? trim((string) ($cells[$codeCol] ?? '')) : '';
            $appointment = null;
            if ($bookingCode !== '') {
                $appointment = Appointment::where('company_id', $company->id)
                    ->where('booking_code', $bookingCode)
                    ->first();
            }
            if (!$appointment) {
                $appointment = Appointment::where('company_id', $company->id)
                    ->where('sheet_row_number', $rowNumber)
                    ->first();
            }
            if (!$appointment) {
                continue;
            }

            if (!$appointment->sheet_row_number) {
                $appointment->update(['sheet_row_number' => $rowNumber]);
            }

            $normStatus = $this->normalizeArabicText($rawStatus);
            if (preg_match('/^(مقبول|مؤكد|تم القبول|تم التاكيد|موافق|approved|confirmed|accepted)$/u', $normStatus)) {
                if ($appointment->status !== 'approved') {
                    $this->approveAppointment($appointment, syncToSheet: false);
                    $stats['approved']++;
                }
            } elseif (preg_match('/^(مرفوض|رفض|معتذر|rejected|declined)$/u', $normStatus)) {
                if ($appointment->status !== 'rejected') {
                    $reason = $notesCol !== null ? trim((string) ($cells[$notesCol] ?? '')) : null;
                    $this->rejectAppointment($appointment, $reason ?: null, syncToSheet: false);
                    $stats['rejected']++;
                }
            } elseif (preg_match('/^(ملغي|الغاء|تم الالغاء|cancelled|canceled)$/u', $normStatus)) {
                if ($appointment->status !== 'cancelled') {
                    $this->cancelAppointment($appointment, 'reception', syncToSheet: false);
                    $stats['cancelled']++;
                }
            }
        }

        return $stats;
    }

    protected function updateAppointmentStatusInSheet(Appointment $appointment): bool
    {
        $company = $appointment->company;
        if (!$company || !$appointment->sheet_row_number) {
            return false;
        }

        $settings = is_array($company->settings) ? $company->settings : [];
        $sheetId = $this->sheetsService->extractSpreadsheetId(
            $settings['booking_sheet_id'] ?? ($settings['booking_sheet_url'] ?? '')
        );
        if (!$sheetId || !$this->sheetsService->isConfigured()) {
            return false;
        }

        $sheetTab = trim((string) ($settings['booking_sheet_tab'] ?? ''));
        $schema = $this->refreshSheetHeaders($company);
        $systemMap = $schema['system_map'] ?? [];

        if (!isset($systemMap['status'])) {
            return false;
        }

        $updated = $this->sheetsService->updateCell(
            $sheetId,
            (int) $appointment->sheet_row_number,
            (int) $systemMap['status'],
            $appointment->statusLabelArabic(),
            $sheetTab
        );

        if ($updated && isset($systemMap['admin_notes']) && !empty($appointment->rejection_reason)) {
            $this->sheetsService->updateCell(
                $sheetId,
                (int) $appointment->sheet_row_number,
                (int) $systemMap['admin_notes'],
                (string) $appointment->rejection_reason,
                $sheetTab
            );
        }

        if ($updated) {
            $appointment->update(['sheet_synced_at' => Carbon::now()]);
        }

        return $updated;
    }

    protected function buildSheetRowValues(Appointment $appointment, array $headers, array $systemMap): array
    {
        $formData = is_array($appointment->form_data) ? $appointment->form_data : [];
        $indexToSysKey = array_flip($systemMap);
        $values = [];

        foreach ($headers as $idx => $header) {
            $headerLabel = trim((string) $header);
            if (isset($indexToSysKey[$idx])) {
                $sysKey = $indexToSysKey[$idx];
                $values[] = match ($sysKey) {
                    'booking_code' => $appointment->booking_code,
                    'queue_number' => (string) $appointment->queue_number,
                    'customer_phone' => $appointment->customer_phone,
                    'status' => $appointment->statusLabelArabic(),
                    'created_at' => $appointment->created_at?->format('Y-m-d H:i') ?? Carbon::now()->format('Y-m-d H:i'),
                    'admin_notes' => (string) ($appointment->rejection_reason ?? ''),
                    default => '',
                };
                continue;
            }

            if (array_key_exists($headerLabel, $formData)) {
                $values[] = (string) $formData[$headerLabel];
                continue;
            }

            // Fallback lookup by normalized label
            $normHeader = $this->normalizeArabicText($headerLabel);
            $matchedVal = null;
            foreach ($formData as $k => $v) {
                if ($this->normalizeArabicText((string) $k) === $normHeader) {
                    $matchedVal = (string) $v;
                    break;
                }
            }

            if ($matchedVal !== null) {
                $values[] = $matchedVal;
            } elseif (preg_match('/(اسم|الاسم|name)/u', $normHeader)) {
                $values[] = (string) ($appointment->customer_name ?? '');
            } elseif (preg_match('/(تاريخ|يوم|date|day)/u', $normHeader) && $appointment->appointment_date) {
                $values[] = $this->arabicDayName($appointment->appointment_date) . ' ' . $appointment->appointment_date->format('Y-m-d');
            } elseif (preg_match('/(وقت|ساعه|time)/u', $normHeader)) {
                $values[] = (string) ($appointment->appointment_time ?? '');
            } else {
                $values[] = '';
            }
        }

        return $values;
    }

    protected function extractNameFromFormData(array $formData): ?string
    {
        foreach ($formData as $k => $v) {
            $norm = $this->normalizeArabicText((string) $k);
            if (preg_match('/(اسم|الاسم|المريض|العميل|name)/u', $norm) && trim((string) $v) !== '') {
                return trim((string) $v);
            }
        }

        return null;
    }

    protected function normalizeArabicText(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/[إأآا]/u', 'ا', $text) ?? $text;
        $text = preg_replace('/[ةه]/u', 'ه', $text) ?? $text;
        $text = preg_replace('/[يى]/u', 'ي', $text) ?? $text;
        $text = preg_replace('/[\x{064B}-\x{0652}]/u', '', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }
}
