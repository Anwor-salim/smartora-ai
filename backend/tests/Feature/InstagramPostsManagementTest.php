<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\InstagramPost;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstagramPostsManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createStoreAndManager(): array
    {
        $company = Company::create([
            'name' => 'متجر سمارتورا',
            'slug' => 'smartora-ig-' . uniqid(),
            'industry_type' => 'store',
            'enabled_channels' => ['whatsapp', 'instagram'],
            'enabled_modules' => ['catalog', 'orders', 'complaints', 'reminders'],
            'instagram_account_id' => '17841400999888',
            'instagram_username' => 'smartora_shop',
            'instagram_access_token' => 'IGAA_TEST_TOKEN_XYZ',
            'instagram_status' => 'connected',
            'instagram_comment_reply_enabled' => true,
            'status' => 'active',
            'subscription_plan' => 'monthly_pro',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير المتجر',
            'email' => 'ig-mgr-' . uniqid() . '@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_manager',
            'is_active' => true,
        ]);

        return [$company, $manager];
    }

    public function test_sync_all_media_and_stories_stores_metrics_and_handles_low_viewer_stories_safely(): void
    {
        [$company, $manager] = $this->createStoreAndManager();

        // ستوري سابقة منتهية الصلاحية يجب تعليمها كمؤرشفة دون مسح أرقامها
        $oldStory = InstagramPost::create([
            'company_id' => $company->id,
            'post_type' => 'story',
            'instagram_media_id' => 'STORY_EXPIRED_OLD',
            'media_urls' => ['https://cdn.example.com/old-story.jpg'],
            'status' => 'published',
            'views_count' => 840,
            'reach_count' => 710,
            'is_story_expired' => false,
            'published_at' => Carbon::now()->subHours(28),
        ]);

        Http::fake([
            '*/17841400999888/media*' => Http::response(['data' => []], 200),
            '*/me/media*' => Http::response([
                'data' => [
                    [
                        'id' => 'FEED_POST_1',
                        'caption' => 'عطر الفخامة الجديد',
                        'media_type' => 'IMAGE',
                        'media_url' => 'https://cdn.example.com/perfume.jpg',
                        'permalink' => 'https://www.instagram.com/p/PERFUME1/',
                        'timestamp' => Carbon::now()->subHours(5)->toIso8601String(),
                        'like_count' => 145,
                        'comments_count' => 18,
                        'is_comment_enabled' => true,
                    ],
                ],
            ], 200),
            '*/me/stories*' => Http::response([
                'data' => [
                    [
                        'id' => 'STORY_ACTIVE_1',
                        'media_type' => 'IMAGE',
                        'media_url' => 'https://cdn.example.com/story-active.jpg',
                        'timestamp' => Carbon::now()->subHours(2)->toIso8601String(),
                    ],
                ],
            ], 200),
            '*/FEED_POST_1/insights*' => Http::response([
                'data' => [
                    ['name' => 'views', 'values' => [['value' => 2350]]],
                    ['name' => 'reach', 'values' => [['value' => 1900]]],
                    ['name' => 'saved', 'values' => [['value' => 64]]],
                    ['name' => 'shares', 'values' => [['value' => 29]]],
                ],
            ], 200),
            '*/STORY_ACTIVE_1/insights*' => Http::response([
                'error' => [
                    'code' => 10,
                    'message' => 'Not enough viewers',
                ],
            ], 400),
        ]);

        $res = $this->actingAs($manager)
            ->postJson('/api/company/channels/instagram/posts/sync');

        $res->assertStatus(200)
            ->assertJson([
                'synced' => 1,
                'stories_synced' => 1,
            ]);

        $feed = InstagramPost::where('instagram_media_id', 'FEED_POST_1')->firstOrFail();
        $this->assertSame(145, $feed->likes_count);
        $this->assertSame(18, $feed->comments_count);
        $this->assertSame(2350, $feed->views_count);
        $this->assertSame(1900, $feed->reach_count);
        $this->assertSame(64, $feed->saved_count);
        $this->assertSame(29, $feed->shares_count);
        $this->assertTrue($feed->comments_enabled);

        $activeStory = InstagramPost::where('instagram_media_id', 'STORY_ACTIVE_1')->firstOrFail();
        $this->assertSame('story', $activeStory->post_type);
        $this->assertFalse($activeStory->is_story_expired);
        $this->assertSame(0, $activeStory->views_count);

        $oldStory->refresh();
        $this->assertTrue($oldStory->is_story_expired);
        $this->assertSame(840, $oldStory->views_count);

        $analytics = $this->actingAs($manager)
            ->getJson('/api/company/channels/instagram/analytics');
        $analytics->assertStatus(200)
            ->assertJsonPath('summary.total_likes', 145)
            ->assertJsonPath('summary.total_views', 2350 + 840)
            ->assertJsonPath('summary.stories_count', 2);
    }

    public function test_story_insights_webhook_archives_final_metrics_on_expiry(): void
    {
        [$company] = $this->createStoreAndManager();

        $story = InstagramPost::create([
            'company_id' => $company->id,
            'post_type' => 'story',
            'instagram_media_id' => 'STORY_EXPIRING_99',
            'media_urls' => ['https://cdn.example.com/s99.jpg'],
            'status' => 'published',
            'is_story_expired' => false,
            'published_at' => Carbon::now()->subHours(24),
        ]);

        $resp = $this->postJson("/api/webhook/instagram/{$company->id}", [
            'object' => 'instagram',
            'entry' => [
                [
                    'id' => $company->instagram_account_id,
                    'changes' => [
                        [
                            'field' => 'story_insights',
                            'value' => [
                                'media_id' => 'STORY_EXPIRING_99',
                                'impressions' => 1120,
                                'reach' => 980,
                                'replies' => 14,
                                'shares' => 8,
                                'exits' => 45,
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $resp->assertStatus(200);

        $story->refresh();
        $this->assertTrue($story->is_story_expired);
        $this->assertSame(1120, $story->views_count);
        $this->assertSame(980, $story->reach_count);
        $this->assertSame(14, $story->replies_count);
        $this->assertSame(8, $story->shares_count);
        $this->assertSame(45, $story->exits_count);
    }

    public function test_edit_republish_and_delete_instagram_posts(): void
    {
        [$company, $manager] = $this->createStoreAndManager();

        $item = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'ساعة كلاسيكية',
            'price' => 450,
            'currency' => 'SAR',
            'image_url' => 'https://cdn.example.com/watch.jpg',
            'is_available' => true,
        ]);

        $draft = InstagramPost::create([
            'company_id' => $company->id,
            'post_type' => 'feed',
            'caption' => 'وصف أولي',
            'media_urls' => ['https://cdn.example.com/watch.jpg'],
            'status' => 'draft',
        ]);

        // تعديل مسودة بالكامل (الوصف + الملاحظة + المنتج + الجدولة)
        $editDraftRes = $this->actingAs($manager)
            ->putJson("/api/company/channels/instagram/posts/{$draft->id}", [
                'caption' => 'وصف محدث للساعة الفاخرة',
                'admin_notes' => 'حملة نهاية الأسبوع',
                'catalog_item_id' => $item->id,
                'status' => 'scheduled',
                'scheduled_at' => Carbon::now()->addHours(3)->format('Y-m-d\TH:i'),
            ]);

        $editDraftRes->assertStatus(200)
            ->assertJsonPath('post.caption', 'وصف محدث للساعة الفاخرة')
            ->assertJsonPath('post.admin_notes', 'حملة نهاية الأسبوع')
            ->assertJsonPath('post.status', 'scheduled');

        $published = InstagramPost::create([
            'company_id' => $company->id,
            'post_type' => 'feed',
            'caption' => 'منشور منتهي',
            'media_urls' => ['https://cdn.example.com/watch.jpg'],
            'instagram_media_id' => 'IG_PUBLISHED_500',
            'status' => 'published',
            'comments_enabled' => true,
            'published_at' => Carbon::now()->subHour(),
        ]);

        Http::fake([
            '*/IG_PUBLISHED_500' => function ($request) {
                if ($request->method() === 'DELETE') {
                    return Http::response(['success' => true], 200);
                }
                return Http::response(['success' => true], 200);
            },
            '*/me/media_publish*' => Http::response(['id' => 'IG_REPUBLISHED_901'], 200),
            '*/me/media*' => Http::response(['id' => 'IG_CONTAINER_901'], 200),
            '*/IG_REPUBLISHED_901*' => Http::response(['permalink' => 'https://www.instagram.com/p/RE901/'], 200),
        ]);

        // تعديل منشور منشور: ملاحظة إدارية + إغلاق التعليقات على Meta (مع الحفاظ على الوصف الأصلي)
        $editPubRes = $this->actingAs($manager)
            ->putJson("/api/company/channels/instagram/posts/{$published->id}", [
                'caption' => 'محاولة تغيير وصف منشور',
                'admin_notes' => 'أُغلقت التعليقات بعد انتهاء العرض',
                'comments_enabled' => false,
            ]);

        $editPubRes->assertStatus(200)
            ->assertJsonPath('post.caption', 'منشور منتهي')
            ->assertJsonPath('post.admin_notes', 'أُغلقت التعليقات بعد انتهاء العرض')
            ->assertJsonPath('post.comments_enabled', false);

        Http::assertSent(fn($req) => $req->method() === 'POST'
            && str_contains($req->url(), 'IG_PUBLISHED_500')
            && $req['comment_enabled'] === false);

        // استنساخ وإعادة نشر بوصف جديد
        $republishRes = $this->actingAs($manager)
            ->postJson("/api/company/channels/instagram/posts/{$published->id}/republish", [
                'caption' => 'نسخة محدثة بتخفيض 20% ⌚🔥',
                'catalog_item_id' => $item->id,
                'action' => 'publish_now',
            ]);

        $republishRes->assertStatus(201)
            ->assertJsonPath('post.caption', 'نسخة محدثة بتخفيض 20% ⌚🔥')
            ->assertJsonPath('post.instagram_media_id', 'IG_REPUBLISHED_901')
            ->assertJsonPath('post.status', 'published');

        // حذف المنشور الأصلي مع خيار الحذف من إنستقرام
        $deleteRes = $this->actingAs($manager)
            ->deleteJson("/api/company/channels/instagram/posts/{$published->id}", [
                'delete_from_instagram' => true,
            ]);

        $deleteRes->assertStatus(200)
            ->assertJson(['deleted_from_instagram' => true]);

        $this->assertDatabaseMissing('instagram_posts', ['id' => $published->id]);
        Http::assertSent(fn($req) => $req->method() === 'DELETE' && str_contains($req->url(), 'IG_PUBLISHED_500'));
    }

    public function test_live_comments_moderation_list_reply_hide_and_delete(): void
    {
        [$company, $manager] = $this->createStoreAndManager();

        $post = InstagramPost::create([
            'company_id' => $company->id,
            'post_type' => 'feed',
            'media_urls' => ['https://cdn.example.com/item.jpg'],
            'instagram_media_id' => 'IG_MEDIA_COMMENTS_77',
            'status' => 'published',
            'comments_count' => 2,
            'published_at' => Carbon::now()->subHour(),
        ]);

        Http::fake([
            '*/IG_MEDIA_COMMENTS_77/comments*' => Http::response([
                'data' => [
                    [
                        'id' => 'CMT_101',
                        'text' => 'بكم السعر لو سمحت؟',
                        'username' => 'ali_99',
                        'hidden' => false,
                        'timestamp' => Carbon::now()->subMinutes(10)->toIso8601String(),
                    ],
                ],
            ], 200),
            '*/CMT_101/replies*' => Http::response(['id' => 'REPLY_555'], 200),
            '*/CMT_101*' => function ($request) {
                if ($request->method() === 'DELETE') {
                    return Http::response(['success' => true], 200);
                }
                return Http::response(['success' => true], 200);
            },
        ]);

        $listRes = $this->actingAs($manager)
            ->getJson("/api/company/channels/instagram/posts/{$post->id}/comments");
        $listRes->assertStatus(200)
            ->assertJsonCount(1, 'comments')
            ->assertJsonPath('comments.0.username', 'ali_99');

        $replyRes = $this->actingAs($manager)
            ->postJson("/api/company/channels/instagram/posts/{$post->id}/comments/CMT_101/reply", [
                'reply' => 'أهلاً علي، السعر 199 ريال مع الشحن المجاني!',
            ]);
        $replyRes->assertStatus(200)->assertJson(['reply_id' => 'REPLY_555']);

        $hideRes = $this->actingAs($manager)
            ->postJson("/api/company/channels/instagram/posts/{$post->id}/comments/CMT_101/toggle-hide", [
                'hide' => true,
            ]);
        $hideRes->assertStatus(200)->assertJson(['hidden' => true]);

        Http::assertSent(fn($req) => $req->method() === 'POST'
            && str_contains($req->url(), 'CMT_101')
            && str_contains($req->url(), 'hide=true'));

        $deleteRes = $this->actingAs($manager)
            ->deleteJson("/api/company/channels/instagram/posts/{$post->id}/comments/CMT_101");
        $deleteRes->assertStatus(200);

        $post->refresh();
        $this->assertSame(2, $post->comments_count); // started 2, +1 reply, -1 delete = 2
    }
}
