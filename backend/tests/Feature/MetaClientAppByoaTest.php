<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaClientAppByoaTest extends TestCase
{
    use RefreshDatabase;

    private function createCompanyAndManager(array $overrides = []): array
    {
        $company = Company::create(array_merge([
            'name' => 'عيادة الأمل',
            'slug' => 'alamal-' . uniqid(),
            'industry_type' => 'clinic',
            'enabled_channels' => ['whatsapp', 'instagram', 'messenger'],
            'enabled_modules' => ['appointments', 'catalog', 'orders', 'complaints', 'reminders'],
            'status' => 'active',
            'subscription_plan' => 'clinics_1_5',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
        ], $overrides));

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير العيادة',
            'email' => 'mgr-' . uniqid() . '@smartora.test',
            'password' => Hash::make('secret123'),
            'role' => 'company_manager',
            'is_active' => true,
        ]);

        return [$company, $manager];
    }

    public function test_three_field_client_app_credentials_and_per_company_webhook_signatures(): void
    {
        [$company, $manager] = $this->createCompanyAndManager();

        Http::fake([
            'https://graph.facebook.com/*/998877665544*' => Http::response([
                'id' => '998877665544',
                'display_phone_number' => '+967 771 112 233',
                'verified_name' => 'عيادة الأمل',
                'quality_rating' => 'GREEN',
            ], 200),
            'https://graph.facebook.com/*/178414555666*' => Http::response([
                'id' => '178414555666',
                'username' => 'alamal_clinic',
                'name' => 'عيادة الأمل',
                'followers_count' => 1200,
            ], 200),
            'https://graph.facebook.com/*/112233445566/subscribed_apps*' => Http::response([
                'success' => true,
            ], 200),
            'https://graph.facebook.com/*/112233445566*' => Http::response([
                'id' => '112233445566',
                'name' => 'صفحة عيادة الأمل',
                'fan_count' => 540,
            ], 200),
            'https://graph.facebook.com/*/messages*' => Http::response([
                'message_id' => 'msg_ok_1',
            ], 200),
        ]);

        // 1) Save 3-field WhatsApp Meta Cloud credentials
        $waRes = $this->actingAs($manager)->postJson('/api/company/channels/whatsapp/meta', [
            'meta_phone_number_id' => '998877665544',
            'meta_access_token' => 'EAA_WA_SYSTEM_TOKEN',
            'meta_app_secret' => 'wa_client_secret_123',
        ]);
        $waRes->assertOk()
            ->assertJsonPath('meta_app_secret', 'wa_client_secret_123')
            ->assertJsonPath('connection_status', 'connected');

        // 2) Save 3-field Instagram credentials (System User token EAA...)
        $igRes = $this->actingAs($manager)->postJson('/api/company/channels/instagram/credentials', [
            'instagram_account_id' => '178414555666',
            'instagram_access_token' => 'EAA_IG_SYSTEM_TOKEN',
            'instagram_app_secret' => 'ig_client_secret_456',
        ]);
        $igRes->assertOk()
            ->assertJsonPath('instagram_app_secret', 'ig_client_secret_456')
            ->assertJsonPath('instagram_username', 'alamal_clinic')
            ->assertJsonPath('connection_status', 'connected');

        // 3) Save 3-field Messenger credentials + resubscribe
        $fbRes = $this->actingAs($manager)->postJson('/api/company/channels/messenger/credentials', [
            'messenger_page_id' => '112233445566',
            'messenger_access_token' => 'EAA_FB_SYSTEM_TOKEN',
            'messenger_app_secret' => 'fb_client_secret_789',
        ]);
        $fbRes->assertOk()
            ->assertJsonPath('messenger_app_secret', 'fb_client_secret_789')
            ->assertJsonPath('messenger_page_name', 'صفحة عيادة الأمل')
            ->assertJsonPath('connection_status', 'connected');

        $subRes = $this->actingAs($manager)->postJson('/api/company/channels/messenger/resubscribe');
        $subRes->assertOk();

        // 4) Per-company HMAC verification for WhatsApp Meta Cloud
        $waBody = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => '998877665544'],
                        'messages' => [[
                            'from' => '967770000111',
                            'type' => 'text',
                            'text' => ['body' => 'مرحباً'],
                        ]],
                    ],
                ]],
            ]],
        ]);
        $this->call('POST', "/api/webhook/meta/{$company->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid_sig',
        ], $waBody)->assertStatus(403);

        $waSig = 'sha256=' . hash_hmac('sha256', $waBody, 'wa_client_secret_123');
        $this->call('POST', "/api/webhook/meta/{$company->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $waSig,
        ], $waBody)->assertStatus(200);

        // 5) Per-company HMAC verification for Instagram
        $igBody = json_encode([
            'object' => 'instagram',
            'entry' => [[
                'id' => '178414555666',
                'messaging' => [[
                    'sender' => ['id' => 'IG_USER_9'],
                    'recipient' => ['id' => '178414555666'],
                    'message' => ['text' => 'أهلاً'],
                ]],
            ]],
        ]);
        $this->call('POST', "/api/webhook/instagram/{$company->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad_ig_sig',
        ], $igBody)->assertStatus(403);

        $igSig = 'sha256=' . hash_hmac('sha256', $igBody, 'ig_client_secret_456');
        $this->call('POST', "/api/webhook/instagram/{$company->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $igSig,
        ], $igBody)->assertStatus(200);

        // 6) Per-company HMAC verification for Messenger
        $fbBody = json_encode([
            'object' => 'page',
            'entry' => [[
                'id' => '112233445566',
                'messaging' => [[
                    'sender' => ['id' => 'PSID_55'],
                    'recipient' => ['id' => '112233445566'],
                    'message' => ['text' => 'بكم الكشف؟'],
                ]],
            ]],
        ]);
        $this->call('POST', "/api/webhook/messenger/{$company->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=wrong_fb_sig',
        ], $fbBody)->assertStatus(403);

        $fbSig = 'sha256=' . hash_hmac('sha256', $fbBody, 'fb_client_secret_789');
        $this->call('POST', "/api/webhook/messenger/{$company->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $fbSig,
        ], $fbBody)->assertStatus(200);
    }

    public function test_messenger_auto_upgrades_system_user_token_to_page_access_token(): void
    {
        [$company, $manager] = $this->createCompanyAndManager();

        Http::fake([
            'https://graph.facebook.com/*/1484979961365044?fields=*access_token*' => Http::response([
                'id' => '1484979961365044',
                'name' => 'Al-Hayat Test Clinic',
                'fan_count' => 10,
                'access_token' => 'EAA_PAGE_ACCESS_TOKEN_PERMANENT',
            ], 200),
            'https://graph.facebook.com/*/1484979961365044/subscribed_apps*' => Http::response([
                'success' => true,
            ], 200),
        ]);

        // Pasting raw System User Token automatically resolves and stores Page Access Token
        $res = $this->actingAs($manager)->postJson('/api/company/channels/messenger/credentials', [
            'messenger_page_id' => '1484979961365044',
            'messenger_access_token' => 'EAA_RAW_SYSTEM_USER_TOKEN',
            'messenger_app_secret' => 'sec_123',
        ]);

        $res->assertOk()
            ->assertJsonPath('messenger_access_token', 'EAA_PAGE_ACCESS_TOKEN_PERMANENT')
            ->assertJsonPath('messenger_page_name', 'Al-Hayat Test Clinic')
            ->assertJsonPath('connection_status', 'connected');

        $company->refresh();
        $this->assertSame('EAA_PAGE_ACCESS_TOKEN_PERMANENT', $company->messenger_access_token);

        // Also verify automatic #210 retry upgrades an older stored System User Token on resubscribe
        [$company2, $manager2] = $this->createCompanyAndManager([
            'messenger_page_id' => '999888777666555',
            'messenger_access_token' => 'EAA_OLD_SYSTEM_TOKEN',
            'messenger_status' => 'connected',
        ]);

        Http::fake([
            'https://graph.facebook.com/*/999888777666555/subscribed_apps*' => Http::sequence()
                ->push(['error' => ['code' => 210, 'message' => '(#210) A page access token is required to request this resource.']], 400)
                ->push(['success' => true], 200),
            'https://graph.facebook.com/*/999888777666555?fields=access_token*' => Http::response([
                'id' => '999888777666555',
                'access_token' => 'EAA_UPGRADED_PAGE_TOKEN',
            ], 200),
        ]);

        $this->actingAs($manager2)->postJson('/api/company/channels/messenger/resubscribe')
            ->assertOk();

        $company2->refresh();
        $this->assertSame('EAA_UPGRADED_PAGE_TOKEN', $company2->messenger_access_token);
    }
}
