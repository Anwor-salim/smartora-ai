<?php

namespace Tests\Feature;

use App\Mail\CompanyApprovedMail;
use App\Models\Appointment;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\Complaint;
use App\Models\CustomerFeedback;
use App\Models\Order;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\AiChatService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdvancedAutomationFeaturesTest extends TestCase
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
        putenv('GEMINI_API_KEY=');
        putenv('OPENAI_API_KEY=');
        parent::tearDown();
    }

    public function test_company_approval_and_admin_direct_email_send_mailable(): void
    {
        Mail::fake();

        $admin = User::create([
            'name' => 'السوبر أدمن',
            'email' => 'super@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $company = Company::create([
            'name' => 'طلباتك السريعة',
            'slug' => 'talabati-test',
            'email' => 'owner@talabati.test',
            'phone' => '213660338914',
            'status' => 'pending',
            'subscription_plan' => 'free_trial',
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'نبيل',
            'email' => 'owner@talabati.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'inactive',
        ]);

        $this->actingAs($admin)
            ->postJson("/api/admin/companies/{$company->id}/approve", [
                'approved_plan' => 'free_trial',
            ])
            ->assertStatus(200)
            ->assertJsonPath('welcome_email_sent', true);

        Mail::assertSent(CompanyApprovedMail::class, function (CompanyApprovedMail $mail) use ($manager) {
            return $mail->hasTo($manager->email) && $mail->customSubject === null;
        });

        $this->actingAs($admin)
            ->postJson("/api/admin/companies/{$company->id}/send-email", [
                'email' => $manager->email,
                'subject' => 'مساعدة في ربط الواتساب',
                'message' => 'يرجى تزويدنا برقم الواتساب مع رمز الدولة.',
            ])
            ->assertStatus(200);

        Mail::assertSent(CompanyApprovedMail::class, function (CompanyApprovedMail $mail) {
            return $mail->customSubject === 'مساعدة في ربط الواتساب';
        });
    }

    public function test_catalog_crud_guards_order_total_calculation_and_code_tracking(): void
    {
        $company = Company::create([
            'name' => 'محمصة البن',
            'slug' => 'coffee-roast',
            'industry_type' => 'store',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['orders', 'complaints'],
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير المتجر',
            'email' => 'roast@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        // Guard blocks catalog when disabled
        $this->actingAs($manager)->getJson('/api/company/catalog')->assertStatus(403);

        // Enable catalog module
        $company->enableFeature('module', 'catalog');

        $this->actingAs($manager)
            ->postJson('/api/company/catalog', [
                'name' => 'قهوة مختصة',
                'category' => 'مشروبات',
                'price' => 75,
                'currency' => 'ر.س',
                'is_available' => true,
            ])
            ->assertStatus(201);

        $this->actingAs($manager)->getJson('/api/company/catalog')
            ->assertStatus(200)
            ->assertJsonPath('counts.available', 1);

        /** @var AiChatService $ai */
        $ai = app(AiChatService::class);
        $company->refresh();

        // Catalog Q&A fallback responds with exact price
        $qa = $ai->handleCustomerMessage($company, '967771000200', 'كم سعر قهوة مختصة؟');
        $this->assertStringContainsString('75', $qa['reply']);

        // Order flow computes total (2 * 75 = 150)
        $orderRes = $ai->handleCustomerMessage(
            $company,
            '967771000200',
            "أبغى أطلب\nالطلب: 2 قهوة مختصة\nالاسم: سالم علي\nالعنوان: الرياض حي النرجس"
        );
        $this->assertStringContainsString('150', $orderRes['reply']);

        $order = Order::where('company_id', $company->id)->firstOrFail();
        $this->assertEquals(150.0, (float) $order->estimated_total);

        // Explicit order code tracking
        $trackOrder = $ai->handleCustomerMessage($company, '967779998888', $order->order_code);
        $this->assertStringContainsString($order->order_code, $trackOrder['reply']);

        // Explicit complaint ticket code tracking
        $ticket = Complaint::create([
            'company_id' => $company->id,
            'ticket_code' => 'TKT-9012',
            'channel' => 'whatsapp',
            'customer_phone' => '967771000200',
            'customer_name' => 'سالم علي',
            'subject' => 'تأخر التوصيل',
            'details' => 'تأخر الطلب ساعة',
            'priority' => 'normal',
            'status' => 'in_progress',
            'resolution_note' => 'المندوب في الطريق إليك',
        ]);

        $trackTicket = $ai->handleCustomerMessage($company, '967779998888', 'متابعة TKT-9012');
        $this->assertStringContainsString($ticket->ticket_code, $trackTicket['reply']);
        $this->assertStringContainsString('المندوب في الطريق إليك', $trackTicket['reply']);
    }

    public function test_whatsapp_voice_note_transcription_respects_permission_and_routes_to_ai(): void
    {
        $company = Company::create([
            'name' => 'متجر الصوتيات',
            'slug' => 'voice-shop',
            'industry_type' => 'store',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['orders', 'catalog'],
            'whatsapp_provider' => 'waha',
            'whatsapp_session_status' => 'connected',
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => [
                'gemini_api_key' => 'AIzaFakeVoiceKey1234567890123456',
            ],
        ]);

        CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'سماعة لاسلكية',
            'price' => 199,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        Http::fake([
            '*/api/files/*' => Http::response('FAKE_OGG_AUDIO_BYTES', 200, ['Content-Type' => 'audio/ogg']),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'كم سعر سماعة لاسلكية؟'],
                            ],
                        ],
                    ],
                ],
            ], 200),
            '*/api/sendText' => Http::response(['id' => 'msg_1'], 200),
        ]);

        $wahaAudioPayload = [
            'event' => 'message',
            'session' => "company_{$company->id}",
            'payload' => [
                'from' => '967771234567@c.us',
                'fromMe' => false,
                'hasMedia' => true,
                'type' => 'ptt',
                'media' => [
                    'url' => '/api/files/voice123.oga',
                    'mimetype' => 'audio/ogg; codecs=opus',
                ],
            ],
        ];

        // 1. When voice_notes is disabled -> ignored
        $this->postJson('/api/webhook/waha', $wahaAudioPayload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'ignored');

        // 2. Enable voice_notes -> transcribes voice note & replies via AI
        $company->enableFeature('module', 'voice_notes');

        $res = $this->postJson('/api/webhook/waha', $wahaAudioPayload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('transcribed_voice', 'كم سعر سماعة لاسلكية؟');

        $this->assertNotEmpty($res->json('reply'));
    }

    public function test_automated_reminders_send_once_and_respect_permission(): void
    {
        Http::fake([
            '*/api/sendText' => Http::response(['id' => 'rem_1'], 200),
        ]);

        $company = Company::create([
            'name' => 'عيادة الابتسامة',
            'slug' => 'smile-clinic',
            'industry_type' => 'clinic',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments', 'reminders'],
            'whatsapp_provider' => 'waha',
            'whatsapp_session_status' => 'connected',
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => [
                'timezone' => 'Asia/Riyadh',
                'reminders_24h_enabled' => true,
                'reminders_2h_enabled' => true,
            ],
        ]);

        $targetTime = Carbon::now('Asia/Riyadh')->addHours(20);
        $appt = Appointment::create([
            'company_id' => $company->id,
            'booking_code' => 'APT-7711',
            'channel' => 'whatsapp',
            'customer_phone' => '967771555666',
            'customer_name' => 'خالد عمر',
            'appointment_date' => $targetTime->toDateString(),
            'appointment_time' => $targetTime->format('H:i'),
            'queue_number' => 1,
            'status' => 'approved',
        ]);

        $this->artisan('smartora:send-reminders', ['--company' => $company->id])
            ->expectsOutputToContain('24h=1')
            ->assertExitCode(0);

        $appt->refresh();
        $this->assertNotNull($appt->reminder_24h_sent_at);

        // Second run does not resend 24h reminder
        $this->artisan('smartora:send-reminders', ['--company' => $company->id])
            ->expectsOutputToContain('24h=0')
            ->assertExitCode(0);
    }

    public function test_feedback_flow_sends_google_review_on_high_rating_and_alerts_on_low_rating(): void
    {
        Http::fake([
            '*/api/sendText' => Http::response(['id' => 'fb_1'], 200),
        ]);

        $company = Company::create([
            'name' => 'مركز العناية',
            'slug' => 'care-center',
            'industry_type' => 'clinic',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments', 'feedback'],
            'google_maps_url' => 'https://g.page/r/smartora-care/review',
            'whatsapp_provider' => 'waha',
            'whatsapp_session_status' => 'connected',
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => [
                'feedback_auto_send_on_complete' => true,
                'feedback_min_rating_for_google' => 4,
            ],
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'المدير',
            'email' => 'care@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        $appt1 = Appointment::create([
            'company_id' => $company->id,
            'booking_code' => 'APT-8801',
            'channel' => 'whatsapp',
            'customer_phone' => '967772111222',
            'customer_name' => 'منى أحمد',
            'appointment_date' => Carbon::today()->toDateString(),
            'appointment_time' => '10:00',
            'queue_number' => 1,
            'status' => 'approved',
        ]);

        $this->actingAs($manager)
            ->postJson("/api/company/appointments/{$appt1->id}/complete")
            ->assertStatus(200)
            ->assertJsonPath('feedback_sent', true);

        /** @var AiChatService $ai */
        $ai = app(AiChatService::class);
        $highReply = $ai->handleCustomerMessage($company, '967772111222', '5 خدمة رائعة جداً');
        $this->assertStringContainsString('https://g.page/r/smartora-care/review', $highReply['reply']);

        $fb1 = CustomerFeedback::where('reference_id', $appt1->id)->firstOrFail();
        $this->assertEquals(5, $fb1->rating);
        $this->assertEquals('submitted', $fb1->status);
        $this->assertTrue($fb1->google_review_sent);

        // Low rating triggers internal warning notification without Google Maps link
        $this->actingAs($manager)
            ->postJson('/api/company/feedback/request', [
                'customer_phone' => '967773334444',
                'customer_name' => 'طارق',
                'channel' => 'whatsapp',
            ])
            ->assertStatus(201);

        $lowReply = $ai->handleCustomerMessage($company, '967773334444', '2 الانتظار كان طويلاً');
        $this->assertStringNotContainsString('g.page', $lowReply['reply']);

        $fb2 = CustomerFeedback::where('customer_phone', '967773334444')->firstOrFail();
        $this->assertEquals(2, $fb2->rating);
        $this->assertEquals('alerted', $fb2->status);

        $this->assertTrue(
            SystemNotification::where('company_id', $company->id)
                ->where('title', 'like', '%تنبيه تقييم منخفض (2/5)%')
                ->exists()
        );
    }
}
