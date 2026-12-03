<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\StadiumBookingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StadiumPortalController extends Controller
{
    protected function resolveActiveStadium(string $slug): ?Company
    {
        $company = Company::where('slug', trim($slug))->first();
        if (!$company || !$company->isSubscriptionActive()) {
            return null;
        }
        return $company;
    }

    public function slots(Request $request, string $slug, StadiumBookingService $stadiumService): JsonResponse
    {
        $company = $this->resolveActiveStadium($slug);
        if (!$company) {
            return response()->json(['message' => 'بوابة الملعب غير متاحة حالياً.'], 404);
        }

        $dateStr = $request->query('date', now()->toDateString());
        $duration = (int) $request->query('duration', 1);
        $stadiumName = $request->query('stadium');

        $date = Carbon::parse($dateStr)->startOfDay();
        $stadiums = $stadiumService->getStadiums($company);
        $slots = $stadiumService->getAvailableSlots($company, $date, $duration, $stadiumName);

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'industry_type' => $company->industry_type,
            ],
            'date' => $date->toDateString(),
            'duration_hours' => $duration === 2 ? 2 : 1,
            'stadiums' => $stadiums,
            'slots' => $slots,
        ]);
    }

    public function book(Request $request, string $slug, StadiumBookingService $stadiumService): JsonResponse
    {
        $company = $this->resolveActiveStadium($slug);
        if (!$company) {
            return response()->json(['message' => 'بوابة الملعب غير متاحة حالياً.'], 404);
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
        ]);

        $result = $stadiumService->bookStadium($company, $validated);
        if (!$result['ok']) {
            return response()->json([
                'message' => $result['message'] ?? 'تعذر إتمام الحجز.',
                'conflicts' => $result['conflicts'] ?? [],
            ], 422);
        }

        return response()->json([
            'message' => 'تم تسجيل حجز الملعب بنجاح.',
            'recurring_group_id' => $result['recurring_group_id'],
            'appointments' => collect($result['appointments'])->map(fn ($a) => [
                'id' => $a->id,
                'booking_code' => $a->booking_code,
                'appointment_date' => $a->appointment_date?->toDateString(),
                'appointment_time' => $a->appointment_time,
                'duration_hours' => $a->duration_hours,
                'stadium_name' => $a->stadium_name,
                'is_recurring' => (bool) $a->is_recurring,
            ])->values(),
        ], 201);
    }
}
