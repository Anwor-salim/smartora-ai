<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StadiumBookingTest extends TestCase
{
    use RefreshDatabase;

    private function createStadiumCompany(): Company
    {
        return Company::create([
            'name' => 'ملاعب الأبطال',
            'slug' => 'champions-stadium',
            'industry_type' => 'stadium',
            'subscription_ends_at' => Carbon::now()->addMonth(),
            'enabled_modules' => ['appointments'],
            'booking_settings' => [
                'enabled' => true,
                'stadiums' => [
                    ['name' => 'ملعب 1 سداسي', 'size' => 'سداسي', 'price_1h' => 100, 'price_2h' => 180],
                ],
                'stadium_weekly_schedule' => [
                    '1' => ['enabled' => true, 'open_hour' => 16, 'close_hour' => 20],
                ],
            ],
        ]);
    }

    public function test_consecutive_two_hour_slots_exclude_isolated_hours(): void
    {
        $company = $this->createStadiumCompany();
        $monday = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        // Book 17:00 for 1 hour (leaves 16:00 isolated, and 18:00-20:00 as 2 consecutive hours)
        $this->postJson("/api/stadium/{$company->slug}/book", [
            'customer_name' => 'أحمد',
            'customer_phone' => '770000111',
            'appointment_date' => $monday,
            'appointment_time' => '17:00',
            'duration_hours' => 1,
            'stadium_name' => 'ملعب 1 سداسي',
        ])->assertCreated();

        $res2h = $this->getJson("/api/stadium/{$company->slug}/slots?date={$monday}&duration=2&stadium=" . urlencode('ملعب 1 سداسي'));
        $res2h->assertOk();

        $starts = collect($res2h->json('slots'))->pluck('start_time')->all();
        $this->assertNotContains('16:00', $starts);
        $this->assertNotContains('17:00', $starts);
        $this->assertContains('18:00', $starts);
    }

    public function test_recurring_monthly_booking_creates_four_weekly_appointments(): void
    {
        $company = $this->createStadiumCompany();
        $monday = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        $res = $this->postJson("/api/stadium/{$company->slug}/book", [
            'customer_name' => 'فريق النجوم',
            'customer_phone' => '771234567',
            'appointment_date' => $monday,
            'appointment_time' => '18:00',
            'duration_hours' => 2,
            'stadium_name' => 'ملعب 1 سداسي',
            'recurring_weeks' => 4,
            'is_recurring' => true,
        ]);

        $res->assertCreated();
        $groupId = $res->json('recurring_group_id');
        $this->assertNotNull($groupId);
        $this->assertCount(4, $res->json('appointments'));
        $this->assertSame(4, Appointment::where('recurring_group_id', $groupId)->count());
    }

    public function test_recurring_booking_rejects_when_any_week_conflicts(): void
    {
        $company = $this->createStadiumCompany();
        $monday = Carbon::now()->next(Carbon::MONDAY);
        $week3 = $monday->copy()->addWeeks(2)->toDateString();

        // Occupy week 3 at 18:00
        $this->postJson("/api/stadium/{$company->slug}/book", [
            'customer_name' => 'حجز مسبق',
            'customer_phone' => '779999999',
            'appointment_date' => $week3,
            'appointment_time' => '18:00',
            'duration_hours' => 1,
            'stadium_name' => 'ملعب 1 سداسي',
        ])->assertCreated();

        // Try recurring 4 weeks at 18:00 for 2 hours -> must fail with 422
        $res = $this->postJson("/api/stadium/{$company->slug}/book", [
            'customer_name' => 'فريق النجوم',
            'customer_phone' => '771234567',
            'appointment_date' => $monday->toDateString(),
            'appointment_time' => '18:00',
            'duration_hours' => 2,
            'stadium_name' => 'ملعب 1 سداسي',
            'recurring_weeks' => 4,
            'is_recurring' => true,
        ]);

        $res->assertStatus(422)
            ->assertJsonPath('conflicts.0', $week3);
    }
}
