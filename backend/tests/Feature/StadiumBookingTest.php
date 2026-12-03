<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\AiChatService;
use App\Services\AutomationService;
use App\Support\FeatureCatalog;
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
            'status' => 'active',
            'subscription_expires_at' => Carbon::now()->addMonth(),
            'enabled_modules' => ['stadium_booking', 'leads', 'complaints'],
            'settings' => [
                'stadiums' => [
                    ['name' => 'ملعب 1 سداسي', 'size' => 'سداسي', 'price_1h' => 100, 'price_2h' => 180, 'is_active' => true],
                ],
                'stadium_weekly_schedule' => [
                    '0' => ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25],
                    '1' => ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25],
                    '2' => ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25],
                    '3' => ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25],
                    '4' => ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25],
                    '5' => ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25],
                    '6' => ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25],
                ],
                'stadium_deposit' => [
                    'enabled' => false,
                    'amount' => 50,
                    'currency' => 'SAR',
                    'instructions' => '',
                ],
            ],
        ]);
    }

    public function test_stadium_industry_uses_stadium_booking_module_not_appointments(): void
    {
        $preset = FeatureCatalog::industries()['stadium'];

        $this->assertContains('stadium_booking', $preset['modules']);
        $this->assertNotContains('appointments', $preset['modules']);
    }

    public function test_company_can_save_stadiums_midnight_schedule_and_deposit_settings(): void
    {
        $company = $this->createStadiumCompany();
        $admin = User::create([
            'company_id' => $company->id,
            'name' => 'مدير الملعب',
            'email' => 'stadium@example.com',
            'password' => 'password123',
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        $weekly = [];
        for ($d = 0; $d <= 6; $d++) {
            $weekly[(string) $d] = ['enabled' => true, 'open_hour' => 16, 'close_hour' => 25];
        }

        $res = $this->actingAs($admin)->putJson('/api/company/stadiums/config', [
            'stadiums' => [
                ['name' => 'ملعب VIP', 'size' => 'ثماني', 'price_1h' => 150, 'price_2h' => 280, 'is_active' => true],
            ],
            'weekly_schedule' => $weekly,
            'deposit' => [
                'enabled' => true,
                'amount' => 75,
                'currency' => 'SAR',
                'instructions' => 'حوالة بنكية',
            ],
        ]);

        $res->assertOk()
            ->assertJsonPath('stadiums.0.name', 'ملعب VIP')
            ->assertJsonPath('weekly_schedule.0.close_hour', 25)
            ->assertJsonPath('deposit.enabled', true);

        $fresh = $company->fresh();
        $this->assertSame('ملعب VIP', $fresh->settings['stadiums'][0]['name']);
        $this->assertSame(25, $fresh->settings['stadium_weekly_schedule']['0']['close_hour']);
    }

    public function test_maintenance_block_updates_grid_and_excludes_1h_and_2h_slots(): void
    {
        $company = $this->createStadiumCompany();
        $admin = User::create([
            'company_id' => $company->id,
            'name' => 'مدير الملعب',
            'email' => 'stadium2@example.com',
            'password' => 'password123',
            'role' => 'company_admin',
            'status' => 'active',
        ]);
        $monday = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        // Block 17:00 for maintenance
        $this->actingAs($admin)->postJson('/api/company/stadiums/block-slot', [
            'stadium_name' => 'ملعب 1 سداسي',
            'date' => $monday,
            'time' => '17:00',
        ])->assertOk()->assertJsonPath('blocked', true);

        // Verify grid marks 17:00 as blocked
        $grid = $this->actingAs($admin)->getJson("/api/company/stadiums/grid?date={$monday}");
        $grid->assertOk();
        $row17 = collect($grid->json('rows'))->firstWhere('time', '17:00');
        $this->assertSame('blocked', $row17['cells']['ملعب 1 سداسي']['status']);

        // Verify 1h slots exclude 17:00, and 2h slots exclude 16:00 and 17:00
        $res1h = $this->getJson("/api/stadium/{$company->slug}/slots?date={$monday}&duration=1&stadium=" . urlencode('ملعب 1 سداسي'));
        $starts1h = collect($res1h->json('slots'))->pluck('start_time')->all();
        $this->assertNotContains('17:00', $starts1h);

        $res2h = $this->getJson("/api/stadium/{$company->slug}/slots?date={$monday}&duration=2&stadium=" . urlencode('ملعب 1 سداسي'));
        $starts2h = collect($res2h->json('slots'))->pluck('start_time')->all();
        $this->assertNotContains('16:00', $starts2h);
        $this->assertNotContains('17:00', $starts2h);
        $this->assertContains('18:00', $starts2h);
    }

    public function test_consecutive_two_hour_slots_exclude_isolated_hours(): void
    {
        $company = $this->createStadiumCompany();
        $monday = Carbon::now()->next(Carbon::MONDAY)->toDateString();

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

    public function test_recurring_monthly_booking_creates_renewals_and_rejects_conflicts(): void
    {
        $company = $this->createStadiumCompany();
        $admin = User::create([
            'company_id' => $company->id,
            'name' => 'مدير الملعب',
            'email' => 'stadium3@example.com',
            'password' => 'password123',
            'role' => 'company_admin',
            'status' => 'active',
        ]);
        $monday = Carbon::now()->next(Carbon::MONDAY);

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

        $res->assertCreated();
        $groupId = $res->json('recurring_group_id');
        $this->assertNotNull($groupId);
        $this->assertCount(4, $res->json('appointments'));
        $this->assertSame(4, Appointment::where('recurring_group_id', $groupId)->count());

        // Attempting overlapping recurring booking at 19:00 on week 3 must reject with 422 + conflicts
        $conflictRes = $this->postJson("/api/stadium/{$company->slug}/book", [
            'customer_name' => 'فريق آخر',
            'customer_phone' => '779999999',
            'appointment_date' => $monday->toDateString(),
            'appointment_time' => '19:00',
            'duration_hours' => 1,
            'stadium_name' => 'ملعب 1 سداسي',
            'recurring_weeks' => 4,
            'is_recurring' => true,
        ]);
        $conflictRes->assertStatus(422)
            ->assertJsonPath('conflicts.0', $monday->toDateString());

        // Renew recurring group creates 4 additional weekly appointments starting week 5
        $renewRes = $this->actingAs($admin)->postJson('/api/company/stadiums/bookings/renew-group', [
            'recurring_group_id' => $groupId,
            'weeks' => 4,
        ]);
        $renewRes->assertCreated();
        $newGroupId = $renewRes->json('recurring_group_id');
        $this->assertNotSame($groupId, $newGroupId);
        $this->assertSame(4, Appointment::where('recurring_group_id', $newGroupId)->count());
    }

    public function test_whatsapp_bot_flow_books_consecutive_hours_without_clinic_engine(): void
    {
        $company = $this->createStadiumCompany();
        /** @var AiChatService $ai */
        $ai = app(AiChatService::class);
        $monday = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        // 1. Customer asks to book for a date
        $r1 = $ai->handleCustomerMessage($company, '96777111222', "أبغى أحجز ملعب يوم {$monday}", 'whatsapp', 'ياسر');
        $this->assertSame('stadium_booking_engine', $r1['engine']);
        $this->assertStringContainsString('ساعة واحدة', $r1['reply']);
        $this->assertStringContainsString('ساعتان متتاليتان', $r1['reply']);

        // 2. Customer selects 2 consecutive hours -> bot lists available consecutive slots
        $r2 = $ai->handleCustomerMessage($company, '96777111222', 'ساعتين', 'whatsapp', 'ياسر');
        $this->assertSame('stadium_booking_engine', $r2['engine']);
        $this->assertStringContainsString('ساعتان متتاليتان', $r2['reply']);

        // 3. Customer picks option 1 -> creates appointment
        $r3 = $ai->handleCustomerMessage($company, '96777111222', '1', 'whatsapp', 'ياسر');
        $this->assertSame('stadium_booking_engine', $r3['engine']);
        $this->assertStringContainsString('تم تأكيد حجز الملعب بنجاح', $r3['reply']);
        $this->assertDatabaseHas('appointments', [
            'company_id' => $company->id,
            'customer_name' => 'ياسر',
            'duration_hours' => 2,
            'stadium_name' => 'ملعب 1 سداسي',
        ]);
    }

    public function test_two_day_advance_renewal_reminder_fires_for_recurring_group(): void
    {
        $company = $this->createStadiumCompany();
        $lastDate = Carbon::now('Asia/Riyadh')->addDays(2)->toDateString();

        Appointment::create([
            'company_id' => $company->id,
            'booking_code' => 'APT-REC1',
            'channel' => 'whatsapp',
            'customer_phone' => '967770000111',
            'customer_name' => 'كابتن عمر',
            'stadium_name' => 'ملعب 1 سداسي',
            'appointment_date' => $lastDate,
            'appointment_time' => '20:00',
            'duration_hours' => 2,
            'is_recurring' => true,
            'recurring_group_id' => 'REC-TEST99',
            'status' => 'approved',
        ]);

        /** @var AutomationService $automation */
        $automation = app(AutomationService::class);
        $counts = $automation->processDueReminders($company);

        $this->assertSame(1, $counts['stadium_renewals']);
        $this->assertNotNull(Appointment::where('recurring_group_id', 'REC-TEST99')->first()->renewal_reminder_sent_at);
        $this->assertDatabaseHas('system_notifications', [
            'company_id' => $company->id,
            'type' => 'stadium_renewal_due',
        ]);
    }
}
