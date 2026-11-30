<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Message;
use App\Models\User;
use App\Services\AiChatService;
use App\Support\BookingSettings;
use App\Support\FeatureCatalog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WeeklyDoctorScheduleBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('GEMINI_API_KEY=');
        putenv('OPENAI_API_KEY=');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lastBotIntent(array $reply): ?string
    {
        $msg = Message::where('conversation_id', $reply['conversation_id'] ?? 0)
            ->where('sender', 'bot')
            ->latest('id')
            ->first();

        return is_array($msg?->metadata) ? ($msg->metadata['intent'] ?? null) : null;
    }

    private function createHeartCenterCompanyAndManager(array $settingsOverrides = []): array
    {
        $tpl = BookingSettings::heartCenterTemplate();

        $company = Company::create([
            'name' => 'مؤسسة القلب',
            'slug' => 'heart-center-' . uniqid(),
            'industry_type' => 'clinic',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments'],
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => array_merge([
                'timezone' => 'Asia/Aden',
                'booking_enabled' => true,
                'booking_approval_mode' => 'auto_confirm',
                'booking_notify_reception_whatsapp' => false,
                'booking_daily_limit' => 50,
                'booking_working_days' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'],
                'booking_allow_next_week' => false,
                'booking_allow_same_day' => true,
                'booking_horizon' => $tpl['horizon'],
                'booking_registration_window' => $tpl['registration_window'],
                'booking_schedule' => $tpl['schedule'],
                'booking_fields' => [
                    ['key' => 'customer_name', 'label' => 'الاسم', 'type' => 'name', 'required' => true, 'prompt' => ''],
                    ['key' => 'appointment_date', 'label' => 'التاريخ', 'type' => 'date', 'required' => true, 'prompt' => ''],
                    ['key' => 'appointment_time', 'label' => 'الوقت', 'type' => 'time', 'required' => true, 'prompt' => ''],
                ],
            ], $settingsOverrides),
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير مؤسسة القلب',
            'email' => 'heart-' . uniqid() . '@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        return [$company, $manager];
    }

    public function test_company_can_save_and_load_horizon_window_and_weekly_doctor_schedule(): void
    {
        [$company, $manager] = $this->createHeartCenterCompanyAndManager();
        $tpl = BookingSettings::heartCenterTemplate();

        $res = $this->actingAs($manager)->putJson('/api/company/booking-settings', [
            'booking_enabled' => true,
            'booking_approval_mode' => 'reception_approval',
            'booking_notify_reception_whatsapp' => false,
            'booking_daily_limit' => 30,
            'booking_working_days' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'],
            'horizon' => $tpl['horizon'],
            'registration_window' => $tpl['registration_window'],
            'schedule' => $tpl['schedule'],
        ]);

        $res->assertOk()
            ->assertJsonPath('horizon.mode', 'current_week_sat_thu')
            ->assertJsonPath('registration_window.enabled', true)
            ->assertJsonPath('registration_window.start_time', '09:00')
            ->assertJsonPath('registration_window.end_time', '12:00')
            ->assertJsonPath('schedule.enabled', true)
            ->assertJsonCount(11, 'schedule.doctors')
            ->assertJsonPath('schedule.doctors.0.name', 'د. سعيد وحدين')
            ->assertJsonPath('schedule.doctors.0.slots.sat.morning.capacity', 10)
            ->assertJsonPath('schedule.doctors.0.slots.sat.evening.capacity', 7);

        $getRes = $this->actingAs($manager)->getJson('/api/company/booking-settings');
        $getRes->assertOk()
            ->assertJsonCount(11, 'heart_center_template.schedule.doctors')
            ->assertJsonPath('schedule.doctors.1.name', 'د. آمنة سرور');
    }

    public function test_registration_window_blocks_outside_hours_and_honors_manual_force_open(): void
    {
        [$company] = $this->createHeartCenterCompanyAndManager();
        $ai = app(AiChatService::class);

        // Monday at 10:00 Aden time (window is only Saturday 09:00-12:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0, 'Asia/Aden'));
        $closedReply = $ai->handleCustomerMessage($company, '967700000111', 'أبغى أحجز موعد', 'whatsapp', 'أحمد');
        $this->assertEquals('booking_window_closed', $this->lastBotIntent($closedReply));
        $this->assertStringContainsString('مغلق', $closedReply['reply']);

        // Enable manual force_open while still Monday -> booking starts and lists doctors!
        $settings = $company->settings;
        $settings['booking_registration_window']['manual_override'] = 'force_open';
        $company->update(['settings' => $settings]);

        $openReply = $ai->handleCustomerMessage($company->fresh(), '967700000111', 'أبغى أحجز موعد', 'whatsapp', 'أحمد');
        $this->assertEquals('booking_select_doctor', $this->lastBotIntent($openReply));
        $this->assertStringContainsString('د. سعيد وحدين', $openReply['reply']);

        // Back to auto mode, on Saturday 10:15 Aden time -> open automatically!
        $settings['booking_registration_window']['manual_override'] = 'auto';
        $company->update(['settings' => $settings]);
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 15, 0, 'Asia/Aden'));

        $satOpenReply = $ai->handleCustomerMessage($company->fresh(), '967700000222', 'احجز لي', 'whatsapp', 'خالد');
        $this->assertEquals('booking_select_doctor', $this->lastBotIntent($satOpenReply));
    }

    public function test_weekly_doctor_shift_booking_independent_queues_horizon_and_csv_export(): void
    {
        // Set time to Saturday 2026-12-05 10:00 Asia/Aden (inside registration window)
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 0, 0, 'Asia/Aden'));

        $tpl = BookingSettings::heartCenterTemplate();
        // Set Dr. Saeed Wahdeen Saturday morning capacity = 1 so we test capacity exhaustion easily
        $tpl['schedule']['doctors'][0]['slots']['sat']['morning']['capacity'] = 1;

        [$company, $manager] = $this->createHeartCenterCompanyAndManager([
            'booking_schedule' => $tpl['schedule'],
        ]);

        $ai = app(AiChatService::class);

        // Customer 1 picks Doctor 1 -> Slot 1 (Sat morning) -> Name -> Booking created with queue #1
        $r1 = $ai->handleCustomerMessage($company, '967711111111', 'احجز موعد', 'whatsapp');
        $this->assertEquals('booking_select_doctor', $this->lastBotIntent($r1));

        $r2 = $ai->handleCustomerMessage($company, '967711111111', '1', 'whatsapp');
        $this->assertEquals('booking_select_slot', $this->lastBotIntent($r2));
        $this->assertStringContainsString('د. سعيد وحدين', $r2['reply']);
        $this->assertStringContainsString('الفترة الصباحية', $r2['reply']);

        $r3 = $ai->handleCustomerMessage($company, '967711111111', '1', 'whatsapp');
        $this->assertEquals('booking_collecting', $this->lastBotIntent($r3));

        $r4 = $ai->handleCustomerMessage($company, '967711111111', 'اسمي سالم محسن', 'whatsapp');
        $this->assertEquals('appointment_created', $this->lastBotIntent($r4));

        $appt1 = Appointment::where('company_id', $company->id)->where('customer_phone', '967711111111')->first();
        $this->assertNotNull($appt1);
        $this->assertEquals('د. سعيد وحدين', $appt1->doctor_name);
        $this->assertEquals('morning', $appt1->shift);
        $this->assertEquals('2026-12-05', $appt1->appointment_date->toDateString());
        $this->assertEquals(1, $appt1->queue_number);

        // Customer 2 picks Doctor 1 EVENING on the SAME Saturday -> must get independent queue #1!
        $b1 = $ai->handleCustomerMessage($company, '967722222222', 'احجز مع د. سعيد وحدين', 'whatsapp');
        $this->assertEquals('booking_select_slot', $this->lastBotIntent($b1));
        // Saturday morning (cap 1) is full so it should NOT be offered as available anymore!
        $this->assertStringNotContainsString('السبت (2026-12-05)* — الفترة الصباحية', $b1['reply']);

        // Customer 2 tries booking next week Saturday (2026-12-12) -> blocked by 1-week horizon!
        $bOut = $ai->handleCustomerMessage($company, '967722222222', '2026-12-12 المساء', 'whatsapp');
        $this->assertEquals('booking_outside_horizon', $this->lastBotIntent($bOut));

        // Customer 2 picks 2026-12-05 المساء (slot 1 now) and gives name
        $b2 = $ai->handleCustomerMessage($company, '967722222222', '2026-12-05 المساء', 'whatsapp');
        $this->assertEquals('booking_collecting', $this->lastBotIntent($b2));

        $b3 = $ai->handleCustomerMessage($company, '967722222222', 'اسمي فاطمة سالم', 'whatsapp');
        $this->assertEquals('appointment_created', $this->lastBotIntent($b3));

        $appt2 = Appointment::where('company_id', $company->id)->where('customer_phone', '967722222222')->first();
        $this->assertNotNull($appt2);
        $this->assertEquals('د. سعيد وحدين', $appt2->doctor_name);
        $this->assertEquals('evening', $appt2->shift);
        $this->assertEquals('2026-12-05', $appt2->appointment_date->toDateString());
        $this->assertEquals(1, $appt2->queue_number);

        // Verify Company API filtering by doctor & shift
        $listRes = $this->actingAs($manager)->getJson('/api/company/appointments?doctor=' . urlencode('د. سعيد وحدين') . '&shift=morning');
        $listRes->assertOk()
            ->assertJsonCount(1, 'appointments')
            ->assertJsonPath('appointments.0.customer_name', 'سالم محسن')
            ->assertJsonPath('appointments.0.shift', 'morning');

        // Verify CSV export endpoint works cleanly (must not hit /appointments/{id})
        $csvRes = $this->actingAs($manager)->get('/api/company/appointments/export-csv?shift=evening');
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $csvBody = $csvRes->getContent();
        $this->assertStringContainsString('فاطمة سالم', $csvBody);
        $this->assertStringNotContainsString('سالم محسن', $csvBody);
    }

    public function test_clean_clinic_preset_and_per_doctor_flexible_registration_window(): void
    {
        $clinicPreset = FeatureCatalog::presetFor('clinic');
        $this->assertEquals(['whatsapp'], $clinicPreset['channels']);
        $this->assertEquals(['appointments'], $clinicPreset['modules']);

        [$company, $manager] = $this->createHeartCenterCompanyAndManager();

        $payloadSchedule = [
            'enabled' => true,
            'default_slot_capacity' => 12,
            'shifts' => [
                'morning' => ['label' => 'الفترة الصباحية', 'default_time' => '08:00', 'end_time' => '12:00'],
                'evening' => ['label' => 'الفترة المسائية', 'default_time' => '16:00', 'end_time' => '20:00'],
            ],
            'doctors' => [
                [
                    'id' => 'doc_inherit',
                    'name' => 'د. سعيد وحدين',
                    'specialty' => 'أطفال',
                    'active' => true,
                    'registration_window' => ['mode' => 'inherit'],
                    'slots' => [
                        'mon' => [
                            'morning' => ['enabled' => true, 'capacity' => 10, 'start_time' => '08:30', 'end_time' => '11:30'],
                        ],
                    ],
                ],
                [
                    'id' => 'doc_flex',
                    'name' => 'د. أماني قندوس',
                    'specialty' => 'عيادة قلب',
                    'active' => true,
                    'registration_window' => [
                        'mode' => 'custom',
                        'days' => ['mon'],
                        'start_time' => '09:00',
                        'end_time' => '13:00',
                        'timezone' => 'Asia/Aden',
                        'manual_override' => 'auto',
                    ],
                    'slots' => [
                        'tue' => [
                            'morning' => ['enabled' => true, 'capacity' => 8, 'start_time' => '09:00', 'end_time' => '12:30'],
                        ],
                    ],
                ],
            ],
        ];

        $this->actingAs($manager)
            ->putJson('/api/company/clinic-doctors', ['schedule' => $payloadSchedule])
            ->assertOk()
            ->assertJsonPath('schedule.doctors.0.slots.mon.morning.start_time', '08:30')
            ->assertJsonPath('schedule.doctors.1.registration_window.mode', 'custom');

        $this->actingAs($manager)
            ->getJson('/api/company/clinic-doctors')
            ->assertOk()
            ->assertJsonPath('is_clinic', true)
            ->assertJsonCount(2, 'schedule.doctors');

        // Monday 10:00 Aden: clinic global window (Sat only) is closed, but doc_flex is open!
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0, 'Asia/Aden'));
        $ai = app(AiChatService::class);
        $freshCompany = $company->fresh();

        $r1 = $ai->handleCustomerMessage($freshCompany, '967733333333', 'أبغى أحجز', 'whatsapp');
        $this->assertEquals('booking_select_doctor', $this->lastBotIntent($r1));
        $this->assertStringContainsString('د. سعيد وحدين', $r1['reply']);
        $this->assertStringContainsString('التسجيل مغلق حالياً', $r1['reply']);

        // Picking inherit doctor whose window is closed rejects cleanly
        $r2 = $ai->handleCustomerMessage($freshCompany, '967733333333', 'د. سعيد وحدين', 'whatsapp');
        $this->assertEquals('booking_doctor_window_closed', $this->lastBotIntent($r2));

        // Picking custom flexible doctor opens and lists exact shift hours (09:00 - 12:30)
        $r3 = $ai->handleCustomerMessage($freshCompany, '967733333333', 'د. أماني قندوس', 'whatsapp');
        $this->assertEquals('booking_select_slot', $this->lastBotIntent($r3));
        $this->assertStringContainsString('09:00 - 12:30', $r3['reply']);
    }

    public function test_booking_with_doctor_and_available_times_question_locks_doctor_immediately(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 0, 0, 'Asia/Aden'));

        [$company] = $this->createHeartCenterCompanyAndManager([
            'booking_daily_limit' => 10,
        ]);

        $ai = app(AiChatService::class);

        // Scenario A: Combined booking + doctor + "ماهي الاوقات المتاحه" (like user's screenshot)
        $r1 = $ai->handleCustomerMessage(
            $company,
            '967744444444',
            'ابغا احجز موعد عند الدكتورة امنه سرور ماهي الاوقات المتاحه',
            'whatsapp'
        );
        $this->assertEquals('booking_select_slot', $this->lastBotIntent($r1));
        $this->assertStringContainsString('د. آمنة سرور', $r1['reply']);
        $this->assertStringContainsString('الثلاثاء', $r1['reply']);
        $this->assertStringNotContainsString('الأيام المتاحة للحجز في', $r1['reply']);

        // Next turn picks slot #1 directly without re-asking to pick doctor
        $r2 = $ai->handleCustomerMessage($company, '967744444444', '1', 'whatsapp');
        $this->assertEquals('booking_collecting', $this->lastBotIntent($r2));

        $r3 = $ai->handleCustomerMessage($company, '967744444444', 'اسمي محمد علي', 'whatsapp');
        $this->assertEquals('appointment_created', $this->lastBotIntent($r3));

        $appt = Appointment::where('company_id', $company->id)->where('customer_phone', '967744444444')->first();
        $this->assertNotNull($appt);
        $this->assertEquals('د. آمنة سرور', $appt->doctor_name);

        // Scenario B: Pure availability inquiry about Dr. Amna Sorour, then replying "1"
        $q1 = $ai->handleCustomerMessage(
            $company,
            '967755555555',
            'ماهي الاوقات المتاحة عند الدكتورة امنه سرور؟',
            'whatsapp'
        );
        $this->assertEquals('booking_doctor_available_slots', $this->lastBotIntent($q1));
        $this->assertStringContainsString('د. آمنة سرور', $q1['reply']);

        $q2 = $ai->handleCustomerMessage($company, '967755555555', '1', 'whatsapp');
        $this->assertEquals('booking_collecting', $this->lastBotIntent($q2));
    }

    public function test_patient_can_book_two_different_shifts_same_day_but_not_same_shift_or_third_booking(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 0, 0, 'Asia/Aden'));

        [$company] = $this->createHeartCenterCompanyAndManager();
        $ai = app(AiChatService::class);
        $phone = '967766666666';

        // 1. First booking: Dr. Amna Sorour in Saturday MORNING
        $a1 = $ai->handleCustomerMessage($company, $phone, 'أبغى أحجز عند د. آمنة سرور السبت الصباح', 'whatsapp');
        $this->assertEquals('booking_collecting', $this->lastBotIntent($a1));
        $a2 = $ai->handleCustomerMessage($company, $phone, 'اسمي حسن عبدالله', 'whatsapp');
        $this->assertEquals('appointment_created', $this->lastBotIntent($a2));
        $this->assertEquals(1, Appointment::where('company_id', $company->id)->where('customer_phone', $phone)->count());

        // 2. Same patient tries Dr. Saeed Wahdeen in Saturday MORNING (same shift) -> blocked!
        $bConflict = $ai->handleCustomerMessage($company, $phone, 'أبغى أحجز عند د. سعيد وحدين السبت الصباح', 'whatsapp');
        $this->assertEquals('customer_shift_conflict', $this->lastBotIntent($bConflict));
        $this->assertEquals(1, Appointment::where('company_id', $company->id)->where('customer_phone', $phone)->count());

        // 3. Same patient books Dr. Saeed Wahdeen in Saturday EVENING (different shift) -> succeeds!
        $bOk1 = $ai->handleCustomerMessage($company, $phone, 'طيب أبغى أحجز عند د. سعيد وحدين السبت المساء', 'whatsapp');
        $this->assertEquals('booking_collecting', $this->lastBotIntent($bOk1));
        $bOk2 = $ai->handleCustomerMessage($company, $phone, 'اسمي حسن عبدالله', 'whatsapp');
        $this->assertEquals('appointment_created', $this->lastBotIntent($bOk2));
        $this->assertEquals(2, Appointment::where('company_id', $company->id)->where('customer_phone', $phone)->count());

        // 4. Same patient tries a 3rd booking on the SAME Saturday (with Dr. Ajlan) -> blocked (daily limit = 2)!
        $cLimit = $ai->handleCustomerMessage($company, $phone, 'أبغى أحجز عند د. عجلان العجيلي السبت المساء', 'whatsapp');
        $this->assertEquals('customer_daily_limit', $this->lastBotIntent($cLimit));
        $this->assertEquals(2, Appointment::where('company_id', $company->id)->where('customer_phone', $phone)->count());
    }
}
