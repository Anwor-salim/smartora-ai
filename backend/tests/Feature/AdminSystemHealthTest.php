<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminSystemHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'السوبر أدمن',
            'email' => 'sa-health@smartora.com',
            'password' => Hash::make('password123'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);
    }

    protected function createCompanyManager(): User
    {
        $company = Company::create([
            'name' => 'منشأة اختبار الصحة',
            'slug' => 'health-comp-' . uniqid(),
            'status' => 'active',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
        ]);

        return User::create([
            'company_id' => $company->id,
            'name' => 'مدير',
            'email' => 'mgr-health@smartora.com',
            'password' => Hash::make('password123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);
    }

    public function test_company_admin_is_forbidden_from_system_health(): void
    {
        $mgr = $this->createCompanyManager();

        $this->actingAs($mgr)
            ->getJson('/api/admin/system-health')
            ->assertStatus(403);

        $this->actingAs($mgr)
            ->postJson('/api/admin/system-health/test-gemini')
            ->assertStatus(403);

        $this->actingAs($mgr)
            ->postJson('/api/admin/system-health/waha/cleanup-failed')
            ->assertStatus(403);
    }

    public function test_super_admin_can_fetch_system_health_and_manage_waha_sessions(): void
    {
        $admin = $this->createSuperAdmin();

        Http::fake([
            'http://smartora-waha:3000/api/sessions?all=true' => Http::response([
                ['name' => 'default', 'status' => 'WORKING', 'me' => ['id' => '967735487689@c.us', 'pushName' => 'Smartora']],
                ['name' => 'company_99', 'status' => 'FAILED', 'me' => null],
            ], 200),
            'http://smartora-waha:3000/api/sessions/company_99' => Http::response(['deleted' => true], 200),
            'http://smartora-waha:3000/api/sessions/default' => Http::response(['name' => 'default', 'status' => 'WORKING'], 200),
            'http://smartora-waha:3000/api/sessions/default/restart' => Http::response(['ok' => true], 200),
            'http://smartora-n8n:5678/healthz' => Http::response(['status' => 'ok'], 200),
            'https://generativelanguage.googleapis.com/*' => Http::response(['models' => [['name' => 'models/gemini-flash-lite-latest']]], 200),
        ]);

        $res = $this->actingAs($admin)
            ->getJson('/api/admin/system-health')
            ->assertStatus(200)
            ->assertJsonPath('services.database.online', true)
            ->assertJsonPath('services.waha.online', true)
            ->assertJsonPath('services.waha.counts.working', 1)
            ->assertJsonPath('services.waha.counts.failed', 1)
            ->assertJsonPath('services.n8n.online', true);

        $this->assertNotEmpty($res->json('storage.disk_total_formatted'));

        // Cannot delete default session
        $this->actingAs($admin)
            ->deleteJson('/api/admin/system-health/waha/sessions/default')
            ->assertStatus(422);

        // Restart session
        $this->actingAs($admin)
            ->postJson('/api/admin/system-health/waha/sessions/default/restart')
            ->assertStatus(200);

        // Cleanup failed sessions
        $this->actingAs($admin)
            ->postJson('/api/admin/system-health/waha/cleanup-failed')
            ->assertStatus(200)
            ->assertJsonPath('deleted_count', 1);
    }
}
