<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SendPulseInstagramTest extends TestCase
{
    use RefreshDatabase;

    protected function makeStoreAndAdmin(string $role = 'super_admin'): array
    {
        $company = Company::create([
            'name' => 'متجر سنـدبلس ' . uniqid(),
            'slug' => 'sp-store-' . uniqid(),
            'industry_type' => 'store',
            'enabled_channels' => ['whatsapp', 'instagram', 'messenger'],
            'enabled_modules' => ['catalog', 'orders'],
            'status' => 'active',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
        ]);

        $user = User::create([
            'company_id' => $company->id,
            'name' => 'مشرف',
            'email' => 'sp-' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
        ]);

        return [$company, $user];
    }

    public function test_agency_credentials_bot_sync_global_webhook_and_flow_mode_work_end_to_end(): void
    {
        [$company, $admin] = $this->makeStoreAndAdmin('super_admin');

        CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'كوب سيراميك يدوي',
            'category' => 'أكواب',
            'price' => 45,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        $sentMessages = [];
        Http::fake([
            'https://api.sendpulse.com/oauth/access_token' => Http::response([
                'access_token' => 'sp_bearer_token_test',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ], 200),
            'https://api.sendpulse.com/instagram/bots' => Http::response([
                'result' => [
                    ['id' => 'bot_store_1', 'name' => 'متجر القهوة', 'username' => 'ad123s0', 'status' => 'active'],
                    ['id' => 'bot_store_2', 'name' => 'متجر العطور', 'username' => 'perfume_shop', 'status' => 'active'],
                ],
            ], 200),
            'https://api.sendpulse.com/instagram/contacts/send' => function ($req) use (&$sentMessages) {
                $sentMessages[] = $req->data();

                return Http::response(['success' => true], 200);
            },
        ]);

        // 1. Save Agency credentials & bind bot_store_1
        $saveRes = $this->actingAs($admin)
            ->postJson('/api/company/channels/instagram/sendpulse/credentials', [
                'credential_mode' => 'agency',
                'client_id' => 'sp_client_id_123456',
                'client_secret' => 'sp_super_secret_abcdef',
                'bot_id' => 'bot_store_1',
                'enabled' => true,
                'auto_reply_dm' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('sendpulse.connected', true)
            ->assertJsonPath('sendpulse.bot_id', 'bot_store_1')
            ->assertJsonCount(2, 'sendpulse.bots');

        // Secret must never leak in API response
        $this->assertStringNotContainsString('sp_super_secret_abcdef', $saveRes->getContent());

        // 2. Global multi-tenant Webhook (array payload routed by bot.id) auto-replies via SendPulse REST API
        $this->postJson('/api/webhook/sendpulse', [
            [
                'service' => 'instagram',
                'title' => 'incoming_message',
                'bot' => ['id' => 'bot_store_1', 'name' => 'متجر القهوة'],
                'contact' => ['id' => 'contact_999', 'name' => 'خالد', 'username' => 'khaled_ig'],
                'data' => ['text' => 'بكم سعر كوب سيراميك يدوي؟'],
            ],
        ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('processed', 1);

        $this->assertCount(1, $sentMessages);
        $this->assertSame('contact_999', $sentMessages[0]['contact_id']);
        $this->assertStringContainsString('45', (string) ($sentMessages[0]['messages'][0]['message']['text'] ?? ''));

        // Conversation must be persisted under sp:contact_999
        $this->assertNotNull(
            Conversation::where('company_id', $company->id)->where('customer_phone', 'sp:contact_999')->first()
        );

        // 3. Flow Builder mode (?mode=flow) returns synchronous JSON reply WITHOUT double-sending via REST API
        $token = $saveRes->json('sendpulse.webhook_token');
        $flowRes = $this->postJson("/api/webhook/sendpulse/{$company->id}?mode=flow&token={$token}", [
            'contact_id' => 'contact_777',
            'username' => 'noura',
            'name' => 'نورة',
            'comment_text' => 'بكم كوب سيراميك يدوي؟',
        ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertStringContainsString('45', (string) $flowRes->json('reply'));
        $this->assertCount(1, $sentMessages); // still 1 — no duplicate outbound call!
    }

    public function test_sendpulse_messenger_sync_webhook_flow_and_outbound_notifications_work(): void
    {
        [$company, $admin] = $this->makeStoreAndAdmin('super_admin');

        CatalogItem::create([
            'company_id' => $company->id,
            'name' => 'كوب حافظ للحرارة',
            'category' => 'أكواب',
            'price' => 85,
            'currency' => 'ر.س',
            'is_available' => true,
        ]);

        $sentMessenger = [];
        Http::fake([
            'https://api.sendpulse.com/oauth/access_token' => Http::response([
                'access_token' => 'sp_fb_bearer_token',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ], 200),
            'https://api.sendpulse.com/messenger/bots' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'id' => 'a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c5d',
                        '_id' => '60c9d4b8e0f3b2a1c4d5e6f0',
                        'channel' => 'MESSENGER',
                        'status' => 3,
                        'channel_data' => [
                            'id' => '1532180809977242',
                            'name' => 'متجر الاكواب',
                        ],
                    ],
                ],
            ], 200),
            'https://api.sendpulse.com/messenger/contacts/sendText' => function ($req) use (&$sentMessenger) {
                $sentMessenger[] = $req->data();

                return Http::response(['success' => true], 200);
            },
        ]);

        // 1. Save Agency credentials on Messenger endpoint & auto-select single bot
        $saveRes = $this->actingAs($admin)
            ->postJson('/api/company/channels/messenger/sendpulse/credentials', [
                'credential_mode' => 'agency',
                'client_id' => 'sp_agency_id_fb',
                'client_secret' => 'sp_agency_secret_fb_xyz',
                'enabled' => true,
                'auto_reply_dm' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('sendpulse.connected', true)
            ->assertJsonPath('sendpulse.bot_id', 'a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c5d')
            ->assertJsonPath('sendpulse.bot_name', 'متجر الاكواب')
            ->assertJsonCount(1, 'sendpulse.bots');

        $this->assertStringNotContainsString('sp_agency_secret_fb_xyz', $saveRes->getContent());

        // 2. Global webhook with service="messenger" & Mongo _id in bot.id auto-replies via /messenger/contacts/sendText
        $this->postJson('/api/webhook/sendpulse', [
            [
                'service' => 'messenger',
                'title' => 'incoming_message',
                'bot' => ['id' => '60c9d4b8e0f3b2a1c4d5e6f0', 'name' => 'متجر الاكواب'],
                'contact' => ['id' => 'fb_contact_555', 'name' => 'سعد العتيبي'],
                'info' => [
                    'sender' => ['id' => '123456789', 'name' => 'سعد العتيبي'],
                    'message' => ['mid' => 'm_123', 'text' => 'بكم سعر كوب حافظ للحرارة؟'],
                ],
            ],
        ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('processed', 1);

        $this->assertCount(1, $sentMessenger);
        $this->assertSame('fb_contact_555', $sentMessenger[0]['contact_id']);
        $this->assertSame('RESPONSE', $sentMessenger[0]['message_type']);
        $this->assertStringContainsString('85', (string) $sentMessenger[0]['text']);

        // Conversation persisted on channel=messenger under sp_fb:fb_contact_555
        $conv = Conversation::where('company_id', $company->id)
            ->where('channel', 'messenger')
            ->where('customer_phone', 'sp_fb:fb_contact_555')
            ->first();
        $this->assertNotNull($conv);

        // 3. Proactive order/approval notification via ChannelMessageService delivers to SendPulse Messenger
        $delivered = app(\App\Services\ChannelMessageService::class)->sendToCustomer(
            $company->fresh(),
            'sp_fb:fb_contact_555',
            'تم تأكيد طلبك بنجاح!',
            'messenger',
            $conv
        );
        $this->assertTrue($delivered);
        $this->assertCount(2, $sentMessenger);
        $this->assertSame('تم تأكيد طلبك بنجاح!', $sentMessenger[1]['text']);

        // 4. Flow Builder mode (?mode=flow&channel=messenger) returns synchronous JSON reply without double-sending
        $token = $saveRes->json('sendpulse.webhook_token');
        $flowRes = $this->postJson("/api/webhook/sendpulse/{$company->id}?channel=messenger&mode=flow&token={$token}", [
            'contact_id' => 'fb_contact_888',
            'name' => 'ليلى',
            'message' => 'بكم كوب حافظ للحرارة؟',
        ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertStringContainsString('85', (string) $flowRes->json('reply'));
        $this->assertCount(2, $sentMessenger); // still 2 — no duplicate outbound call!
    }
}
