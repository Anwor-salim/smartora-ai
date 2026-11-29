<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\User;
use App\Services\AiChatService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookingDepositAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('GEMINI_API_KEY=');
        putenv('OPENAI_API_KEY=');
    }

    public function test_booking_settings_save_structured_fields_and_deposit_config(): void
    {
        $company = Company::create([
            'name' => 'منتجع الواحة',
            'slug' => 'oasis-resort',
            'industry_type' => 'hotel',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments'],
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير المنتجع',
            'email' => 'oasis@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        $this->actingAs($manager)
            ->putJson('/api/company/booking-settings', [
                'booking_enabled' => true,
                'booking_approval_mode' => 'reception_approval',
                'booking_notify_reception_whatsapp' => false,
                'booking_daily_limit' => 12,
                'booking_working_days' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'],
                'collection_mode' => 'step_by_step',
                'welcome_message' => 'مرحباً بك في منتجع الواحة!',
                'fields' => [
                    ['key' => 'customer_name', 'label' => 'الاسم الكامل', 'type' => 'name', 'required' => true, 'prompt' => 'مثال: خالد سعيد'],
                    ['key' => 'appointment_date', 'label' => 'تاريخ الموعد', 'type' => 'date', 'required' => true, 'prompt' => 'مثال: غداً'],
                    ['key' => 'appointment_time', 'label' => 'الوقت المفضل', 'type' => 'time', 'required' => true, 'prompt' => 'مثال: 5 مساءً'],
                    ['key' => 'notes', 'label' => 'ملاحظات إضافية', 'type' => 'text', 'required' => false, 'prompt' => 'اختياري'],
                ],
                'deposit' => [
                    'enabled' => true,
                    'type' => 'receipt_image',
                    'amount' => 100,
                    'currency' => 'ر.س',
                    'instructions' => 'مصرف الراجحي — آيبان SA123456',
                    'prompt' => '',
                ],
            ])
            ->assertStatus(200);

        $this->actingAs($manager)
            ->getJson('/api/company/booking-settings')
            ->assertStatus(200)
            ->assertJsonPath('booking_enabled', true)
            ->assertJsonPath('collection_mode', 'step_by_step')
            ->assertJsonPath('welcome_message', 'مرحباً بك في منتجع الواحة!')
            ->assertJsonPath('deposit.enabled', true)
            ->assertJsonPath('deposit.type', 'receipt_image')
            ->assertJsonPath('deposit.amount', 100)
            ->assertJsonCount(4, 'fields');
    }

    public function test_booking_flow_requires_receipt_image_stores_it_and_admin_can_approve_or_reject_with_reason(): void
    {
        Storage::fake('local');

        $fakePng = "\x89PNG\r\n\x1a\nFAKE_RECEIPT_IMAGE_BYTES";
        Http::fake([
            '*/api/files/receipt1.png' => Http::response($fakePng, 200, ['Content-Type' => 'image/png']),
            '*/api/files/receipt2.png' => Http::response($fakePng, 200, ['Content-Type' => 'image/png']),
            '*/api/sendText' => Http::response(['id' => 'wa_ok'], 200),
        ]);

        $company = Company::create([
            'name' => 'عيادة النخبة',
            'slug' => 'elite-booking',
            'industry_type' => 'clinic',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments'],
            'whatsapp_provider' => 'waha',
            'whatsapp_session_status' => 'connected',
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => [
                'timezone' => 'Asia/Riyadh',
                'booking_enabled' => true,
                'booking_approval_mode' => 'auto_confirm',
                'booking_working_days' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'],
                'booking_daily_limit' => 20,
                'booking_deposit' => [
                    'enabled' => true,
                    'type' => 'receipt_image',
                    'amount' => 50,
                    'currency' => 'ر.س',
                    'instructions' => 'آيبان SA123',
                ],
            ],
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير العيادة',
            'email' => 'elite@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        /** @var AiChatService $ai */
        $ai = app(AiChatService::class);
        $custPhone1 = '967771110001';

        // 1. Customer sends booking details -> bot asks for deposit & receipt image (no appointment yet)
        $r1 = $ai->handleCustomerMessage($company, $custPhone1, "أبغى أحجز\nالاسم: أحمد سالم\nالتاريخ: غداً\nالوقت: 5 مساءً");
        $this->assertStringContainsString('50 ر.س', $r1['reply']);
        $this->assertStringContainsString('آيبان SA123', $r1['reply']);
        $this->assertEquals(0, Appointment::where('company_id', $company->id)->count());

        // 2. Customer replies text without attaching image -> bot reminds them to send receipt photo
        $r2 = $ai->handleCustomerMessage($company, $custPhone1, 'حولت المبلغ الآن');
        $this->assertStringContainsString('صورة الإيصال', $r2['reply']);
        $this->assertEquals(0, Appointment::where('company_id', $company->id)->count());

        // 3. Customer sends WAHA image webhook -> receipt stored and appointment created pending review
        $this->postJson('/api/webhook/waha', [
            'event' => 'message',
            'session' => "company_{$company->id}",
            'payload' => [
                'from' => "{$custPhone1}@c.us",
                'fromMe' => false,
                'hasMedia' => true,
                'type' => 'image',
                'caption' => 'مرفق إيصال التحويل',
                'media' => [
                    'url' => '/api/files/receipt1.png',
                    'mimetype' => 'image/png',
                ],
            ],
        ])->assertStatus(200)->assertJsonPath('status', 'success');

        $appt1 = Appointment::where('company_id', $company->id)->firstOrFail();
        $this->assertEquals('pending', $appt1->status);
        $this->assertTrue($appt1->deposit_required);
        $this->assertEquals('submitted', $appt1->deposit_status);
        $this->assertNotNull($appt1->deposit_receipt_path);
        Storage::disk('local')->assertExists($appt1->deposit_receipt_path);

        // Signed receipt URL serves 200 while tampered hash returns 403
        $signedUrl = $appt1->receiptSignedUrl();
        $this->assertNotNull($signedUrl);
        $this->get($signedUrl)->assertStatus(200);
        $this->get("/api/booking-receipts/{$appt1->id}/invalidhash")->assertStatus(403);

        // Company API lists deposit info & counts
        $this->actingAs($manager)
            ->getJson('/api/company/appointments')
            ->assertStatus(200)
            ->assertJsonPath('counts.awaiting_receipt', 1)
            ->assertJsonPath('appointments.0.deposit_status', 'submitted');

        // 4. Admin approves booking -> status approved + deposit verified
        $this->actingAs($manager)
            ->postJson("/api/company/appointments/{$appt1->id}/approve")
            ->assertStatus(200);

        $appt1->refresh();
        $this->assertEquals('approved', $appt1->status);
        $this->assertEquals('verified', $appt1->deposit_status);

        // 5. Second customer uploads receipt, Admin rejects with reason -> deposit rejected + reason stored
        $custPhone2 = '967771110002';
        $ai->handleCustomerMessage($company, $custPhone2, "أبغى أحجز\nالاسم: سارة علي\nالتاريخ: غداً\nالوقت: 6 مساءً");
        $this->postJson('/api/webhook/waha', [
            'event' => 'message',
            'session' => "company_{$company->id}",
            'payload' => [
                'from' => "{$custPhone2}@c.us",
                'fromMe' => false,
                'hasMedia' => true,
                'type' => 'image',
                'media' => [
                    'url' => '/api/files/receipt2.png',
                    'mimetype' => 'image/png',
                ],
            ],
        ])->assertStatus(200);

        $appt2 = Appointment::where('customer_phone', $custPhone2)->firstOrFail();

        $this->actingAs($manager)
            ->postJson("/api/company/appointments/{$appt2->id}/reject", [
                'reason' => 'الإيصال غير واضح',
            ])
            ->assertStatus(200);

        $appt2->refresh();
        $this->assertEquals('rejected', $appt2->status);
        $this->assertEquals('rejected', $appt2->deposit_status);
        $this->assertEquals('الإيصال غير واضح', $appt2->rejection_reason);
    }

    public function test_booking_step_by_step_and_transfer_reference_deposit_flow(): void
    {
        $company = Company::create([
            'name' => 'مركز الصيانة',
            'slug' => 'fix-center',
            'industry_type' => 'services',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments'],
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => [
                'timezone' => 'Asia/Riyadh',
                'booking_enabled' => true,
                'booking_collection_mode' => 'step_by_step',
                'booking_working_days' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'],
                'booking_daily_limit' => 15,
                'booking_fields' => [
                    ['key' => 'customer_name', 'label' => 'الاسم', 'type' => 'name', 'required' => true, 'prompt' => 'اسمك الثلاثي'],
                    ['key' => 'appointment_date', 'label' => 'التاريخ', 'type' => 'date', 'required' => true, 'prompt' => 'مثال: غداً'],
                    ['key' => 'appointment_time', 'label' => 'الوقت', 'type' => 'time', 'required' => false, 'prompt' => 'اختياري'],
                ],
                'booking_deposit' => [
                    'enabled' => true,
                    'type' => 'transfer_reference',
                    'amount' => 30,
                    'currency' => 'ر.س',
                    'instructions' => 'حوالة سريعة إلى 0555000111',
                ],
            ],
        ]);

        /** @var AiChatService $ai */
        $ai = app(AiChatService::class);
        $phone = '967771119999';

        $step1 = $ai->handleCustomerMessage($company, $phone, 'أبغى أحجز');
        $this->assertStringContainsString('الاسم', $step1['reply']);

        $step2 = $ai->handleCustomerMessage($company, $phone, 'فهد القحطاني');
        $this->assertStringContainsString('التاريخ', $step2['reply']);

        // Optional time field skipped cleanly -> moves straight to deposit prompt
        $step3 = $ai->handleCustomerMessage($company, $phone, 'غداً');
        $this->assertStringContainsString('30 ر.س', $step3['reply']);
        $this->assertStringContainsString('رقم الحوالة', $step3['reply']);

        $step4 = $ai->handleCustomerMessage($company, $phone, 'TRX-99887766');
        $this->assertStringContainsString('BK-', $step4['reply']);

        $appt = Appointment::where('company_id', $company->id)->firstOrFail();
        $this->assertEquals('TRX-99887766', $appt->deposit_reference);
        $this->assertEquals('pending', $appt->status);
        $this->assertEquals('submitted', $appt->deposit_status);
    }

    public function test_partial_and_full_booking_modification_and_previous_data_confirmation(): void
    {
        $company = Company::create([
            'name' => 'عيادة الدكتور احمد الكسادي',
            'slug' => 'clinic-modify-test',
            'industry_type' => 'clinic',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments'],
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => [
                'timezone' => 'Asia/Riyadh',
                'booking_enabled' => true,
                'booking_working_days' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'],
                'booking_daily_limit' => 20,
                'booking_fields' => [
                    ['key' => 'customer_name', 'label' => 'الاسم', 'type' => 'name', 'required' => true],
                    ['key' => 'age', 'label' => 'العمر', 'type' => 'text', 'required' => true],
                    ['key' => 'appointment_date', 'label' => 'التاريخ', 'type' => 'date', 'required' => true],
                    ['key' => 'appointment_time', 'label' => 'الوقت', 'type' => 'time', 'required' => false],
                ],
            ],
        ]);

        /** @var AiChatService $ai */
        $ai = app(AiChatService::class);
        $phone = '967771314738';

        // 1. Create initial appointment
        $res1 = $ai->handleCustomerMessage($company, $phone, "أبغى أحجز\nالاسم: أنور\nالعمر: 23\nالتاريخ: غداً\nالوقت: العصر");
        $this->assertStringContainsString('BK-', $res1['reply']);

        $appt = Appointment::where('company_id', $company->id)->where('customer_phone', $phone)->firstOrFail();
        $this->assertEquals('العصر', $appt->appointment_time);

        // 2. Partial modification: "بدل العصر لا أنا أبغاه المغرب" picks target time المغرب
        $mod1 = $ai->handleCustomerMessage($company, $phone, 'طيب أنا عندي تعديل في الموعد الوقت بدل العصر لا أنا أبغاه المغرب هل ممكن');
        $this->assertStringContainsString('تم تعديل حجزك بنجاح', $mod1['reply']);
        $this->assertStringContainsString('المغرب', $mod1['reply']);

        $appt->refresh();
        $this->assertEquals('المغرب', $appt->appointment_time);
        $this->assertEquals('أنور', $appt->customer_name);

        // 2b. Partial modification with "للمغرب" prefix and standalone "العمر ٢٤"
        $mod1b = $ai->handleCustomerMessage($company, $phone, 'لا، غير الوقت. أريد أن أجيء أنا للظهر.');
        $this->assertEquals('الظهر', $appt->fresh()->appointment_time);

        $mod1c = $ai->handleCustomerMessage($company, $phone, 'العمر ٢٤');
        $this->assertEquals('24', $appt->fresh()->form_data['العمر'] ?? null);

        // 3. Full modification: change multiple fields at once
        $mod2 = $ai->handleCustomerMessage($company, $phone, "تعديل الحجز\nالاسم: خالد\nالعمر: 30\nالوقت: العشاء");
        $this->assertStringContainsString('تم تعديل حجزك بنجاح', $mod2['reply']);
        $this->assertStringContainsString('خالد', $mod2['reply']);

        $appt->refresh();
        $this->assertEquals('خالد', $appt->customer_name);
        $this->assertEquals('30', $appt->form_data['العمر'] ?? null);
        $this->assertEquals('العشاء', $appt->appointment_time);

        // 4. Cancel appointment, then start new booking and say "البيانات سبق وارفقتها لك"
        $ai->handleCustomerMessage($company, $phone, 'إلغاء الحجز');
        $this->assertEquals('cancelled', $appt->fresh()->status);

        $ai->handleCustomerMessage($company, $phone, 'أبغى أحجز');
        $recall = $ai->handleCustomerMessage($company, $phone, 'البيانات سبق وارفقتها لك');
        $this->assertStringContainsString('هل تقصد هذه البيانات', $recall['reply']);
        $this->assertStringContainsString('خالد', $recall['reply']);
        $this->assertStringContainsString('30', $recall['reply']);

        // Confirm recalled previous data -> creates new appointment immediately
        $confirm = $ai->handleCustomerMessage($company, $phone, 'نعم');
        $this->assertStringContainsString('BK-', $confirm['reply']);
        $this->assertEquals(2, Appointment::where('company_id', $company->id)->where('customer_phone', $phone)->count());
    }

    public function test_working_days_weekday_filter_and_next_week_restriction(): void
    {
        $company = Company::create([
            'name' => 'عيادة الأسبوع',
            'slug' => 'week-clinic',
            'industry_type' => 'clinic',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments'],
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => [
                'timezone' => 'Asia/Riyadh',
                'booking_enabled' => true,
                'booking_working_days' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'],
                'booking_allow_next_week' => false,
                'booking_daily_limit' => 10,
                'booking_fields' => [
                    ['key' => 'customer_name', 'label' => 'الاسم', 'type' => 'name', 'required' => true],
                    ['key' => 'appointment_date', 'label' => 'التاريخ', 'type' => 'date', 'required' => true],
                ],
            ],
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'المدير',
            'email' => 'week-mgr@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        /** @var \App\Services\AppointmentBookingService $bookingSvc */
        $bookingSvc = app(\App\Services\AppointmentBookingService::class);
        $weekEnd = $bookingSvc->getCurrentWeekBounds($company)['end'];
        $nextWeekDate = $weekEnd->copy()->addDays(2)->toDateString(); // Next week working day

        // 1. When booking_allow_next_week is false, requesting next week is blocked
        /** @var AiChatService $ai */
        $ai = app(AiChatService::class);
        $blocked = $ai->handleCustomerMessage($company, '967771222333', "أبغى أحجز\nالاسم: سامي\nالتاريخ: {$nextWeekDate}");
        $this->assertStringContainsString('الأسبوع الحالي', $blocked['reply']);
        $this->assertEquals(0, Appointment::where('company_id', $company->id)->count());

        // 2. Enable booking_allow_next_week via API -> next week booking succeeds
        $this->actingAs($manager)
            ->putJson('/api/company/booking-settings', [
                'booking_enabled' => true,
                'booking_approval_mode' => 'reception_approval',
                'booking_notify_reception_whatsapp' => false,
                'booking_daily_limit' => 10,
                'booking_working_days' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'],
                'booking_allow_next_week' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('booking_allow_next_week', true);

        $allowed = $ai->handleCustomerMessage($company->fresh(), '967771222444', "أبغى أحجز\nالاسم: طارق\nالتاريخ: {$nextWeekDate}");
        $this->assertStringContainsString('BK-', $allowed['reply']);

        // 3. Weekday filter in GET /api/company/appointments
        $satDate = Carbon::now('Asia/Riyadh')->next(Carbon::SATURDAY)->toDateString();
        $thuDate = Carbon::now('Asia/Riyadh')->next(Carbon::THURSDAY)->toDateString();
        $conv = \App\Models\Conversation::where('company_id', $company->id)->firstOrFail();

        Appointment::create([
            'company_id' => $company->id,
            'conversation_id' => $conv->id,
            'booking_code' => 'BK-SAT-01',
            'channel' => 'whatsapp',
            'customer_phone' => '967770000001',
            'customer_name' => 'عميل السبت',
            'appointment_date' => $satDate,
            'queue_number' => 1,
            'status' => 'pending',
        ]);
        Appointment::create([
            'company_id' => $company->id,
            'conversation_id' => $conv->id,
            'booking_code' => 'BK-THU-01',
            'channel' => 'whatsapp',
            'customer_phone' => '967770000002',
            'customer_name' => 'عميل الخميس',
            'appointment_date' => $thuDate,
            'queue_number' => 1,
            'status' => 'pending',
        ]);

        $this->actingAs($manager)
            ->getJson('/api/company/appointments?weekdays=sat')
            ->assertStatus(200)
            ->assertJsonCount(1, 'appointments')
            ->assertJsonPath('appointments.0.booking_code', 'BK-SAT-01');

        $this->actingAs($manager)
            ->getJson('/api/company/appointments?weekdays=sat,thu')
            ->assertStatus(200)
            ->assertJsonCount(2, 'appointments');

        // 4. Past date is always blocked, and booking_allow_same_day=false blocks today while allowing tomorrow
        $yesterday = Carbon::now('Asia/Riyadh')->subDay()->toDateString();
        $today = Carbon::now('Asia/Riyadh')->toDateString();
        $tomorrow = Carbon::now('Asia/Riyadh')->addDay()->toDateString();

        $company->update([
            'settings' => array_merge($company->fresh()->settings ?? [], [
                'booking_allow_same_day' => false,
                'booking_allow_next_week' => true,
            ]),
        ]);

        $pastRes = $ai->handleCustomerMessage($company->fresh(), '967771222555', "أبغى أحجز\nالاسم: نبيل\nالتاريخ: {$yesterday}");
        $this->assertStringContainsString('قد مضى', $pastRes['reply']);

        $sameDayRes = $ai->handleCustomerMessage($company->fresh(), '967771222666', "أبغى أحجز\nالاسم: وليد\nالتاريخ: {$today}");
        $this->assertStringContainsString('نفس اليوم', $sameDayRes['reply']);

        $tomorrowRes = $ai->handleCustomerMessage($company->fresh(), '967771222777', "أبغى أحجز\nالاسم: مازن\nالتاريخ: {$tomorrow}");
        $this->assertStringContainsString('BK-', $tomorrowRes['reply']);

        // 5. Asking "ماهي الايام المتاحه للحجز" answers immediately with available days (even mid-draft)
        $availStandalone = $ai->handleCustomerMessage($company->fresh(), '967771222888', 'ماهي الايام المتاحه للحجز');
        $this->assertStringContainsString('الأيام المتاحة للحجز', $availStandalone['reply']);
        $this->assertStringContainsString($tomorrow, $availStandalone['reply']);

        $ai->handleCustomerMessage($company->fresh(), '967771222999', 'أبغى أحجز');
        $availMidDraft = $ai->handleCustomerMessage($company->fresh(), '967771222999', 'ماهي الايام المتاحه للحجز');
        $this->assertStringContainsString('الأيام المتاحة للحجز', $availMidDraft['reply']);
        $this->assertStringContainsString($tomorrow, $availMidDraft['reply']);
    }
}
