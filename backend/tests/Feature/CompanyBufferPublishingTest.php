<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\SocialPost;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CompanyBufferPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function createCompanyAndUser(string $industry = 'store', array $modules = ['catalog', 'orders']): array
    {
        $company = Company::create([
            'name' => 'متجر الأناقة ' . uniqid(),
            'slug' => 'elegance-store-' . uniqid(),
            'industry_type' => $industry,
            'enabled_modules' => $modules,
            'status' => 'active',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
        ]);

        $user = User::create([
            'company_id' => $company->id,
            'name' => 'مدير المتجر',
            'email' => 'store-' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        return [$company, $user];
    }

    public function test_clinic_without_social_publishing_module_is_forbidden(): void
    {
        [, $clinicAdmin] = $this->createCompanyAndUser('clinic', ['appointments']);

        $this->actingAs($clinicAdmin)
            ->getJson('/api/company/buffer')
            ->assertStatus(403)
            ->assertJsonPath('feature_key', 'social_publishing');
    }

    public function test_store_can_connect_buffer_sync_channels_generate_caption_and_publish_multi_channel(): void
    {
        [$company, $user] = $this->createCompanyAndUser('store', ['catalog', 'orders']);

        $item = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'عطر العود الملكي',
            'category' => 'عطور',
            'price' => 250,
            'currency' => 'ر.س',
            'description' => 'ثبات 24 ساعة برائحة شرقية فاخرة',
            'image_url' => 'https://smartora.orderssoft.com/api/public-media/sample.jpg',
            'is_available' => true,
        ]);

        Http::fake([
            'https://api.buffer.com' => function ($request) {
                $query = (string) ($request->data()['query'] ?? '');
                if (str_contains($query, 'SmartoraGetOrganizations')) {
                    return Http::response([
                        'data' => [
                            'account' => [
                                'id' => 'acc_1',
                                'email' => 'store@buffer.test',
                                'organizations' => [
                                    ['id' => 'org_1', 'name' => 'Elegance Org'],
                                ],
                            ],
                        ],
                    ], 200);
                }
                if (str_contains($query, 'SmartoraGetChannels')) {
                    return Http::response([
                        'data' => [
                            'channels' => [
                                ['id' => 'ch_ig', 'name' => '@elegance_ig', 'displayName' => 'Elegance IG', 'service' => 'instagram', 'isDisconnected' => false],
                                ['id' => 'ch_fb', 'name' => 'Elegance Page', 'displayName' => 'Elegance FB', 'service' => 'facebook', 'isDisconnected' => false],
                            ],
                        ],
                    ], 200);
                }
                if (str_contains($query, 'SmartoraCreatePost')) {
                    return Http::response([
                        'data' => [
                            'createPost' => [
                                'post' => [
                                    'id' => 'buf_post_' . uniqid(),
                                    'status' => 'buffer',
                                    'dueAt' => '2026-12-22T12:00:00.000Z',
                                ],
                            ],
                        ],
                    ], 200);
                }

                return Http::response(['data' => []], 200);
            },
        ]);

        // 1. Connect Buffer & sync channels
        $connectRes = $this->actingAs($user)
            ->postJson('/api/company/buffer/connect', [
                'api_key' => 'buf_test_secret_key_1234567890',
                'auto_include_store_url' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonCount(2, 'config.channels');

        // API key must never be exposed in plaintext
        $this->assertStringNotContainsString('buf_test_secret_key_1234567890', $connectRes->getContent());

        // 2. Generate smart caption (fallback without external Gemini key in test)
        $capRes = $this->actingAs($user)
            ->postJson('/api/company/buffer/generate-caption', [
                'catalog_item_id' => $item->id,
                'platform' => 'instagram',
                'tone' => 'promo',
                'include_store_url' => true,
            ])
            ->assertStatus(200);

        $this->assertStringContainsString('عطر العود الملكي', (string) $capRes->json('caption'));
        $this->assertStringContainsString("/store/{$company->slug}", (string) $capRes->json('caption'));

        // 3. Publish across both channels simultaneously
        $this->actingAs($user)
            ->postJson('/api/company/buffer/posts', [
                'channel_ids' => ['ch_ig', 'ch_fb'],
                'catalog_item_id' => $item->id,
                'text' => (string) $capRes->json('caption'),
                'media_urls' => [$item->image_url],
                'scheduling_mode' => 'addToQueue',
            ])
            ->assertStatus(201)
            ->assertJsonCount(2, 'posts');

        $this->assertEquals(2, SocialPost::where('company_id', $company->id)->where('status', SocialPost::STATUS_QUEUED)->count());

        // 4. Overview endpoint lists channels & posts
        $this->actingAs($user)
            ->getJson('/api/company/buffer')
            ->assertStatus(200)
            ->assertJsonPath('buffer.connected', true)
            ->assertJsonPath('counts.queued', 2);

        // 5. Disconnect
        $this->actingAs($user)
            ->postJson('/api/company/buffer/disconnect')
            ->assertStatus(200)
            ->assertJsonPath('buffer.connected', false);
    }

    public function test_store_can_publish_tiktok_with_metadata_video_and_notification_mode(): void
    {
        [$company, $user] = $this->createCompanyAndUser('store', ['catalog', 'orders']);

        $company->update([
            'settings' => [
                'buffer' => [
                    'connected' => true,
                    'api_key_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('buf_tiktok_secret_123456'),
                    'channels' => [
                        ['id' => 'ch_tt', 'name' => 'store_tiktok', 'service' => 'tiktok', 'is_disconnected' => false],
                    ],
                ],
            ],
        ]);

        // 1. TikTok without media is rejected cleanly
        $this->actingAs($user)
            ->postJson('/api/company/buffer/posts', [
                'channel_ids' => ['ch_tt'],
                'text' => 'منشور بدون وسائط',
                'media_urls' => [],
                'scheduling_mode' => 'shareNow',
            ])
            ->assertStatus(422);

        $capturedQueries = [];
        Http::fake([
            'https://api.buffer.com' => function ($request) use (&$capturedQueries) {
                $query = (string) ($request->data()['query'] ?? '');
                $capturedQueries[] = $query;

                return Http::response([
                    'data' => [
                        'createPost' => [
                            'post' => [
                                'id' => 'buf_tt_' . count($capturedQueries),
                                'status' => 'sent',
                                'dueAt' => null,
                            ],
                        ],
                    ],
                ], 200);
            },
        ]);

        // 2. Automatic TikTok post with video + title + AI/organic flags
        $this->actingAs($user)
            ->postJson('/api/company/buffer/posts', [
                'channel_ids' => ['ch_tt'],
                'text' => 'فيديو عرض جديد في المتجر',
                'media_urls' => ['https://smartora.orderssoft.com/api/public-media/social_posts/demo.mp4'],
                'scheduling_mode' => 'shareNow',
                'tiktok_title' => 'عرض اليوم',
                'tiktok_scheduling_type' => 'automatic',
                'tiktok_is_ai_generated' => true,
                'tiktok_is_brand_organic' => true,
            ])
            ->assertStatus(201)
            ->assertJsonPath('posts.0.metadata.scheduling_type', 'automatic')
            ->assertJsonPath('posts.0.metadata.tiktok.title', 'عرض اليوم');

        $this->assertStringContainsString('schedulingType: automatic', $capturedQueries[0]);
        $this->assertStringContainsString('videos: [{ url: "https://smartora.orderssoft.com/api/public-media/social_posts/demo.mp4" }]', $capturedQueries[0]);
        $this->assertStringContainsString('metadata: { tiktok: { isAiGenerated: true, isBrandOrganic: true } }', $capturedQueries[0]);
        $this->assertStringNotContainsString('title:', $capturedQueries[0]);

        // 3. Notification-mode TikTok post (for Story / mobile finish) omits isBrandOrganic per Buffer schema
        $this->actingAs($user)
            ->postJson('/api/company/buffer/posts', [
                'channel_ids' => ['ch_tt'],
                'text' => 'تذكير لنشر ستوري تيك توك',
                'media_urls' => [
                    'https://smartora.orderssoft.com/api/public-media/social_posts/p1.jpg',
                    'https://smartora.orderssoft.com/api/public-media/social_posts/p2.jpg',
                ],
                'scheduling_mode' => 'addToQueue',
                'tiktok_title' => 'ألبوم صور',
                'tiktok_scheduling_type' => 'notification',
                'tiktok_is_brand_organic' => true,
            ])
            ->assertStatus(201)
            ->assertJsonPath('posts.0.metadata.scheduling_type', 'notification');

        $this->assertStringContainsString('schedulingType: notification', $capturedQueries[1]);
        $this->assertStringContainsString('p1.jpg', $capturedQueries[1]);
        $this->assertStringContainsString('p2.jpg', $capturedQueries[1]);
        $this->assertStringNotContainsString('isBrandOrganic', $capturedQueries[1]);

        // 4. Buffer returning post.status=error must be saved as failed with real error message
        Http::fake([
            'https://api.buffer.com' => Http::response([
                'data' => [
                    'createPost' => [
                        'post' => [
                            'id' => 'buf_tt_err',
                            'status' => 'error',
                            'dueAt' => '2026-12-21T14:47:06.815Z',
                            'error' => [
                                'message' => 'TikTok is currently experiencing issues with publishing photo posts',
                                'rawError' => 'Failed to post tiktok photos',
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->postJson('/api/company/buffer/posts', [
                'channel_ids' => ['ch_tt'],
                'text' => 'صورة تيك توك',
                'media_urls' => ['https://smartora.orderssoft.com/api/public-media/social_posts/p1.jpg'],
                'scheduling_mode' => 'shareNow',
                'tiktok_photo_to_video' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('posts.0.status', 'failed')
            ->assertJsonPath('posts.0.error_message', 'TikTok is currently experiencing issues with publishing photo posts');
    }

    public function test_store_can_fetch_comments_suggest_ai_reply_reply_and_dismiss(): void
    {
        [$company, $user] = $this->createCompanyAndUser('store', ['catalog', 'orders']);

        $item = CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'بوكس قهوة فاخر',
            'category' => 'قهوة',
            'price' => 165,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        $company->update([
            'settings' => [
                'buffer' => [
                    'connected' => true,
                    'api_key_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('buf_comments_secret_123456'),
                    'organizations' => [['id' => 'org_1', 'name' => 'Store Org']],
                    'channels' => [
                        ['id' => 'ch_ig', 'name' => 'store_ig', 'service' => 'instagram', 'organization_id' => 'org_1'],
                    ],
                ],
            ],
        ]);

        Http::fake([
            'https://api.buffer.com' => function ($request) {
                $q = (string) ($request->data()['query'] ?? '');
                if (str_contains($q, 'SmartoraCommentsInbox')) {
                    return Http::response([
                        'data' => [
                            'engagementInboxByChannelIds' => [
                                'edges' => [
                                    [
                                        'node' => [
                                            'id' => 'eng_1',
                                            'channelId' => 'ch_ig',
                                            'postId' => 'p_1',
                                            'text' => 'بكم السعر؟',
                                            'status' => 'unreplied',
                                            'serviceType' => 'instagram',
                                            'publicUrl' => 'https://instagram.com/p/demo',
                                            'publishedAt' => '2026-12-21T14:00:00.000Z',
                                            'isDeleted' => false,
                                            'isHidden' => false,
                                            'isOwnEngagement' => false,
                                            'author' => ['name' => 'سارة', 'username' => 'sara_shop', 'avatar' => ''],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ], 200);
                }
                if (str_contains($q, 'SmartoraReplyToComment')) {
                    return Http::response([
                        'data' => [
                            'replyToEngagement' => [
                                'engagement' => ['id' => 'eng_1', 'status' => 'replied', 'repliedAt' => '2026-12-21T15:00:00.000Z'],
                            ],
                        ],
                    ], 200);
                }
                if (str_contains($q, 'SmartoraToggleDismissComment')) {
                    return Http::response([
                        'data' => [
                            'dismissEngagement' => [
                                'engagement' => ['id' => 'eng_1', 'status' => 'dismissed', 'dismissedAt' => '2026-12-21T15:05:00.000Z'],
                            ],
                        ],
                    ], 200);
                }

                return Http::response(['data' => []], 200);
            },
        ]);

        // 1. Fetch comments inbox
        $this->actingAs($user)
            ->getJson('/api/company/buffer/comments?status=unreplied')
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('counts.unreplied', 1)
            ->assertJsonPath('comments.0.id', 'eng_1')
            ->assertJsonPath('comments.0.author_username', 'sara_shop');

        // 2. Suggest AI reply (fallback includes price + storefront url)
        $aiRes = $this->actingAs($user)
            ->postJson('/api/company/buffer/comments/ai-reply', [
                'comment_text' => 'بكم السعر؟',
                'author_name' => 'سارة',
                'platform' => 'instagram',
                'catalog_item_id' => $item->id,
                'include_store_url' => true,
            ])
            ->assertStatus(200);

        $this->assertStringContainsString('165', (string) $aiRes->json('reply'));
        $this->assertStringContainsString("/store/{$company->slug}", (string) $aiRes->json('reply'));

        // 3. Send reply via Buffer
        $this->actingAs($user)
            ->postJson('/api/company/buffer/comments/reply', [
                'engagement_id' => 'eng_1',
                'text' => (string) $aiRes->json('reply'),
            ])
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('engagement.status', 'replied');

        // 4. Dismiss comment
        $this->actingAs($user)
            ->postJson('/api/company/buffer/comments/dismiss', [
                'engagement_id' => 'eng_1',
                'undismiss' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('engagement.status', 'dismissed');
    }

    public function test_buffer_auto_reply_engine_replies_once_via_ai_and_skips_old_comments(): void
    {
        [$company, $user] = $this->createCompanyAndUser('store', ['catalog', 'orders']);

        CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'كوب سيراميك يدوي',
            'category' => 'أكواب',
            'price' => 45,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        $company->update([
            'settings' => [
                'buffer' => [
                    'connected' => true,
                    'api_key_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('buf_auto_secret_123456'),
                    'organizations' => [['id' => 'org_1', 'name' => 'Store Org']],
                    'channels' => [
                        ['id' => 'ch_ig', 'name' => 'store_ig', 'service' => 'instagram', 'organization_id' => 'org_1'],
                    ],
                ],
            ],
        ]);

        // 1. Enable auto-reply via settings endpoint
        $this->actingAs($user)
            ->putJson('/api/company/buffer/settings', [
                'auto_reply_comments' => true,
                'auto_reply_keywords' => '',
            ])
            ->assertStatus(200)
            ->assertJsonPath('buffer.auto_reply_comments', true);

        $repliedIds = [];
        Http::fake([
            'https://api.buffer.com' => function ($request) use (&$repliedIds) {
                $q = (string) ($request->data()['query'] ?? '');
                if (str_contains($q, 'SmartoraCommentsInbox')) {
                    return Http::response([
                        'data' => [
                            'engagementInboxByChannelIds' => [
                                'edges' => [
                                    [
                                        'node' => [
                                            'id' => 'eng_new',
                                            'channelId' => 'ch_ig',
                                            'postId' => 'p_1',
                                            'text' => 'بكم سعر كوب سيراميك يدوي؟',
                                            'status' => 'unreplied',
                                            'serviceType' => 'instagram',
                                            'publishedAt' => Carbon::now()->subMinute()->toIso8601String(),
                                            'isDeleted' => false,
                                            'isHidden' => false,
                                            'isOwnEngagement' => false,
                                            'author' => ['name' => 'أحمد', 'username' => 'ahmed99', 'avatar' => ''],
                                        ],
                                    ],
                                    [
                                        'node' => [
                                            'id' => 'eng_old',
                                            'channelId' => 'ch_ig',
                                            'postId' => 'p_1',
                                            'text' => 'تعليق قديم جداً',
                                            'status' => 'unreplied',
                                            'serviceType' => 'instagram',
                                            'publishedAt' => Carbon::now()->subDays(10)->toIso8601String(),
                                            'isDeleted' => false,
                                            'isHidden' => false,
                                            'isOwnEngagement' => false,
                                            'author' => ['name' => 'قديم', 'username' => 'old_user', 'avatar' => ''],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ], 200);
                }
                if (str_contains($q, 'SmartoraReplyToComment')) {
                    if (preg_match('/engagementId:\s*"([^"]+)"/', $q, $m)) {
                        $repliedIds[] = $m[1];
                    }

                    return Http::response([
                        'data' => [
                            'replyToEngagement' => [
                                'engagement' => ['id' => 'eng_new', 'status' => 'replied', 'repliedAt' => Carbon::now()->toIso8601String()],
                            ],
                        ],
                    ], 200);
                }

                return Http::response(['data' => []], 200);
            },
        ]);

        // 2. First run replies ONLY to eng_new (skips eng_old)
        $this->actingAs($user)
            ->postJson('/api/company/buffer/comments/run-auto-reply')
            ->assertStatus(200)
            ->assertJsonPath('result.replied', 1)
            ->assertJsonPath('result.skipped', 1);

        $this->assertSame(['eng_new'], $repliedIds);
        $this->assertEquals(1, \App\Models\BufferCommentLog::where('company_id', $company->id)->where('status', 'replied')->count());

        // 3. Second run must NOT duplicate reply to eng_new
        $this->actingAs($user)
            ->postJson('/api/company/buffer/comments/run-auto-reply')
            ->assertStatus(200)
            ->assertJsonPath('result.replied', 0);

        $this->assertCount(1, $repliedIds);
    }
}
