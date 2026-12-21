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
            'enabled_channels' => ['whatsapp', 'instagram'],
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
        $this->assertStringContainsString('45', (string) $sentMessages[0]['message']['text']);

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
}
