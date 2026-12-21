<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\LogFixTicket;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\LogFixBridgeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminLogFixWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.fixer_bridge.url' => 'http://172.21.0.1:8787',
            'services.fixer_bridge.secret' => 'test-bridge-secret-123456',
            'services.fixer_bridge.callback_base_url' => 'https://smartora.orderssoft.com',
        ]);
    }

    protected function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'السوبر أدمن',
            'email' => 'sa-fixer@smartora.com',
            'password' => Hash::make('password123'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);
    }

    protected function createCompanyManager(): User
    {
        $company = Company::create([
            'name' => 'شركة اختبار',
            'slug' => 'fix-test-' . uniqid(),
            'status' => 'active',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonth(),
        ]);

        return User::create([
            'company_id' => $company->id,
            'name' => 'مدير',
            'email' => 'mgr-fixer@smartora.com',
            'password' => Hash::make('password123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);
    }

    public function test_company_admin_cannot_access_log_fix_endpoints(): void
    {
        $mgr = $this->createCompanyManager();

        $this->actingAs($mgr)
            ->getJson('/api/admin/logs/tickets')
            ->assertStatus(403);

        $this->actingAs($mgr)
            ->postJson('/api/admin/logs/tickets/analyze', ['log_message' => 'test'])
            ->assertStatus(403);
    }

    public function test_two_step_analyze_callback_approve_and_merge_workflow(): void
    {
        $admin = $this->createSuperAdmin();

        Http::fake([
            'http://172.21.0.1:8787/health' => Http::response(['ok' => true, 'agent' => 'gemini-cli', 'busy' => false], 200),
            'http://172.21.0.1:8787/analyze' => Http::response(['ok' => true, 'message' => 'started'], 202),
            'http://172.21.0.1:8787/fix' => Http::response(['ok' => true, 'message' => 'fixing'], 202),
            'http://172.21.0.1:8787/merge-pr' => Http::response(['ok' => true, 'message' => 'merging'], 202),
        ]);

        // Step 1: Analyze
        $analyzeRes = $this->actingAs($admin)
            ->postJson('/api/admin/logs/tickets/analyze', [
                'log_file' => 'laravel.log',
                'log_level' => 'error',
                'log_timestamp' => '2026-12-21 11:05:06',
                'log_message' => 'WAHA getQrCode failed: cURL error 28',
                'log_context' => '#0 WahaWhatsAppService.php(213)',
            ])
            ->assertStatus(201)
            ->assertJsonPath('ticket.status', LogFixTicket::STATUS_ANALYZING);

        $ticketId = (int) $analyzeRes->json('ticket.id');

        // Unsigned callback must be rejected
        $this->postJson("/api/internal/fixer/tickets/{$ticketId}/callback", [
            'status' => 'awaiting_approval',
        ])->assertStatus(401);

        // Signed callback delivers Step 1 explanation
        $bridge = app(LogFixBridgeService::class);
        $analysisPayload = json_encode([
            'status' => 'awaiting_approval',
            'severity' => 'medium',
            'needs_code_fix' => true,
            'analysis_summary' => 'انتهت مهلة طلب QR أثناء إعادة اتصال الجلسة.',
            'root_cause' => 'WahaWhatsAppService::getQrCode()',
            'proposed_plan' => 'إعادة فحص حالة الجلسة بعد restart قبل طلب QR.',
            'affected_files' => ['backend/app/Services/WahaWhatsAppService.php'],
        ], JSON_UNESCAPED_UNICODE);

        $this->withHeaders([
            'X-Fixer-Signature' => $bridge->signPayload($analysisPayload),
            'Content-Type' => 'application/json',
        ])->post("/api/internal/fixer/tickets/{$ticketId}/callback", json_decode($analysisPayload, true))
            ->assertStatus(200);

        $ticket = LogFixTicket::findOrFail($ticketId);
        $this->assertEquals(LogFixTicket::STATUS_AWAITING_APPROVAL, $ticket->status);
        $this->assertNotNull($ticket->analyzed_at);
        $this->assertEquals(1, SystemNotification::count());

        // Step 2: Admin explicitly approves fix
        $this->actingAs($admin)
            ->postJson("/api/admin/logs/tickets/{$ticketId}/approve", [
                'admin_note' => 'تأكد من عدم التأثير على الجلسات المتصلة',
                'fix_mode' => 'pr',
            ])
            ->assertStatus(200)
            ->assertJsonPath('ticket.status', LogFixTicket::STATUS_FIXING);

        // Signed callback reports PR created
        $prPayload = json_encode([
            'status' => 'pr_open',
            'fix_summary' => 'تم تحديث getQrCode للتحقق من WORKING.',
            'git_branch' => "fix/log-ticket-{$ticketId}",
            'git_commit' => 'abc1234',
            'git_diff' => "--- a/file.php\n+++ b/file.php\n+ // fixed",
            'pr_url' => 'https://github.com/Anwor-salim/smartora-ai/pull/99',
            'pr_number' => 99,
            'verification_output' => 'No syntax errors detected',
        ], JSON_UNESCAPED_UNICODE);

        $this->withHeaders([
            'X-Fixer-Signature' => $bridge->signPayload($prPayload),
            'Content-Type' => 'application/json',
        ])->post("/api/internal/fixer/tickets/{$ticketId}/callback", json_decode($prPayload, true))
            ->assertStatus(200);

        $this->assertEquals(LogFixTicket::STATUS_PR_OPEN, $ticket->fresh()->status);

        // Step 3: Merge PR
        $this->actingAs($admin)
            ->postJson("/api/admin/logs/tickets/{$ticketId}/merge")
            ->assertStatus(200);

        // List tickets includes bridge health
        $this->actingAs($admin)
            ->getJson('/api/admin/logs/tickets')
            ->assertStatus(200)
            ->assertJsonPath('bridge.online', true)
            ->assertJsonCount(1, 'tickets');
    }
}
