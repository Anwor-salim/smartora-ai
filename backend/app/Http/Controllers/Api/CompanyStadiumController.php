<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Company;
use App\Services\StadiumBookingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyStadiumController extends Controller
{
    protected function resolveCompany(Request $request): ?Company
    {
        $user = $request->user();
        if (!$user) {
            return null;
        }

        if ($user->isCompanyAdmin()) {
            return $user->company_id ? Company::find($user->company_id) : null;
        }

        return ($user->company_id ? Company::find($user->company_id) : null) ?? Company::first();
    }

    public function config(Request $request, StadiumBookingService $stadiumService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'industry_type' => $company->industry_type,
            ],
            'stadiums' => $stadiumService->getStadiums($company),
            'weekly_schedule' => $stadiumService->getWeeklySchedule($company),
            'deposit' => $stadiumService->getDepositConfig($company),
            'blocked_slots' => $stadiumService->getBlockedSlots($company),
        ]);
    }

    public function updateConfig(Request $request, StadiumBookingService $stadiumService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $validated = $request->validate([
            'stadiums' => 'required|array|min:1|max:30',
            'stadiums.*.name' => 'required|string|min:1|max:120',
            'stadiums.*.size' => 'nullable|string|max:60',
            'stadiums.*.price_1h' => 'required|numeric|min:0',
            'stadiums.*.price_2h' => 'required|numeric|min:0',
            'stadiums.*.is_active' => 'nullable|boolean',
            'weekly_schedule' => 'required|array',
            'weekly_schedule.*.enabled' => 'required|boolean',
            'weekly_schedule.*.open_hour' => 'required|integer|min:0|max:23',
            'weekly_schedule.*.close_hour' => 'required|integer|min:1|max:26',
            'deposit' => 'nullable|array',
            'deposit.enabled' => 'nullable|boolean',
            'deposit.amount' => 'nullable|numeric|min:0',
            'deposit.currency' => 'nullable|string|max:20',
            'deposit.instructions' => 'nullable|string|max:1500',
        ]);

        $settings = is_array($company->settings) ? $company->settings : [];
        $settings['stadiums'] = array_values(array_map(fn ($s) => [
            'name' => trim($s['name']),
            'size' => trim((string) ($s['size'] ?? 'سداسي')),
            'price_1h' => (float) $s['price_1h'],
            'price_2h' => (float) $s['price_2h'],
            'is_active' => array_key_exists('is_active', $s) ? (bool) $s['is_active'] : true,
        ], $validated['stadiums']));

        $weekly = [];
        for ($d = 0; $d <= 6; $d++) {
            $row = $validated['weekly_schedule'][(string) $d] ?? $validated['weekly_schedule'][$d] ?? ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25];
            $open = max(0, min(23, (int) ($row['open_hour'] ?? 16)));
            $close = max($open + 1, min(26, (int) ($row['close_hour'] ?? 25)));
            $weekly[(string) $d] = [
                'enabled' => (bool) ($row['enabled'] ?? true),
                'open_hour' => $open,
                'close_hour' => $close,
            ];
        }
        $settings['stadium_weekly_schedule'] = $weekly;

        if (isset($validated['deposit'])) {
            $settings['stadium_deposit'] = [
                'enabled' => !empty($validated['deposit']['enabled']),
                'amount' => isset($validated['deposit']['amount']) ? (float) $validated['deposit']['amount'] : null,
                'currency' => trim((string) ($validated['deposit']['currency'] ?? 'SAR')) ?: 'SAR',
                'instructions' => trim((string) ($validated['deposit']['instructions'] ?? '')),
            ];
        }

        $company->update(['settings' => $settings]);
        $fresh = $company->fresh();

        return response()->json([
            'message' => 'تم حفظ إعدادات الملاعب وساعات العمل بنجاح.',
            'stadiums' => $stadiumService->getStadiums($fresh),
            'weekly_schedule' => $stadiumService->getWeeklySchedule($fresh),
            'deposit' => $stadiumService->getDepositConfig($fresh),
        ]);
    }

    public function grid(Request $request, StadiumBookingService $stadiumService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $dateStr = $request->query('date', now()->toDateString());
        $date = Carbon::parse($dateStr)->startOfDay();

        return response()->json($stadiumService->getDailyGrid($company, $date));
    }

    public function toggleBlock(Request $request, StadiumBookingService $stadiumService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $validated = $request->validate([
            'stadium_name' => 'required|string|max:120',
            'date' => 'required|date',
            'time' => 'required|string|max:20',
        ]);

        $nowBlocked = $stadiumService->toggleBlockedSlot(
            $company,
            $validated['stadium_name'],
            Carbon::parse($validated['date'])->toDateString(),
            $validated['time']
        );

        return response()->json([
            'blocked' => $nowBlocked,
            'message' => $nowBlocked ? 'تم إغلاق الساعة للصيانة بنجاح.' : 'تم إعادة فتح الساعة للحجز بنجاح.',
            'blocked_slots' => $stadiumService->getBlockedSlots($company->fresh()),
        ]);
    }

    public function bookings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $baseQuery = Appointment::where('company_id', $company->id);
        $counts = [
            'all' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->where('status', 'pending')->count(),
            'approved' => (clone $baseQuery)->where('status', 'approved')->count(),
            'recurring' => (clone $baseQuery)->where('is_recurring', true)->whereNotIn('status', ['cancelled', 'rejected'])->count(),
        ];

        $query = Appointment::where('company_id', $company->id)
            ->orderByDesc('appointment_date')
            ->orderBy('appointment_time');

        $type = $request->query('type', 'all');
        if ($type === 'recurring') {
            $query->where('is_recurring', true);
        } elseif ($type === 'single') {
            $query->where(function ($q) {
                $q->where('is_recurring', false)->orWhereNull('is_recurring');
            });
        }

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($date = $request->query('date')) {
            $query->whereDate('appointment_date', $date);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('booking_code', 'like', "%{$search}%")
                    ->orWhere('recurring_group_id', 'like', "%{$search}%")
                    ->orWhere('stadium_name', 'like', "%{$search}%");
            });
        }

        $items = $query->limit(200)->get()->map(fn (Appointment $a) => [
            'id' => $a->id,
            'booking_code' => $a->booking_code,
            'stadium_name' => $a->stadium_name,
            'customer_name' => $a->customer_name,
            'customer_phone' => $a->customer_phone,
            'appointment_date' => $a->appointment_date?->toDateString(),
            'appointment_time' => $a->appointment_time,
            'duration_hours' => (int) ($a->duration_hours ?? 1),
            'is_recurring' => (bool) $a->is_recurring,
            'recurring_group_id' => $a->recurring_group_id,
            'status' => $a->status,
            'deposit_status' => $a->deposit_status,
            'deposit_amount' => $a->deposit_amount,
            'deposit_reference' => $a->deposit_reference,
            'channel' => $a->channel,
        ])->values();

        return response()->json([
            'bookings' => $items,
            'counts' => $counts,
        ]);
    }

    public function createBooking(Request $request, StadiumBookingService $stadiumService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|min:2|max:120',
            'customer_phone' => 'required|string|min:6|max:30',
            'appointment_date' => 'required|date',
            'appointment_time' => 'required|string|max:20',
            'duration_hours' => 'nullable|integer|in:1,2',
            'stadium_name' => 'nullable|string|max:120',
            'recurring_weeks' => 'nullable|integer|min:1|max:12',
            'is_recurring' => 'nullable|boolean',
            'skip_conflicts' => 'nullable|boolean',
            'status' => 'nullable|string|in:pending,approved',
        ]);

        $validated['channel'] = 'dashboard';
        $validated['status'] = $validated['status'] ?? 'approved';

        $result = $stadiumService->bookStadium($company, $validated);
        if (!$result['ok']) {
            return response()->json([
                'message' => $result['message'] ?? 'تعذر إنشاء الحجز.',
                'conflicts' => $result['conflicts'] ?? [],
            ], 422);
        }

        return response()->json([
            'message' => 'تم تسجيل حجز الملعب بنجاح.',
            'recurring_group_id' => $result['recurring_group_id'],
            'appointments' => $result['appointments'],
        ], 201);
    }

    public function updateBookingStatus(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $validated = $request->validate([
            'action' => 'required|in:confirm,approve,cancel,complete,cancel_group',
        ]);

        $apt = Appointment::where('company_id', $company->id)->find($id);
        if (!$apt) {
            return response()->json(['message' => 'الحجز غير موجود.'], 404);
        }

        $action = $validated['action'];
        if ($action === 'cancel_group' && $apt->recurring_group_id) {
            Appointment::where('company_id', $company->id)
                ->where('recurring_group_id', $apt->recurring_group_id)
                ->whereDate('appointment_date', '>=', now()->toDateString())
                ->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                ]);

            return response()->json(['message' => 'تم إلغاء الحجوزات القادمة في المجموعة الدائمة.']);
        }

        match ($action) {
            'confirm', 'approve' => $apt->update(['status' => 'approved', 'approved_at' => now()]),
            'cancel' => $apt->update(['status' => 'cancelled', 'cancelled_at' => now()]),
            'complete' => $apt->update(['status' => 'completed', 'completed_at' => now()]),
            default => null,
        };

        return response()->json([
            'message' => 'تم تحديث حالة الحجز بنجاح.',
            'status' => $apt->fresh()->status,
        ]);
    }

    public function renewGroup(Request $request, StadiumBookingService $stadiumService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $validated = $request->validate([
            'recurring_group_id' => 'required|string|max:40',
            'weeks' => 'nullable|integer|min:1|max:12',
        ]);

        $result = $stadiumService->renewRecurringGroup(
            $company,
            $validated['recurring_group_id'],
            (int) ($validated['weeks'] ?? 4)
        );

        if (!$result['ok']) {
            return response()->json([
                'message' => $result['message'] ?? 'تعذر تجديد الحجز الدائم.',
                'conflicts' => $result['conflicts'] ?? [],
            ], 422);
        }

        return response()->json([
            'message' => 'تم تجديد الحجز الدائم بنجاح.',
            'recurring_group_id' => $result['recurring_group_id'],
            'appointments' => $result['appointments'],
        ], 201);
    }
}
