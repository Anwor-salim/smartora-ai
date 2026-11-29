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
use Illuminate\Http\UploadedFile;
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
        putenv('META_INSTAGRAM_APP_SECRET=');
        putenv('META_MESSENGER_APP_SECRET=');
    }

    protected function tearDown(): void
    {
        putenv('GEMINI_API_KEY=');
        putenv('OPENAI_API_KEY=');
        putenv('META_INSTAGRAM_APP_SECRET=');
        putenv('META_MESSENGER_APP_SECRET=');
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

    public function test_voice_note_supports_base64_on_demand_download_and_gemini_model_fallback(): void
    {
        $company = Company::create([
            'name' => 'عيادة الذكاء الصوتي',
            'slug' => 'voice-ai-clinic',
            'industry_type' => 'clinic',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['voice_notes'],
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

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();

            if (str_contains($url, 'downloadMedia=true')) {
                return Http::response([
                    'media' => [
                        'data' => base64_encode('ON_DEMAND_OGG_BYTES'),
                        'mimetype' => 'audio/oga',
                    ],
                ], 200);
            }

            if (str_contains($url, '/api/files/')) {
                return Http::response('REWRITTEN_OGG_BYTES', 200, ['Content-Type' => 'audio/ogg']);
            }

            if (str_contains($url, 'gemini-2.5-flash')) {
                return Http::response(['error' => ['message' => 'Model not found']], 404);
            }

            if (str_contains($url, 'generativelanguage.googleapis.com')) {
                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => 'ما هي ساعات العمل لديكم؟'],
                                ],
                            ],
                        ],
                    ],
                ], 200);
            }

            if (str_contains($url, '/api/sendText')) {
                return Http::response(['id' => 'sent_ok'], 200);
            }

            return Http::response([], 404);
        });

        // 1. Rewritten 0.0.0.0 URL + Gemini 2.5-flash 404 fallback to gemini-flash-latest
        $this->postJson('/api/webhook/waha', [
            'event' => 'message',
            'session' => "company_{$company->id}",
            'payload' => [
                'from' => '967771000301@c.us',
                'fromMe' => false,
                'hasMedia' => true,
                'type' => 'ptt',
                'media' => [
                    'url' => 'http://0.0.0.0:3000/api/files/voice_zero.oga',
                    'mimetype' => 'audio/ogg; codecs=opus',
                ],
            ],
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('transcribed_voice', 'ما هي ساعات العمل لديكم؟');

        // 2. Direct base64 media.data payload (e.g. forwarded by n8n)
        $this->postJson('/api/webhook/whatsapp', [
            'session' => "company_{$company->id}",
            'customer_phone' => '967771000302',
            'customer_chatId' => '967771000302@c.us',
            'hasMedia' => true,
            'type' => 'ptt',
            'media_mimetype' => 'audio/oga',
            'media_base64' => base64_encode('INLINE_AUDIO_BYTES'),
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('transcribed_voice', 'ما هي ساعات العمل لديكم؟');

        // 3. On-demand download via message_id when media.url is absent
        $this->postJson('/api/webhook/waha', [
            'event' => 'message',
            'session' => "company_{$company->id}",
            'payload' => [
                'id' => 'MSG_ON_DEMAND_1',
                'from' => '967771000303@c.us',
                'fromMe' => false,
                'hasMedia' => true,
                'type' => 'ptt',
            ],
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('transcribed_voice', 'ما هي ساعات العمل لديكم؟');
    }

    public function test_whatsapp_voice_test_endpoint_respects_permission_and_transcribes_upload(): void
    {
        $company = Company::create([
            'name' => 'شركة الاختبار الصوتي',
            'slug' => 'voice-endpoint-co',
            'industry_type' => 'store',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['orders'],
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => [
                'gemini_api_key' => 'AIzaFakeVoiceKey1234567890123456',
            ],
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'المدير',
            'email' => 'voice-mgr@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'مرحباً أريد طلب منتج'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $audioFile = UploadedFile::fake()->createWithContent('sample.ogg', 'FAKE_VOICE_OGG');

        // Locked when voice_notes module is disabled
        $this->actingAs($manager)
            ->post('/api/company/channels/whatsapp/test-voice', ['audio' => $audioFile], ['Accept' => 'application/json'])
            ->assertStatus(403)
            ->assertJsonPath('feature_locked', true);

        // Unlocked when voice_notes module is enabled
        $company->enableFeature('module', 'voice_notes');

        $audioFile2 = UploadedFile::fake()->createWithContent('sample2.ogg', 'FAKE_VOICE_OGG_2');

        $this->actingAs($manager)
            ->post('/api/company/channels/whatsapp/test-voice', [
                'audio' => $audioFile2,
                'run_ai' => 1,
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('transcribed_text', 'مرحباً أريد طلب منتج')
            ->assertJsonPath('engine', 'gemini');
    }

    public function test_instagram_voice_note_transcription_respects_permission_and_replies(): void
    {
        $company = Company::create([
            'name' => 'بوتيك إنستغرام الصوتي',
            'slug' => 'ig-voice-shop',
            'industry_type' => 'store',
            'enabled_channels' => ['instagram'],
            'enabled_modules' => ['catalog'],
            'instagram_account_id' => '17841400000111',
            'instagram_access_token' => 'EAAG_IG_VOICE_TOKEN',
            'instagram_status' => 'connected',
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
            'name' => 'عطر فاخر',
            'price' => 250,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        Http::fake([
            'https://cdn.fbsbx.com/ok/*' => Http::response("\x00\x00\x00\x18ftypisomFAKE_MP4_AUDIO", 200, ['Content-Type' => 'application/octet-stream']),
            'https://cdn.fbsbx.com/fail/*' => Http::response('Not Found', 404),
            'https://generativelanguage.googleapis.com/*' => function ($request) {
                $parts = data_get($request->data(), 'contents.0.parts', []);
                $isAudio = collect($parts)->contains(fn ($p) => isset($p['inline_data']));
                $replyText = $isAudio ? 'كم سعر عطر فاخر؟' : 'سعر عطر فاخر هو 250 ر.س.';

                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => $replyText],
                                ],
                            ],
                        ],
                    ],
                ], 200);
            },
            'https://graph.facebook.com/*/9988112233*' => Http::response([
                'username' => 'sara_ig',
                'name' => 'سارة',
            ], 200),
            'https://graph.facebook.com/*/17841400000111/messages' => Http::response([
                'recipient_id' => '9988112233',
                'message_id' => 'ig_mid_1',
            ], 200),
        ]);

        $buildPayload = fn (string $audioUrl) => [
            'object' => 'instagram',
            'entry' => [
                [
                    'id' => '17841400000111',
                    'messaging' => [
                        [
                            'sender' => ['id' => '9988112233'],
                            'recipient' => ['id' => '17841400000111'],
                            'message' => [
                                'mid' => 'ig_audio_mid_1',
                                'attachments' => [
                                    [
                                        'type' => 'audio',
                                        'payload' => ['url' => $audioUrl],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        // 1. Disabled voice_notes module -> ignored, no Graph API message sent
        $this->postJson('/api/webhook/instagram', $buildPayload('https://cdn.fbsbx.com/ok/voice.mp4'))
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        Http::assertNotSent(fn ($req) => str_contains($req->url(), '/17841400000111/messages'));

        // 2. Enabled voice_notes -> transcribes MP4 audio (magic bytes), answers price 250 via DM
        $company->enableFeature('module', 'voice_notes');

        $this->postJson('/api/webhook/instagram', $buildPayload('https://cdn.fbsbx.com/ok/voice.mp4'))
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('conversations', [
            'company_id' => $company->id,
            'channel' => 'instagram',
            'customer_phone' => 'ig:9988112233',
        ]);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/17841400000111/messages')
            && str_contains((string) ($req['message']['text'] ?? ''), '250'));

        Http::assertSent(fn ($req) => str_contains($req->url(), 'generativelanguage.googleapis.com')
            && ($req['contents'][0]['parts'][1]['inline_data']['mime_type'] ?? null) === 'audio/mp4');

        // 3. Audio download failure -> sends friendly Arabic fallback DM
        $this->postJson('/api/webhook/instagram', $buildPayload('https://cdn.fbsbx.com/fail/voice.mp4'))
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        Http::assertSent(fn ($req) => str_contains($req->url(), '/17841400000111/messages')
            && str_contains((string) ($req['message']['text'] ?? ''), 'لم أتمكن من سماع الرسالة الصوتية'));
    }

    public function test_messenger_voice_note_transcription_respects_permission_and_replies(): void
    {
        $company = Company::create([
            'name' => 'متجر ماسنجر الصوتي',
            'slug' => 'fb-voice-shop',
            'industry_type' => 'store',
            'enabled_channels' => ['messenger'],
            'enabled_modules' => ['catalog'],
            'messenger_page_id' => '100000999888',
            'messenger_access_token' => 'EAAG_FB_VOICE_TOKEN',
            'messenger_status' => 'connected',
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
            'name' => 'ساعة ذكية',
            'price' => 320,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        Http::fake([
            'https://cdn.fbsbx.com/ok/*' => Http::response("\x00\x00\x00\x18ftypisomFAKE_MP4_AUDIO", 200, ['Content-Type' => 'application/octet-stream']),
            'https://cdn.fbsbx.com/fail/*' => Http::response('Not Found', 404),
            'https://generativelanguage.googleapis.com/*' => function ($request) {
                $parts = data_get($request->data(), 'contents.0.parts', []);
                $isAudio = collect($parts)->contains(fn ($p) => isset($p['inline_data']));
                $replyText = $isAudio ? 'كم سعر ساعة ذكية؟' : 'سعر ساعة ذكية هو 320 ر.س.';

                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => $replyText],
                                ],
                            ],
                        ],
                    ],
                ], 200);
            },
            'https://graph.facebook.com/*/7766554433*' => Http::response([
                'name' => 'خالد عمر',
            ], 200),
            'https://graph.facebook.com/*/100000999888/messages' => Http::response([
                'recipient_id' => '7766554433',
                'message_id' => 'fb_mid_1',
            ], 200),
        ]);

        $buildPayload = fn (string $audioUrl) => [
            'object' => 'page',
            'entry' => [
                [
                    'id' => '100000999888',
                    'messaging' => [
                        [
                            'sender' => ['id' => '7766554433'],
                            'recipient' => ['id' => '100000999888'],
                            'message' => [
                                'mid' => 'fb_audio_mid_1',
                                'attachments' => [
                                    [
                                        'type' => 'audio',
                                        'payload' => ['url' => $audioUrl],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        // 1. Disabled voice_notes module -> ignored, no Graph API message sent
        $this->postJson('/api/webhook/messenger', $buildPayload('https://cdn.fbsbx.com/ok/voice.mp4'))
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        Http::assertNotSent(fn ($req) => str_contains($req->url(), '/100000999888/messages'));

        // 2. Enabled voice_notes -> transcribes MP4 audio, creates messenger conversation, answers price 320
        $company->enableFeature('module', 'voice_notes');

        $this->postJson('/api/webhook/messenger', $buildPayload('https://cdn.fbsbx.com/ok/voice.mp4'))
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('conversations', [
            'company_id' => $company->id,
            'channel' => 'messenger',
            'customer_phone' => 'fb:7766554433',
        ]);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/100000999888/messages')
            && str_contains((string) ($req['message']['text'] ?? ''), '320'));

        // 3. Audio download failure -> sends friendly Arabic fallback DM
        $this->postJson('/api/webhook/messenger', $buildPayload('https://cdn.fbsbx.com/fail/voice.mp4'))
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        Http::assertSent(fn ($req) => str_contains($req->url(), '/100000999888/messages')
            && str_contains((string) ($req['message']['text'] ?? ''), 'لم أتمكن من سماع الرسالة الصوتية'));
    }
}
