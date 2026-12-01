<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\InstagramPost;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use App\Services\AutomationService;
use App\Services\InstagramPublishingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstagramStoreCommerceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('GEMINI_API_KEY=');
        putenv('OPENAI_API_KEY=');
    }

    private function createStoreAndManager(): array
    {
        $company = Company::create([
            'name' => 'متجر الأناقة',
            'slug' => 'elegance-store-' . uniqid(),
            'industry_type' => 'store',
            'enabled_channels' => ['whatsapp', 'instagram'],
            'enabled_modules' => ['catalog', 'orders', 'complaints', 'reminders'],
            'instagram_account_id' => '17841400999888',
            'instagram_username' => 'elegance_store',
            'instagram_access_token' => 'IGAA_TEST_TOKEN_123',
            'instagram_status' => 'connected',
            'instagram_comment_reply_enabled' => true,
            'instagram_comment_public_reply' => "تم إرسال السعر على الخاص 📩\nتفاصيل المنتج في رسائلك الخاصة 💌",
            'status' => 'active',
            'subscription_plan' => 'monthly_pro',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير المتجر',
            'email' => 'store-' . uniqid() . '@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        return [$company, $manager];
    }

    public function test_phase1_catalog_media_stock_variants_and_caption_generation(): void
    {
        [$company, $manager] = $this->createStoreAndManager();

        $res = $this->actingAs($manager)->postJson('/api/company/catalog', [
            'name' => 'حقيبة جلد فاخرة',
            'category' => 'حقائب',
            'price' => 240,
            'currency' => 'ر.س',
            'description' => 'جلد طبيعي إيطالي مع حزام كتف قابل للتعديل',
            'image_url' => 'https://cdn.example.com/bags/bag-1.jpg',
            'gallery_urls' => ['https://cdn.example.com/bags/bag-1.jpg', 'https://cdn.example.com/bags/bag-2.jpg'],
            'stock_quantity' => 5,
            'variants' => [
                'colors' => ['أسود', 'بني'],
                'sizes' => ['وسط', 'كبير'],
            ],
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('item.image_url', 'https://cdn.example.com/bags/bag-1.jpg')
            ->assertJsonPath('item.stock_quantity', 5)
            ->assertJsonPath('item.variants.colors.0', 'أسود');

        $itemId = (int) $res->json('item.id');

        $capRes = $this->actingAs($manager)->postJson("/api/company/catalog/{$itemId}/generate-caption");
        $capRes->assertOk();
        $this->assertStringContainsString('حقيبة جلد فاخرة', $capRes->json('caption'));
        $this->assertStringContainsString('240', $capRes->json('caption'));
    }

    public function test_phase1_instagram_publish_carousel_story_schedule_and_import(): void
    {
        [$company, $manager] = $this->createStoreAndManager();

        $item = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'ساعة كلاسيكية',
            'category' => 'ساعات',
            'price' => 350,
            'currency' => 'ر.س',
            'image_url' => 'https://cdn.example.com/watch-1.jpg',
            'gallery_urls' => ['https://cdn.example.com/watch-1.jpg', 'https://cdn.example.com/watch-2.jpg'],
            'stock_quantity' => 8,
            'is_available' => true,
        ]);

        Http::fake([
            'https://graph.instagram.com/v21.0/me/media_publish' => Http::response(['id' => 'IG_MEDIA_9001'], 200),
            'https://graph.instagram.com/v21.0/me/media' => Http::response(['id' => 'IG_CONT_1'], 200),
            'https://graph.instagram.com/v21.0/IG_MEDIA_9001*' => Http::response(['id' => 'IG_MEDIA_9001', 'permalink' => 'https://instagram.com/p/ABC9001/'], 200),
        ]);

        // 1. Publish immediate feed post from product
        $pubFeed = $this->actingAs($manager)->postJson('/api/company/channels/instagram/posts', [
            'catalog_item_id' => $item->id,
            'post_type' => 'feed',
            'action' => 'publish_now',
        ]);
        $pubFeed->assertStatus(201)
            ->assertJsonPath('post.status', 'published')
            ->assertJsonPath('post.instagram_media_id', 'IG_MEDIA_9001')
            ->assertJsonPath('post.catalog_item_id', $item->id);

        // 2. Publish Carousel & Story
        $pubCarousel = $this->actingAs($manager)->postJson('/api/company/channels/instagram/posts', [
            'catalog_item_id' => $item->id,
            'post_type' => 'carousel',
            'media_urls' => ['https://cdn.example.com/watch-1.jpg', 'https://cdn.example.com/watch-2.jpg'],
            'action' => 'publish_now',
        ]);
        $pubCarousel->assertStatus(201)->assertJsonPath('post.post_type', 'carousel');

        $pubStory = $this->actingAs($manager)->postJson('/api/company/channels/instagram/posts', [
            'catalog_item_id' => $item->id,
            'post_type' => 'story',
            'action' => 'publish_now',
        ]);
        $pubStory->assertStatus(201)->assertJsonPath('post.post_type', 'story');

        // 3. Scheduled post runs via artisan command
        $schedPost = InstagramPost::create([
            'company_id' => $company->id,
            'catalog_item_id' => $item->id,
            'post_type' => 'feed',
            'caption' => 'عرض مجدول',
            'media_urls' => ['https://cdn.example.com/watch-1.jpg'],
            'status' => 'scheduled',
            'scheduled_at' => Carbon::now()->subMinute(),
        ]);

        $this->artisan('smartora:publish-instagram-posts')->assertExitCode(0);
        $this->assertEquals('published', $schedPost->fresh()->status);
        $this->assertEquals('IG_MEDIA_9001', $schedPost->fresh()->instagram_media_id);

        // 4. Import existing Instagram media and link to product
        Http::fake([
            'https://graph.instagram.com/v21.0/me/media*' => Http::response([
                'data' => [
                    [
                        'id' => 'IG_OLD_777',
                        'caption' => 'منشور قديم قبل الربط',
                        'media_type' => 'IMAGE',
                        'media_url' => 'https://cdn.example.com/old.jpg',
                        'permalink' => 'https://instagram.com/p/OLD777/',
                        'timestamp' => Carbon::now()->subDays(3)->toIso8601String(),
                    ],
                ],
            ], 200),
        ]);

        $impRes = $this->actingAs($manager)->postJson('/api/company/channels/instagram/posts/import');
        $impRes->assertOk()->assertJsonPath('imported', 1);

        $importedPost = InstagramPost::where('instagram_media_id', 'IG_OLD_777')->firstOrFail();
        $this->actingAs($manager)
            ->putJson("/api/company/channels/instagram/posts/{$importedPost->id}/link-product", [
                'catalog_item_id' => $item->id,
            ])
            ->assertOk()
            ->assertJsonPath('post.catalog_item_id', $item->id);

        // 5. Daily 50-post rate limit guard
        for ($i = 0; $i < InstagramPublishingService::MAX_DAILY_POSTS; $i++) {
            InstagramPost::create([
                'company_id' => $company->id,
                'post_type' => 'feed',
                'media_urls' => ['https://cdn.example.com/watch-1.jpg'],
                'status' => 'published',
                'published_at' => Carbon::now(),
            ]);
        }

        $limitRes = $this->actingAs($manager)->postJson('/api/company/channels/instagram/posts', [
            'catalog_item_id' => $item->id,
            'post_type' => 'feed',
            'action' => 'publish_now',
        ]);
        $limitRes->assertStatus(422);
        $this->assertStringContainsString('50', $limitRes->json('message'));
    }

    public function test_phase2_comment_story_vision_product_card_and_stock_deduction(): void
    {
        [$company] = $this->createStoreAndManager();

        $perfume = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'عطر الفخامة الملكي',
            'category' => 'عطور',
            'price' => 190,
            'currency' => 'ر.س',
            'description' => 'ثبات 24 ساعة',
            'image_url' => 'https://cdn.example.com/perfume.jpg',
            'stock_quantity' => 2,
            'variants' => ['sizes' => ['50ml', '100ml']],
            'is_available' => true,
        ]);

        $altPerfume = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'عطر المسك الأصيل',
            'category' => 'عطور',
            'price' => 150,
            'currency' => 'ر.س',
            'stock_quantity' => 10,
            'is_available' => true,
        ]);

        $post = InstagramPost::create([
            'company_id' => $company->id,
            'catalog_item_id' => $perfume->id,
            'post_type' => 'feed',
            'media_urls' => ['https://cdn.example.com/perfume.jpg'],
            'instagram_media_id' => 'IG_POST_PERFUME_1',
            'status' => 'published',
            'published_at' => Carbon::now(),
        ]);

        $storyPost = InstagramPost::create([
            'company_id' => $company->id,
            'catalog_item_id' => $perfume->id,
            'post_type' => 'story',
            'media_urls' => ['https://cdn.example.com/perfume.jpg'],
            'instagram_media_id' => 'IG_STORY_PERFUME_1',
            'status' => 'published',
            'published_at' => Carbon::now(),
        ]);

        Http::fake([
            'https://graph.instagram.com/v21.0/me/messages*' => Http::response(['message_id' => 'ig_msg_1'], 200),
            'https://graph.instagram.com/v21.0/COMMENT_1/replies*' => Http::response(['id' => 'reply_1'], 200),
            'https://graph.instagram.com/v21.0/SENDER_STORY*' => Http::response(['username' => 'sara_buyer'], 200),
            'https://graph.instagram.com/v21.0/SENDER_VISION*' => Http::response(['username' => 'omar_buyer'], 200),
            'https://lookaside.example.com/shot.jpg' => Http::response("\x89PNG\r\n\x1a\nFAKE_SHOT", 200, ['Content-Type' => 'image/png']),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => "{\"catalog_item_id\": {$perfume->id}}"]]],
                ]],
            ], 200),
        ]);

        // 1. Comment "بكم؟" on linked post -> Private reply includes exact price + public comment reply rotated + comments_count++
        $this->postJson('/api/webhook/instagram', [
            'object' => 'instagram',
            'entry' => [[
                'id' => $company->instagram_account_id,
                'changes' => [[
                    'field' => 'comments',
                    'value' => [
                        'id' => 'COMMENT_1',
                        'text' => 'بكم السعر؟',
                        'from' => ['id' => 'IG_USER_10', 'username' => 'ali_shopper'],
                        'media' => ['id' => 'IG_POST_PERFUME_1'],
                    ],
                ]],
            ]],
        ])->assertOk();

        $this->assertEquals(1, $post->fresh()->comments_count);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/me/messages')
            && ($req->data()['recipient']['comment_id'] ?? '') === 'COMMENT_1'
            && str_contains((string) ($req->data()['message']['text'] ?? ''), '190 ر.س'));
        Http::assertSent(fn ($req) => str_contains($req->url(), '/COMMENT_1/replies'));

        // 2. Story reply DM -> sends Product Generic Card + Quick Replies + increments dm_inquiries_count
        $this->postJson('/api/webhook/instagram', [
            'object' => 'instagram',
            'entry' => [[
                'id' => $company->instagram_account_id,
                'messaging' => [[
                    'sender' => ['id' => 'SENDER_STORY'],
                    'recipient' => ['id' => $company->instagram_account_id],
                    'message' => [
                        'text' => 'متوفر؟',
                        'reply_to' => ['story' => ['id' => 'IG_STORY_PERFUME_1']],
                    ],
                ]],
            ]],
        ])->assertOk();

        $this->assertEquals(1, $storyPost->fresh()->dm_inquiries_count);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/me/messages')
            && ($req->data()['recipient']['id'] ?? '') === 'SENDER_STORY'
            && ($req->data()['message']['attachment']['payload']['template_type'] ?? '') === 'generic');
        Http::assertSent(fn ($req) => str_contains($req->url(), '/me/messages')
            && ($req->data()['recipient']['id'] ?? '') === 'SENDER_STORY'
            && !empty($req->data()['message']['quick_replies']));

        // 3. Screenshot DM with Gemini Vision key -> matches perfume
        putenv('GEMINI_API_KEY=AIzaFakeVisionKey123456');
        $this->postJson('/api/webhook/instagram', [
            'object' => 'instagram',
            'entry' => [[
                'id' => $company->instagram_account_id,
                'messaging' => [[
                    'sender' => ['id' => 'SENDER_VISION'],
                    'recipient' => ['id' => $company->instagram_account_id],
                    'message' => [
                        'attachments' => [[
                            'type' => 'image',
                            'payload' => ['url' => 'https://lookaside.example.com/shot.jpg'],
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();
        putenv('GEMINI_API_KEY=');

        Http::assertSent(fn ($req) => str_contains($req->url(), '/me/messages')
            && ($req->data()['recipient']['id'] ?? '') === 'SENDER_VISION'
            && str_contains((string) ($req->data()['message']['quick_replies'][0]['payload'] ?? ''), "ORDER_ITEM:{$perfume->id}"));

        // 4. Customer clicks ORDER_ITEM quick reply on SENDER_STORY -> picks variant -> submits Name + Address -> creates order + deducts stock (2 -> 0 -> unavailable!)
        $this->postJson('/api/webhook/instagram', [
            'object' => 'instagram',
            'entry' => [[
                'id' => $company->instagram_account_id,
                'messaging' => [[
                    'sender' => ['id' => 'SENDER_STORY'],
                    'recipient' => ['id' => $company->instagram_account_id],
                    'message' => [
                        'text' => 'اطلب الآن',
                        'quick_reply' => ['payload' => "ORDER_ITEM:{$perfume->id}"],
                    ],
                ]],
            ]],
        ])->assertOk();

        // Sends variant choice + name + address in follow-up messages
        $this->postJson('/api/webhook/instagram', [
            'object' => 'instagram',
            'entry' => [[
                'id' => $company->instagram_account_id,
                'messaging' => [[
                    'sender' => ['id' => 'SENDER_STORY'],
                    'recipient' => ['id' => $company->instagram_account_id],
                    'message' => ['text' => "100ml\nالاسم: سارة منصور\nالعنوان: جدة - حي الروضة"],
                ]],
            ]],
        ])->assertOk();

        $order = Order::where('company_id', $company->id)->where('customer_phone', 'ig:SENDER_STORY')->first();
        $this->assertNotNull($order);
        $this->assertEquals($perfume->id, $order->catalog_item_id);
        $this->assertEquals($storyPost->id, $order->instagram_post_id);
        $this->assertEquals(190.0, (float) $order->estimated_total);

        // Stock decremented 2 -> 1
        $this->assertEquals(1, $perfume->fresh()->stock_quantity);
        $this->assertTrue($perfume->fresh()->is_available);
        $this->assertEquals(1, $storyPost->fresh()->orders_count);
        $this->assertEquals(190.0, (float) $storyPost->fresh()->orders_revenue);

        // Mark perfume out of stock -> inquiry recommends alternative ($altPerfume)
        $perfume->update(['stock_quantity' => 0, 'is_available' => false]);
        $ai = app(\App\Services\AiChatService::class);
        $oosRes = $ai->handleCustomerMessage($company, 'ig:TEST_OOS', 'كم سعر عطر الفخامة الملكي؟', 'instagram');
        $this->assertStringContainsString('نفدت كميته', $oosRes['reply']);
        $this->assertStringContainsString('عطر المسك الأصيل', $oosRes['reply']);
    }

    public function test_phase3_analytics_and_24h_compliant_abandoned_order_followup(): void
    {
        [$company, $manager] = $this->createStoreAndManager();
        $company->update([
            'settings' => [
                'abandoned_followup_enabled' => true,
            ],
        ]);

        $item = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'جاكيت شتوي',
            'price' => 280,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        InstagramPost::create([
            'company_id' => $company->id,
            'catalog_item_id' => $item->id,
            'post_type' => 'feed',
            'media_urls' => ['https://cdn.example.com/jacket.jpg'],
            'instagram_media_id' => 'IG_ANALYTICS_1',
            'status' => 'published',
            'published_at' => Carbon::now(),
            'comments_count' => 8,
            'dm_inquiries_count' => 2,
            'orders_count' => 2,
            'orders_revenue' => 560.0,
        ]);

        // 1. Analytics endpoint returns totals & conversion rate (2 / 10 = 20%)
        $anaRes = $this->actingAs($manager)->getJson('/api/company/channels/instagram/analytics');
        $anaRes->assertOk()
            ->assertJsonPath('summary.total_posts', 1)
            ->assertJsonPath('summary.total_comments', 8)
            ->assertJsonPath('summary.total_dm_inquiries', 2)
            ->assertJsonPath('summary.total_orders', 2)
            ->assertJsonPath('summary.total_revenue', 560)
            ->assertJsonPath('summary.conversion_rate', 20);

        // 2. 24h compliant abandoned-cart follow-up:
        // Conversation A: last inbound message 2h ago (inside 23h window) -> SHOULD send
        $convWithin = Conversation::create([
            'company_id' => $company->id,
            'customer_phone' => 'ig:CUST_WITHIN',
            'customer_name' => 'ليلى',
            'channel' => 'instagram',
            'status' => 'active',
            'conversation_state' => 'ordering',
            'last_interaction_at' => Carbon::now()->subHours(2),
            'context_data' => [
                'order_draft' => ['items' => 'جاكيت شتوي'],
            ],
        ]);
        $m1 = Message::create([
            'conversation_id' => $convWithin->id,
            'sender' => 'customer',
            'message' => 'أبغى أطلب جاكيت شتوي',
        ]);
        $m1->forceFill(['created_at' => Carbon::now()->subHours(2)])->save();

        // Conversation B: last inbound message 25h ago (outside Meta 24h policy window) -> MUST skip!
        $convExpired = Conversation::create([
            'company_id' => $company->id,
            'customer_phone' => 'ig:CUST_EXPIRED',
            'customer_name' => 'نورة',
            'channel' => 'instagram',
            'status' => 'active',
            'conversation_state' => 'ordering',
            'last_interaction_at' => Carbon::now()->subHours(25),
            'context_data' => [
                'order_draft' => ['items' => 'جاكيت شتوي'],
            ],
        ]);
        $m2 = Message::create([
            'conversation_id' => $convExpired->id,
            'sender' => 'customer',
            'message' => 'أبغى أطلب جاكيت شتوي',
        ]);
        $m2->forceFill(['created_at' => Carbon::now()->subHours(25)])->save();

        Http::fake([
            'https://graph.instagram.com/v21.0/me/messages*' => Http::response(['message_id' => 'followup_ok'], 200),
        ]);

        $stats = app(AutomationService::class)->processDueReminders($company->fresh());
        $this->assertEquals(1, $stats['abandoned_followups']);

        Http::assertSent(fn ($req) => ($req->data()['recipient']['id'] ?? '') === 'CUST_WITHIN'
            && str_contains((string) ($req->data()['message']['text'] ?? ''), 'جاكيت شتوي'));
        Http::assertNotSent(fn ($req) => ($req->data()['recipient']['id'] ?? '') === 'CUST_EXPIRED');
    }

    public function test_unified_login_oauth_url_and_callback_connects_account_and_subscribes_webhooks(): void
    {
        [$company, $manager] = $this->createStoreAndManager();
        $company->update([
            'instagram_account_id' => null,
            'instagram_username' => null,
            'instagram_access_token' => null,
            'instagram_status' => 'disconnected',
        ]);

        config([
            'services.meta_instagram.app_id' => '111222333',
            'services.meta_instagram.app_secret' => 'test_secret_xyz',
            'services.meta_instagram.config_id' => '999888777',
            'services.meta_instagram.verify_token' => 'test_verify_tok',
        ]);

        $statusRes = $this->actingAs($manager)->getJson('/api/company/channels/instagram');
        $statusRes->assertOk()
            ->assertJsonPath('is_oauth_configured', true);

        $oauthUrl = (string) $statusRes->json('oauth_url');
        $this->assertStringStartsWith('https://www.facebook.com/v21.0/dialog/oauth?', $oauthUrl);
        $this->assertStringContainsString('config_id=999888777', $oauthUrl);
        $this->assertStringContainsString('client_id=111222333', $oauthUrl);

        parse_str((string) parse_url($oauthUrl, PHP_URL_QUERY), $queryParams);
        $state = $queryParams['state'] ?? '';
        $this->assertNotSame('', $state);

        Http::fake([
            'https://graph.facebook.com/v21.0/oauth/access_token*' => Http::response([
                'access_token' => 'EAA_UNIFIED_TOKEN',
                'token_type' => 'bearer',
            ], 200),
            'https://graph.facebook.com/v21.0/me/assigned_instagram_accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '17841400777666',
                        'username' => 'mugs_shop',
                        'name' => 'متجر الأكواب',
                    ],
                ],
            ], 200),
            'https://graph.facebook.com/v21.0/17841400777666/subscribed_apps*' => Http::response([
                'success' => true,
            ], 200),
        ]);

        $callbackRes = $this->get('/company/instagram/oauth/callback?code=TEST_CODE&state=' . urlencode($state));
        $callbackRes->assertRedirect();
        $this->assertStringContainsString('oauth=success', (string) $callbackRes->headers->get('Location'));

        $company->refresh();
        $this->assertEquals('17841400777666', $company->instagram_account_id);
        $this->assertEquals('mugs_shop', $company->instagram_username);
        $this->assertEquals('EAA_UNIFIED_TOKEN', $company->instagram_access_token);
        $this->assertEquals('connected', $company->instagram_status);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/17841400777666/subscribed_apps')
            && $req->method() === 'POST'
            && str_contains($req->data()['subscribed_fields'] ?? '', 'messages'));
    }

    public function test_catalog_image_upload_converts_png_to_jpeg_and_blocks_localhost_publish(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        [$company, $manager] = $this->createStoreAndManager();

        $item = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'كوب اختبار',
            'price' => 45,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        // Even when config('app.url') defaults to http://localhost, request host is preserved cleanly as HTTPS JPEG URL
        config(['app.url' => 'http://localhost']);
        $png = \Illuminate\Http\UploadedFile::fake()->image('mug.png', 300, 300);

        $uploadRes = $this->actingAs($manager)
            ->post('https://smartora.orderssoft.com/api/company/catalog/' . $item->id . '/image', [
                'image' => $png,
            ], ['Accept' => 'application/json']);

        $uploadRes->assertOk();
        $savedUrl = (string) $uploadRes->json('image_url');
        $this->assertStringStartsWith('https://smartora.orderssoft.com/api/public-media/', $savedUrl);
        $this->assertStringEndsWith('.jpg', $savedUrl);

        // Uploaded public-media endpoint serves explicitly as image/jpeg without auth
        $relPath = substr($savedUrl, strlen('https://smartora.orderssoft.com'));
        $serveRes = $this->get($relPath);
        $serveRes->assertOk();
        $this->assertStringContainsString('image/jpeg', (string) $serveRes->headers->get('Content-Type'));

        // Missing local file rejects early with clear Arabic error instead of sending 404 JSON to Meta
        $missingPub = $this->actingAs($manager)->postJson('/api/company/channels/instagram/posts', [
            'catalog_item_id' => $item->id,
            'post_type' => 'feed',
            'media_urls' => ['https://smartora.orderssoft.com/api/public-media/catalog/999/missing.jpg'],
            'action' => 'publish_now',
        ]);
        $missingPub->assertStatus(422);
        $this->assertStringContainsString('غير موجود', $missingPub->json('message'));

        // Localhost media URLs are rejected clearly before calling Meta
        $badPub = $this->actingAs($manager)->postJson('/api/company/channels/instagram/posts', [
            'catalog_item_id' => $item->id,
            'post_type' => 'feed',
            'media_urls' => ['http://localhost/api/public-media/test.jpg'],
            'action' => 'publish_now',
        ]);
        $badPub->assertStatus(422);
        $this->assertStringContainsString('localhost', $badPub->json('message'));
    }
}
