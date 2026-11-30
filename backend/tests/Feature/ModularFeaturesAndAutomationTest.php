<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Complaint;
use App\Models\FeatureRequest;
use App\Models\Lead;
use App\Models\Order;
use App\Models\User;
use App\Services\AiChatService;
use App\Support\FeatureCatalog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ModularFeaturesAndAutomationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('GEMINI_API_KEY=');
        putenv('OPENAI_API_KEY=');
    }

    public function test_industry_preset_populates_permissions_and_blocks_disabled_channels_and_modules(): void
    {
        $admin = User::create([
            'name' => 'أدمن',
            'email' => 'super@smartora.com',
            'password' => Hash::make('secret123'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        // 1. Create a Store company via Super Admin -> should auto-apply 'store' preset (orders + complaints, no appointments)
        $res = $this->actingAs($admin)
            ->postJson('/api/admin/companies', [
                'name' => 'متجر النخبة',
                'industry_type' => 'store',
                'whatsapp_number' => '967771112233',
                'subscription_plan' => 'monthly_pro',
                'user_name' => 'أحمد التاجر',
                'user_email' => 'store@smartora.com',
                'user_password' => 'secret123',
            ])
            ->assertStatus(201);

        $companyId = (int) $res->json('company.id');
        $storeComp = Company::findOrFail($companyId);
        $this->assertEquals('store', $storeComp->industry_type);
        $this->assertEquals(['orders', 'complaints'], $storeComp->getEffectiveModules());

        // Restrict channels to WhatsApp only for test
        $this->actingAs($admin)
            ->putJson("/api/admin/companies/{$companyId}/features", [
                'industry_type' => 'store',
                'enabled_channels' => ['whatsapp'],
                'enabled_modules' => ['orders', 'complaints'],
            ])
            ->assertStatus(200);

        $manager = User::where('email', 'store@smartora.com')->firstOrFail();

        // Enabled module (orders) -> 200
        $this->actingAs($manager)->getJson('/api/company/orders')->assertStatus(200);

        // Disabled module (appointments & leads) -> 403
        $this->actingAs($manager)->getJson('/api/company/appointments')->assertStatus(403);
        $this->actingAs($manager)->getJson('/api/company/leads')->assertStatus(403);

        // Enabled channel (whatsapp) vs disabled channel (instagram) -> 403
        $this->actingAs($manager)->getJson('/api/company/channels/instagram')->assertStatus(403);
        $this->actingAs($manager)->getJson('/api/company/channels/messenger')->assertStatus(403);
    }

    public function test_company_feature_request_and_super_admin_approval_unlocks_feature(): void
    {
        $admin = User::create([
            'name' => 'أدمن',
            'email' => 'admin2@smartora.com',
            'password' => Hash::make('secret123'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $company = Company::create([
            'name' => 'مطعم الذوق',
            'slug' => 'taste-rest',
            'industry_type' => 'restaurant',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['orders'],
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير المطعم',
            'email' => 'rest@smartora.com',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        // Locked before request
        $this->actingAs($manager)->getJson('/api/company/complaints')->assertStatus(403);

        // Company requests 'complaints' module
        $reqRes = $this->actingAs($manager)
            ->postJson('/api/company/features/request', [
                'feature_type' => 'module',
                'feature_key' => 'complaints',
                'note' => 'نرغب بتفعيل تذاكر الشكاوى للمطعم',
            ])
            ->assertStatus(201);

        $reqId = (int) $reqRes->json('request.id');

        // Duplicate pending request is blocked
        $this->actingAs($manager)
            ->postJson('/api/company/features/request', [
                'feature_type' => 'module',
                'feature_key' => 'complaints',
            ])
            ->assertStatus(422);

        // Admin views requests and approves
        $this->actingAs($admin)
            ->getJson('/api/admin/feature-requests?status=pending')
            ->assertStatus(200)
            ->assertJsonPath('counts.pending', 1);

        $this->actingAs($admin)
            ->postJson("/api/admin/feature-requests/{$reqId}/approve")
            ->assertStatus(200);

        // Immediately unlocked for the company!
        $this->assertTrue($company->fresh()->hasModule('complaints'));
        $this->actingAs($manager)->getJson('/api/company/complaints')->assertStatus(200);
    }

    public function test_ai_automates_orders_complaints_and_leads_modules_only_when_enabled(): void
    {
        $company = Company::create([
            'name' => 'شركة الخدمات الذكية',
            'slug' => 'smart-services',
            'industry_type' => 'services',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['orders', 'complaints', 'leads'],
            'status' => 'active',
            'subscription_plan' => 'yearly',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addYear(),
        ]);

        $ai = app(AiChatService::class);

        // 1. Automated Order Capture + Tracking
        $orderPhone = '967775551001';
        $o1 = $ai->handleCustomerMessage($company, $orderPhone, 'أبغى أطلب');
        $this->assertEquals('orders_engine', $o1['engine']);
        $this->assertEquals('ordering', $o1['conversation_state']);

        $o2 = $ai->handleCustomerMessage($company, $orderPhone, "الاسم: سامي علي\nالطلب: شاحن سريع عدد 2\nالعنوان: المكلا - الديس");
        $this->assertEquals('orders_engine', $o2['engine']);
        $this->assertStringContainsString('تم استلام وتسجيل طلبك', $o2['reply']);

        $order = Order::where('company_id', $company->id)->where('customer_phone', $orderPhone)->first();
        $this->assertNotNull($order);
        $this->assertEquals('سامي علي', $order->customer_name);

        // Track order via chat
        $track = $ai->handleCustomerMessage($company, $orderPhone, 'وين طلبي');
        $this->assertEquals('orders_engine', $track['engine']);
        $this->assertStringContainsString($order->order_code, $track['reply']);

        // 2. Automated Complaint Ticket Capture
        $compPhone = '967775551002';
        $c1 = $ai->handleCustomerMessage($company, $compPhone, 'عندي شكوى المنتج وصل مكسور وتالف عاجل جداً');
        $this->assertEquals('complaints_engine', $c1['engine']);

        $c2 = $ai->handleCustomerMessage($company, $compPhone, 'نبيل عمر');
        $this->assertEquals('complaints_engine', $c2['engine']);
        $this->assertStringContainsString('تم تسجيل تذكرتك', $c2['reply']);

        $ticket = Complaint::where('company_id', $company->id)->where('customer_phone', $compPhone)->first();
        $this->assertNotNull($ticket);
        $this->assertEquals('urgent', $ticket->priority);

        // 3. Automated Lead Capture
        $leadPhone = '967775551003';
        $l1 = $ai->handleCustomerMessage($company, $leadPhone, 'أبغى عرض سعر لتجهيز شبكة الشركة');
        $this->assertEquals('leads_engine', $l1['engine']);

        $l2 = $ai->handleCustomerMessage($company, $leadPhone, 'مؤسسة الأمل');
        $this->assertEquals('leads_engine', $l2['engine']);
        $this->assertStringContainsString('تم تسجيل طلبك بنجاح لدى فريق المبيعات', $l2['reply']);

        $lead = Lead::where('company_id', $company->id)->where('customer_phone', $leadPhone)->first();
        $this->assertNotNull($lead);
        $this->assertEquals('مؤسسة الأمل', $lead->customer_name);
    }

    public function test_custom_complaint_settings_collects_fields_and_prevents_booking_hijack(): void
    {
        $company = Company::create([
            'name' => 'عيادة الدكتور أحمد',
            'slug' => 'dr-ahmed-clinic',
            'industry_type' => 'clinic',
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments', 'complaints'],
            'status' => 'active',
            'subscription_plan' => 'monthly_pro',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
            'settings' => [
                'booking_enabled' => true,
            ],
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير العيادة',
            'email' => 'clinic@smartora.com',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        // 1. Company configures custom complaint fields
        $this->actingAs($manager)
            ->putJson('/api/company/complaints/settings', [
                'collection_mode' => 'step_by_step',
                'welcome_message' => 'نعتذر لك عن أي تقصير.',
                'fields' => [
                    ['key' => 'subject', 'label' => 'عنوان المشكلة', 'required' => true],
                    ['key' => 'details', 'label' => 'شرح المشكلة', 'required' => true],
                    ['key' => 'incident_time', 'label' => 'وقت المشكلة', 'required' => true],
                    ['key' => 'incident_location', 'label' => 'أين واجهتك المشكلة', 'required' => true],
                    ['key' => 'customer_name', 'label' => 'الاسم الكريم', 'required' => true],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('settings.collection_mode', 'step_by_step')
            ->assertJsonCount(5, 'settings.fields');

        $company->refresh();
        $ai = app(AiChatService::class);
        $phone = '967771119988';

        // 2. Step-by-step collection even when customer mentions "موعدي" (must NOT hijack to booking_engine)
        $r1 = $ai->handleCustomerMessage($company, $phone, 'عندي شكوى');
        $this->assertEquals('complaints_engine', $r1['engine']);
        $this->assertEquals('complaint', $r1['conversation_state']);
        $this->assertStringContainsString('عنوان المشكلة', $r1['reply']);

        $r2 = $ai->handleCustomerMessage($company, $phone, 'انا اجاء موعدي ولكن لم تقومو بتذكيري بموعدي');
        $this->assertEquals('complaints_engine', $r2['engine']);
        $this->assertEquals('complaint', $r2['conversation_state']);
        $this->assertStringContainsString('شرح المشكلة', $r2['reply']);

        $r3 = $ai->handleCustomerMessage($company, $phone, 'تفاصيل الشكوى: لم يصلني تنبيه قبل موعد الكشف');
        $this->assertEquals('complaints_engine', $r3['engine']);
        $this->assertStringContainsString('وقت المشكلة', $r3['reply']);

        $r4 = $ai->handleCustomerMessage($company, $phone, 'اليوم الساعة 11 صباحاً');
        $this->assertEquals('complaints_engine', $r4['engine']);
        $this->assertStringContainsString('أين واجهتك المشكلة', $r4['reply']);

        $r5 = $ai->handleCustomerMessage($company, $phone, 'قسم الأسنان في العيادة');
        $this->assertEquals('complaints_engine', $r5['engine']);
        $this->assertStringContainsString('الاسم الكريم', $r5['reply']);

        $r6 = $ai->handleCustomerMessage($company, $phone, 'سعيد سالم');
        $this->assertEquals('complaints_engine', $r6['engine']);
        $this->assertStringContainsString('تم تسجيل تذكرتك', $r6['reply']);

        $ticket = Complaint::where('company_id', $company->id)->where('customer_phone', $phone)->firstOrFail();
        $this->assertEquals('سعيد سالم', $ticket->customer_name);
        $this->assertEquals('انا اجاء موعدي ولكن لم تقومو بتذكيري بموعدي', $ticket->subject);
        $this->assertCount(5, $ticket->custom_fields);

        // 3. All-in-one labeled collection in a single follow-up message
        $this->actingAs($manager)
            ->putJson('/api/company/complaints/settings', [
                'collection_mode' => 'all_at_once',
                'fields' => [
                    ['key' => 'subject', 'label' => 'عنوان المشكلة', 'required' => true],
                    ['key' => 'details', 'label' => 'شرح المشكلة', 'required' => true],
                    ['key' => 'incident_time', 'label' => 'وقت المشكلة', 'required' => true],
                    ['key' => 'incident_location', 'label' => 'أين واجهتك المشكلة', 'required' => true],
                    ['key' => 'customer_name', 'label' => 'الاسم الكريم', 'required' => true],
                ],
            ])
            ->assertStatus(200);

        $company->refresh();
        $phone2 = '967771119977';

        $a1 = $ai->handleCustomerMessage($company, $phone2, 'عندي شكوى');
        $this->assertEquals('complaints_engine', $a1['engine']);
        $this->assertStringContainsString('عنوان المشكلة', $a1['reply']);
        $this->assertStringContainsString('وقت المشكلة', $a1['reply']);
        $this->assertStringContainsString('أين واجهتك المشكلة', $a1['reply']);

        $a2 = $ai->handleCustomerMessage($company, $phone2, implode("\n", [
            'عنوان المشكلة: تأخر الدخول للطبيب',
            'شرح المشكلة: انتظرت ساعة كاملة بعد الموعد',
            'وقت المشكلة: أمس الساعة 6 مساءً',
            'أين واجهتك المشكلة: الاستقبال الدور الأول',
            'الاسم الكريم: ناصر عمر',
        ]));
        $this->assertEquals('complaints_engine', $a2['engine']);
        $this->assertStringContainsString('تم تسجيل تذكرتك', $a2['reply']);

        $this->actingAs($manager)
            ->getJson('/api/company/complaints')
            ->assertStatus(200)
            ->assertJsonCount(2, 'complaints')
            ->assertJsonPath('complaints.0.customer_name', 'ناصر عمر')
            ->assertJsonPath('complaints.0.custom_fields.2.value', 'أمس الساعة 6 مساءً');

        // 4. Reproduces exact screenshot case: customer with pre-filled conversation name sends
        // "كيف ممكن اقدم شكوى" and "ابغا اقدم شكوى" — must ask for configured fields FIRST and NOT create a ticket prematurely
        $this->actingAs($manager)
            ->putJson('/api/company/complaints/settings', [
                'collection_mode' => 'all_at_once',
                'fields' => [
                    ['key' => 'customer_name', 'label' => 'الاسم الكريم', 'required' => true],
                    ['key' => 'subject', 'label' => 'عنوان المشكلة', 'required' => true, 'prompt' => 'مثال: تأخر الموعد أو مشكلة في الطلب'],
                ],
            ])
            ->assertStatus(200);

        $company->refresh();
        $phone3 = '967771119966';
        $ai->handleCustomerMessage($company, $phone3, 'مرحباً', 'whatsapp', 'انورسالم');

        $f1 = $ai->handleCustomerMessage($company, $phone3, 'كيف ممكن اقدم شكوى');
        $this->assertEquals('complaints_engine', $f1['engine']);
        $this->assertEquals('complaint', $f1['conversation_state']);
        $this->assertStringContainsString('الاسم الكريم', $f1['reply']);
        $this->assertStringContainsString('عنوان المشكلة', $f1['reply']);
        $this->assertEquals(0, Complaint::where('company_id', $company->id)->where('customer_phone', $phone3)->count());

        $f2 = $ai->handleCustomerMessage($company, $phone3, 'ابغا اقدم شكوى');
        $this->assertEquals('complaints_engine', $f2['engine']);
        $this->assertEquals('complaint', $f2['conversation_state']);
        $this->assertStringContainsString('الاسم الكريم', $f2['reply']);
        $this->assertStringContainsString('عنوان المشكلة', $f2['reply']);
        $this->assertEquals(0, Complaint::where('company_id', $company->id)->where('customer_phone', $phone3)->count());

        // Customer now provides both fields -> ticket is created and saved!
        $f3 = $ai->handleCustomerMessage($company, $phone3, "أنور سالم\nتأخر موعدي في العيادة");
        $this->assertEquals('complaints_engine', $f3['engine']);
        $this->assertStringContainsString('تم تسجيل تذكرتك', $f3['reply']);

        $saved = Complaint::where('company_id', $company->id)->where('customer_phone', $phone3)->firstOrFail();
        $this->assertEquals('أنور سالم', $saved->customer_name);
        $this->assertEquals('تأخر موعدي في العيادة', $saved->subject);
        $this->assertCount(2, $saved->custom_fields);
    }

    public function test_custom_order_settings_step_by_step_and_instagram_product_selection(): void
    {
        $company = Company::create([
            'name' => 'متجر القهوة',
            'slug' => 'coffee-shop-orders',
            'status' => 'active',
            'enabled_channels' => ['whatsapp', 'instagram'],
            'enabled_modules' => ['catalog', 'orders'],
        ]);

        \App\Models\CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'بوكس هدية مزاج القهوة الفاخر',
            'price' => 165,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        $admin = User::create([
            'company_id' => $company->id,
            'name' => 'Store Admin',
            'email' => 'store_order_admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/company/orders/settings', [
                'collection_mode' => 'step_by_step',
                'welcome_message' => 'أهلاً بك في متجر القهوة!',
                'fields' => [
                    ['key' => 'items', 'label' => 'المنتجات المطلوبة والكمية', 'required' => true],
                    ['key' => 'customer_name', 'label' => 'الاسم الكامل', 'required' => true],
                    ['key' => 'delivery_type', 'label' => 'طريقة الاستلام (توصيل / استلام من المتجر)', 'required' => true],
                    ['key' => 'address', 'label' => 'العنوان أو حي التوصيل', 'required' => true],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('settings.collection_mode', 'step_by_step');

        $company->refresh();
        $ai = app(AiChatService::class);
        $igPhone = 'ig:99887766';

        // Customer selects a catalog item naturally without saying exact phrase "أبغى أطلب"
        $r1 = $ai->handleCustomerMessage($company, $igPhone, 'ابغا بوكس هدية مزاج القهوة الفاخر', 'instagram', 'عميل انستقرام');
        $this->assertEquals('orders_engine', $r1['engine']);
        $this->assertEquals('ordering', $r1['conversation_state']);
        $this->assertStringContainsString('الاسم الكامل', $r1['reply']);

        // Step 2: Customer sends name -> bot asks for delivery_type
        $r2 = $ai->handleCustomerMessage($company, $igPhone, 'فهد السالم', 'instagram');
        $this->assertEquals('orders_engine', $r2['engine']);
        $this->assertStringContainsString('طريقة الاستلام', $r2['reply']);

        // Step 3: Customer chooses pickup -> address is auto-resolved, order is created immediately!
        $r3 = $ai->handleCustomerMessage($company, $igPhone, 'استلام من المتجر', 'instagram');
        $this->assertEquals('orders_engine', $r3['engine']);
        $this->assertStringContainsString('تم استلام وتسجيل طلبك بنجاح', $r3['reply']);

        $order = Order::where('company_id', $company->id)->where('customer_phone', $igPhone)->first();
        $this->assertNotNull($order);
        $this->assertEquals('instagram', $order->channel);
        $this->assertEquals('فهد السالم', $order->customer_name);
        $this->assertEquals('استلام من المتجر', $order->delivery_address);
        $this->assertEquals(165.0, $order->estimated_total);
        $this->assertNotEmpty($order->custom_fields);
    }
}
