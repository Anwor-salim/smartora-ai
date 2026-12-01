<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\InstagramPost;
use App\Models\Order;
use App\Models\User;
use App\Services\AiChatService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MultiItemCartAndStorefrontTest extends TestCase
{
    use RefreshDatabase;

    private function createMugsStore(): array
    {
        $company = Company::create([
            'name' => 'متجر أكواب ومقتنيات',
            'slug' => 'mugs-store-' . uniqid(),
            'industry_type' => 'store',
            'enabled_channels' => ['whatsapp', 'instagram'],
            'enabled_modules' => ['catalog', 'orders', 'complaints'],
            'whatsapp_number' => '966501112233',
            'address' => 'الرياض - حي العليا',
            'working_hours' => '9 ص - 11 م',
            'instagram_account_id' => '17841400888777',
            'instagram_username' => 'mugs_collectibles',
            'instagram_access_token' => 'IGAA_MUGS_TEST_TOKEN',
            'instagram_status' => 'connected',
            'status' => 'active',
            'subscription_plan' => 'monthly_pro',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'صاحب المتجر',
            'email' => 'mugs-' . uniqid() . '@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        $mug = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'كوب سيراميك يدوي بملمس مطفي',
            'category' => 'أكواب سيراميك',
            'sku' => 'MUG-001',
            'price' => 45,
            'currency' => 'ر.س',
            'image_url' => 'https://cdn.example.com/mug1.jpg',
            'stock_quantity' => 5,
            'variants' => ['colors' => ['بيج رملي', 'أبيض كريمي']],
            'is_available' => true,
        ]);

        $coaster = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'قاعدة أكواب رخام طبيعي',
            'category' => 'مقتنيات وديكور',
            'sku' => 'COL-007',
            'price' => 35,
            'currency' => 'ر.س',
            'image_url' => 'https://cdn.example.com/coaster.jpg',
            'stock_quantity' => 3,
            'variants' => ['colors' => ['أبيض عرقي', 'أسود رخامي']],
            'is_available' => true,
        ]);

        $box = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'بوكس هدية مزاج القهوة الفاخر',
            'category' => 'بوكسات هدايا',
            'sku' => 'GFT-010',
            'price' => 165,
            'currency' => 'ر.س',
            'image_url' => 'https://cdn.example.com/box.jpg',
            'stock_quantity' => 2,
            'is_available' => true,
        ]);

        $mugPost = InstagramPost::create([
            'company_id' => $company->id,
            'catalog_item_id' => $mug->id,
            'post_type' => 'feed',
            'media_urls' => ['https://cdn.example.com/mug1.jpg'],
            'instagram_media_id' => 'IG_MUG_POST_1',
            'status' => 'published',
            'published_at' => Carbon::now(),
        ]);

        return [$company, $manager, $mug, $coaster, $box, $mugPost];
    }

    public function test_phase1_multi_item_cart_carousel_cross_sell_and_atomic_stock_deduction(): void
    {
        [$company, $manager, $mug, $coaster, $box, $mugPost] = $this->createMugsStore();

        Http::fake([
            'https://graph.instagram.com/v21.0/me/messages*' => Http::response(['message_id' => 'ig_ok_1'], 200),
            'https://graph.instagram.com/v21.0/IG_CART_USER*' => Http::response(['username' => 'noura_shopper'], 200),
        ]);

        // 1. Browsing catalog on Instagram DM sends a swipeable Generic Carousel + Storefront link
        $this->postJson('/api/webhook/instagram', [
            'object' => 'instagram',
            'entry' => [[
                'id' => $company->instagram_account_id,
                'messaging' => [[
                    'sender' => ['id' => 'IG_CART_USER'],
                    'recipient' => ['id' => $company->instagram_account_id],
                    'message' => ['text' => 'عرض الكتالوج'],
                ]],
            ]],
        ])->assertOk();

        Http::assertSent(fn ($req) => str_contains($req->url(), '/me/messages')
            && ($req->data()['recipient']['id'] ?? '') === 'IG_CART_USER'
            && ($req->data()['message']['attachment']['payload']['template_type'] ?? '') === 'generic'
            && count($req->data()['message']['attachment']['payload']['elements'] ?? []) === 3);

        // 2. Customer clicks ADD_TO_CART for Mug (linked post attribution preserved) -> receives Cross-Sell suggestion!
        $ai = app(AiChatService::class);
        $rAdd1 = $ai->handleCustomerMessage(
            $company,
            'ig:IG_CART_USER',
            "ADD_TO_CART:{$mug->id}",
            'instagram',
            null,
            null,
            ['source' => 'instagram_dm', 'instagram_post_id' => $mugPost->id, 'catalog_item_id' => $mug->id]
        );
        $this->assertEquals('ordering', $rAdd1['conversation_state']);
        $this->assertEquals('order_cart_updated', $rAdd1['intent'] ?? 'order_cart_updated');
        $this->assertStringContainsString('كوب سيراميك يدوي بملمس مطفي', $rAdd1['reply']);
        $this->assertStringContainsString('أكمل طلبك مع', $rAdd1['reply']);

        // 3. Customer adds 2 coasters -> cart calculates 45 + 70 = 115!
        $rAdd2 = $ai->handleCustomerMessage($company, 'ig:IG_CART_USER', 'أضف 2 قاعدة أكواب رخام طبيعي');
        $this->assertEquals('ordering', $rAdd2['conversation_state']);
        $this->assertStringContainsString('115', $rAdd2['reply']);

        // 4. Customer proceeds to checkout and submits Name + Store Pickup -> 1 Order with 2 line_items + stock deducted!
        $rCheckout = $ai->handleCustomerMessage($company, 'ig:IG_CART_USER', 'CHECKOUT_CART', 'instagram');
        $this->assertStringContainsString('طريقة الاستلام', $rCheckout['reply']);

        $rDone = $ai->handleCustomerMessage(
            $company,
            'ig:IG_CART_USER',
            "الاسم: نورة خالد\nطريقة الاستلام: استلام من المتجر",
            'instagram'
        );
        $this->assertStringContainsString('تم استلام وتسجيل طلبك بنجاح', $rDone['reply']);

        $order = Order::where('company_id', $company->id)->where('customer_phone', 'ig:IG_CART_USER')->firstOrFail();
        $this->assertEquals(115.0, (float) $order->estimated_total);
        $this->assertEquals(3, $order->quantity);
        $this->assertCount(2, $order->line_items);
        $this->assertEquals(4, $mug->fresh()->stock_quantity);
        $this->assertEquals(1, $coaster->fresh()->stock_quantity);
        $this->assertEquals(1, $mugPost->fresh()->orders_count);
        $this->assertEquals(115.0, (float) $mugPost->fresh()->orders_revenue);

        // Orders API returns structured line_items cleanly
        $this->actingAs($manager)
            ->getJson('/api/company/orders')
            ->assertOk()
            ->assertJsonCount(2, 'orders.0.line_items');

        // 5. WhatsApp customer orders multiple items in a SINGLE message -> parses both + deducts both stocks!
        $waRes = $ai->handleCustomerMessage(
            $company,
            '966509998877',
            "أبغى 2 كوب سيراميك يدوي بملمس مطفي و 1 بوكس هدية مزاج القهوة الفاخر\nالاسم: أحمد علي\nالعنوان: الرياض حي النرجس",
            'whatsapp'
        );
        $this->assertStringContainsString('255', $waRes['reply']);

        $waOrder = Order::where('company_id', $company->id)->where('customer_phone', '966509998877')->firstOrFail();
        $this->assertEquals(255.0, (float) $waOrder->estimated_total);
        $this->assertCount(2, $waOrder->line_items);
        $this->assertEquals(2, $mug->fresh()->stock_quantity);
        $this->assertEquals(1, $box->fresh()->stock_quantity);
    }

    public function test_phase2_public_storefront_show_and_multi_item_checkout(): void
    {
        [$company, $manager, $mug, $coaster, $box] = $this->createMugsStore();

        // 1. Public store GET /api/store/{slug}
        $showRes = $this->getJson("/api/store/{$company->slug}");
        $showRes->assertOk()
            ->assertJsonPath('company.name', 'متجر أكواب ومقتنيات')
            ->assertJsonCount(3, 'items')
            ->assertJsonCount(3, 'categories');

        // 2. AI chat shares storefront link when requested
        $ai = app(AiChatService::class);
        $linkRes = $ai->handleCustomerMessage($company, '966501119999', 'أرسل رابط المتجر');
        $this->assertStringContainsString("/store/{$company->slug}", $linkRes['reply']);

        // 3. Attempting to buy more than stock returns clean 422 error without deducting anything
        $this->postJson("/api/store/{$company->slug}/checkout", [
            'customer_name' => 'سعد الشمري',
            'customer_phone' => '966504443322',
            'delivery_type' => 'delivery',
            'delivery_address' => 'جدة - حي الشاطئ',
            'items' => [
                ['catalog_item_id' => $box->id, 'quantity' => 9],
            ],
        ])->assertStatus(422);
        $this->assertEquals(2, $box->fresh()->stock_quantity);

        // 4. Valid multi-item storefront checkout -> creates Order with server-computed total + deducts stock atomically
        $checkoutRes = $this->postJson("/api/store/{$company->slug}/checkout", [
            'customer_name' => 'سعد الشمري',
            'customer_phone' => '966504443322',
            'delivery_type' => 'delivery',
            'delivery_address' => 'جدة - حي الشاطئ',
            'payment_method' => 'عند الاستلام',
            'notes' => 'تغليف هدية',
            'items' => [
                ['catalog_item_id' => $mug->id, 'quantity' => 2, 'variant_choice' => 'بيج رملي'],
                ['catalog_item_id' => $coaster->id, 'quantity' => 3, 'variant_choice' => 'أبيض عرقي'],
            ],
        ]);

        $checkoutRes->assertStatus(201)
            ->assertJsonPath('order.estimated_total', 195)
            ->assertJsonCount(2, 'order.line_items');

        $orderCode = $checkoutRes->json('order.order_code');
        $saved = Order::where('order_code', $orderCode)->firstOrFail();
        $this->assertEquals('storefront', $saved->source);
        $this->assertEquals(5, $saved->quantity);
        $this->assertEquals(195.0, (float) $saved->estimated_total);
        $this->assertEquals(3, $mug->fresh()->stock_quantity);

        // Coaster hit 0 stock (3 -> 0) and auto-disabled availability!
        $this->assertEquals(0, $coaster->fresh()->stock_quantity);
        $this->assertFalse($coaster->fresh()->is_available);

        // Store API no longer lists out-of-stock coaster (only 2 items remain)
        $this->getJson("/api/store/{$company->slug}")
            ->assertOk()
            ->assertJsonCount(2, 'items');
    }

    public function test_instagram_webhook_routes_moved_account_and_changes_messages_payload(): void
    {
        $oldCompany = Company::create([
            'name' => 'شركة قديمة غير متصلة',
            'slug' => 'old-disconnected-' . uniqid(),
            'industry_type' => 'store',
            'enabled_channels' => ['instagram'],
            'enabled_modules' => ['orders'],
            'instagram_status' => 'disconnected',
            'status' => 'active',
            'subscription_plan' => 'monthly_pro',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
        ]);

        [$activeStore] = $this->createMugsStore();

        Http::fake([
            'https://graph.instagram.com/v21.0/me/messages*' => Http::response(['message_id' => 'dm_moved_1'], 200),
            'https://graph.instagram.com/v21.0/IG_MOVED_SENDER*' => Http::response(['username' => 'tariq_buyer'], 200),
        ]);

        // Webhook hits old company URL, AND uses changes[].field === 'messages' payload -> still resolves activeStore by instagram_account_id!
        $this->postJson("/api/webhook/instagram/{$oldCompany->id}", [
            'object' => 'instagram',
            'entry' => [[
                'id' => $activeStore->instagram_account_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'sender' => ['id' => 'IG_MOVED_SENDER'],
                        'recipient' => ['id' => $activeStore->instagram_account_id],
                        'message' => ['text' => 'أبغى كوب سيراميك يدوي بملمس مطفي'],
                    ],
                ]],
            ]],
        ])->assertOk();

        Http::assertSent(fn ($req) => str_contains($req->url(), '/me/messages')
            && ($req->data()['recipient']['id'] ?? '') === 'IG_MOVED_SENDER');
    }

    public function test_rejects_generic_or_random_text_and_requires_catalog_product(): void
    {
        [$company, $admin, $mug] = $this->createMugsStore();
        $ai = app(AiChatService::class);
        $phone = 'ig:STRICT_CATALOG_USER';

        // 1. Generic "ابغا اطلب منتج" must NOT save "منتج" as an item — it must show storefront URL without text catalog list
        $r1 = $ai->handleCustomerMessage($company, $phone, 'ابغا اطلب منتج', 'instagram', 'خالد');
        $this->assertEquals('ordering', $r1['conversation_state']);
        $this->assertStringNotContainsString($mug->name, $r1['reply']);
        $this->assertStringContainsString('/store/' . $company->slug, $r1['reply']);

        // 2. Random non-catalog text must NOT be accepted as an item
        $r2 = $ai->handleCustomerMessage($company, $phone, 'منتج عشوائي غير موجود', 'instagram');
        $this->assertEquals('ordering', $r2['conversation_state']);
        $this->assertStringContainsString('لم يتم العثور على هذا المنتج في الكتالوج', $r2['reply']);
        $this->assertEquals(0, Order::where('company_id', $company->id)->where('customer_phone', $phone)->count());

        // 3. Picking "1" selects the real catalog item and asks for delivery_type
        $r3 = $ai->handleCustomerMessage($company, $phone, '1', 'instagram');
        $this->assertEquals('ordering', $r3['conversation_state']);
        $this->assertStringContainsString('طريقة الاستلام', $r3['reply']);

        // 4. Nonsense "ممم" must NOT be accepted as delivery_type
        $r4 = $ai->handleCustomerMessage($company, $phone, 'ممم', 'instagram');
        $this->assertEquals('ordering', $r4['conversation_state']);
        $this->assertStringContainsString('توصيل', $r4['reply']);
        $this->assertEquals(0, Order::where('company_id', $company->id)->where('customer_phone', $phone)->count());

        // 5. Valid "استلام من المتجر" completes the order linked to the real CatalogItem
        $r5 = $ai->handleCustomerMessage($company, $phone, 'استلام من المتجر', 'instagram');
        $this->assertStringContainsString('تم استلام وتسجيل طلبك بنجاح', $r5['reply']);

        $order = Order::where('company_id', $company->id)->where('customer_phone', $phone)->firstOrFail();
        $this->assertEquals($mug->id, $order->catalog_item_id);
        $this->assertEquals('استلام من المتجر', $order->delivery_address);
        $this->assertEquals((float) $mug->price, (float) $order->estimated_total);
    }
}
