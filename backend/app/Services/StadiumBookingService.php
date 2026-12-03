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
    public function getStadiums(Company $company): array
    {
        $settings = (array) ($company->booking_settings ?? []);
        $stadiums = (array) ($settings['stadiums'] ?? []);
        if (!empty($stadiums)) {
            return array_values($stadiums);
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

    public function getDaySchedule(Company $company, int $dayOfWeek): array
    {
        $settings = (array) ($company->booking_settings ?? []);
        $weekly = (array) ($settings['stadium_weekly_schedule'] ?? []);
        $day = (array) ($weekly[(string) $dayOfWeek] ?? $weekly[$dayOfWeek] ?? []);

        return [
            'enabled' => array_key_exists('enabled', $day) ? (bool) $day['enabled'] : true,
            'open_hour' => isset($day['open_hour']) ? (int) $day['open_hour'] : 16,
            'close_hour' => isset($day['close_hour']) ? (int) $day['close_hour'] : 24,
        ];
    }

    public function getOccupiedHours(Company $company, Carbon $date, ?string $stadiumName = null): array
    {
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
            $startHour = $this->parseHour((string) $apt->appointment_time);
            if ($startHour === null) {
                continue;
            }
            $dur = max(1, (int) ($apt->duration_hours ?? 1));
            for ($i = 0; $i < $dur; $i++) {
                $occupied[$startHour + $i] = true;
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

        $open = max(0, min(23, $schedule['open_hour']));
        $close = max($open + 1, min(24, $schedule['close_hour']));
        $occupied = $this->getOccupiedHours($company, $date, $stadiumName);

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
                    'start_time' => sprintf('%02d:00', $h),
                    'end_time' => sprintf('%02d:00', $h + $durationHours === 24 ? 0 : $h + $durationHours),
                    'duration_hours' => $durationHours,
                    'label' => $this->formatHourRange($h, $h + $durationHours),
                ];
            }
        }

        return $slots;
    }

    public function bookStadium(Company $company, array $data): array
    {
        $durationHours = ((int) ($data['duration_hours'] ?? 1)) === 2 ? 2 : 1;
        $recurringWeeks = max(1, min(12, (int) ($data['recurring_weeks'] ?? 1)));
        $isRecurring = $recurringWeeks > 1 || !empty($data['is_recurring']);
        $stadiumName = $data['stadium_name'] ?? ($this->getStadiums($company)[0]['name'] ?? 'الملعب الرئيسي');
        $startDate = Carbon::parse($data['appointment_date'])->startOfDay();
        $startHour = $this->parseHour((string) ($data['appointment_time'] ?? ''));

        if ($startHour === null) {
            return ['ok' => false, 'message' => 'يرجى تحديد ساعة بداية صالحة للحجز (مثال: 20:00).'];
        }

        $targetDates = [];
        $conflicts = [];
        for ($w = 0; $w < $recurringWeeks; $w++) {
            $d = $startDate->copy()->addWeeks($w);
            $targetDates[] = $d;

            $occupied = $this->getOccupiedHours($company, $d, $stadiumName);
            for ($offset = 0; $offset < $durationHours; $offset++) {
                if (!empty($occupied[$startHour + $offset])) {
                    $conflicts[] = $d->toDateString();
                    break;
                }
            }
        }

        if (!empty($conflicts)) {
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

        $groupId = $isRecurring ? 'REC-' . strtoupper(Str::random(6)) : null;
        $created = [];

        DB::transaction(function () use ($company, $conversation, $targetDates, $data, $stadiumName, $startHour, $durationHours, $isRecurring, $groupId, $phone, &$created) {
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
                    'appointment_time' => sprintf('%02d:00', $startHour),
                    'duration_hours' => $durationHours,
                    'is_recurring' => $isRecurring,
                    'recurring_group_id' => $groupId,
                    'status' => 'pending',
                    'form_data' => $data['form_data'] ?? null,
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
            'appointments' => $created,
        ];
    }

    private function parseHour(string $time): ?int
    {
        $time = trim($time);
        if (preg_match('/^(\d{1,2})(?::\d{2})?/', $time, $m)) {
            $h = (int) $m[1];
            return ($h >= 0 && $h <= 23) ? $h : null;
        }
        return null;
    }

    private function formatHourRange(int $start, int $end): string
    {
        return $this->formatHour($start) . ' - ' . $this->formatHour($end);
    }

    private function formatHour(int $h): string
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
