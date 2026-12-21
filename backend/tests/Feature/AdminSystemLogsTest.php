<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemNotification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class AdminSystemLogsTest extends TestCase
{
    use RefreshDatabase;

    private ?string $tempLogPath = null;

    protected function tearDown(): void
    {
        if ($this->tempLogPath && is_file($this->tempLogPath)) {
            @unlink($this->tempLogPath);
        }

        parent::tearDown();
    }

    protected function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'السوبر أدمن',
            'email' => 'admin-logs@smartora.com',
            'password' => Hash::make('password123'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);
    }

    protected function createCompanyManager(): User
    {
        $company = Company::create([
            'name' => 'منشأة اختبار السجلات',
            'slug' => 'logs-comp-' . uniqid(),
            'phone' => '771000222',
            'whatsapp_number' => '967771099999',
            'email' => 'logs-comp@example.com',
            'status' => 'active',
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
        ]);

        return User::create([
            'company_id' => $company->id,
            'name' => 'مدير المنشأة',
            'email' => 'mgr-logs@example.com',
            'password' => Hash::make('password123'),
            'role' => 'company_admin',
            'status' => 'active',
        ]);
    }

    public function test_error_and_warning_logs_automatically_create_admin_notifications_and_redact_secrets(): void
    {
        $admin = $this->createSuperAdmin();

        // Info and debug should NOT create notifications
        Log::info('Routine informational message');
        Log::debug('Routine debug message');
        $this->assertEquals(0, SystemNotification::count());

        // Error with exception & sensitive keys
        Log::error('Gemini request failed with key AIzaSyTestSecretKey12345678901234', [
            'api_key' => 'AIzaSyAnotherSecret12345678901234',
            'company_id' => 42,
            'exception' => new RuntimeException('Quota exceeded (429) for AIzaSyHiddenKey1234567890123456'),
        ]);

        // Duplicate within 60s should increment occurrences instead of duplicating row
        Log::error('Gemini request failed with key AIzaSyTestSecretKey12345678901234');

        // Warning should create a warning notification
        Log::warning('Gemini model models/gemini-flash-lite-latest returned status 429: Quota exceeded');

        $this->assertEquals(2, SystemNotification::count());

        $errorNotif = SystemNotification::where('type', 'danger')->first();
        $this->assertNotNull($errorNotif);
        $this->assertFalse((bool) $errorNotif->is_read);
        $this->assertStringNotContainsString('AIzaSy', $errorNotif->message);
        $this->assertStringContainsString('[REDACTED_API_KEY]', $errorNotif->message);
        $this->assertEquals('laravel_log', $errorNotif->data['source'] ?? null);
        $this->assertEquals('error', $errorNotif->data['level'] ?? null);
        $this->assertEquals(2, $errorNotif->data['occurrences'] ?? null);
        $this->assertEquals('[REDACTED]', $errorNotif->data['context']['api_key'] ?? null);
        $this->assertEquals(42, $errorNotif->data['context']['company_id'] ?? null);
        $this->assertEquals(RuntimeException::class, $errorNotif->data['exception']['class'] ?? null);
        $this->assertStringNotContainsString('AIzaSy', $errorNotif->data['exception']['message'] ?? '');

        $warnNotif = SystemNotification::where('type', 'warning')->first();
        $this->assertNotNull($warnNotif);
        $this->assertEquals('warning', $warnNotif->data['level'] ?? null);

        // Verify notifications API supports system_logs filter
        $res = $this->actingAs($admin)
            ->getJson('/api/admin/notifications?filter=system_logs')
            ->assertStatus(200)
            ->assertJsonPath('counts.system_logs', 2)
            ->assertJsonCount(2, 'notifications');

        $this->assertTrue((bool) $res->json('notifications.0.is_system_log'));
    }

    public function test_company_admin_cannot_access_or_clear_system_logs(): void
    {
        $manager = $this->createCompanyManager();

        $this->actingAs($manager)
            ->getJson('/api/admin/logs')
            ->assertStatus(403);

        $this->actingAs($manager)
            ->deleteJson('/api/admin/logs')
            ->assertStatus(403);
    }

    public function test_super_admin_can_read_filter_search_and_clear_laravel_logs(): void
    {
        $admin = $this->createSuperAdmin();

        $logFile = 'phpunit-sample-' . uniqid() . '.log';
        $this->tempLogPath = storage_path('logs/' . $logFile);
        if (!is_dir(dirname($this->tempLogPath))) {
            mkdir(dirname($this->tempLogPath), 0775, true);
        }

        $sampleLog = implode("\n", [
            '[2026-12-21 10:00:01] production.INFO: Webhook received successfully',
            '[2026-12-21 10:05:12] production.WARNING: Gemini model returned status 429: Quota exceeded',
            '[2026-12-21 10:10:45] production.ERROR: SQLSTATE[08006] Connection refused with AIzaSySuperSecretKey12345678901234',
            '#0 /var/www/html/app/Services/AiChatService.php(120): PDO->__construct()',
            '#1 {main}',
            '[2026-12-21 10:15:00] production.CRITICAL: WhatsApp WAHA bridge unreachable',
        ]) . "\n";

        file_put_contents($this->tempLogPath, $sampleLog);

        // 1. Read all entries (newest first)
        $allRes = $this->actingAs($admin)
            ->getJson("/api/admin/logs?file={$logFile}")
            ->assertStatus(200)
            ->assertJsonPath('current_file.name', $logFile)
            ->assertJsonPath('current_file.exists', true)
            ->assertJsonPath('counts.all', 4)
            ->assertJsonPath('counts.errors', 2)
            ->assertJsonPath('counts.warning', 1)
            ->assertJsonPath('counts.info', 1)
            ->assertJsonCount(4, 'entries');

        $this->assertEquals('critical', $allRes->json('entries.0.level'));
        $this->assertEquals('error', $allRes->json('entries.1.level'));
        $this->assertTrue((bool) $allRes->json('entries.1.has_context'));
        $this->assertStringContainsString('AiChatService.php(120)', (string) $allRes->json('entries.1.context'));
        $this->assertStringNotContainsString('AIzaSySuperSecretKey', (string) $allRes->json('entries.1.message'));

        // 2. Filter by errors only
        $this->actingAs($admin)
            ->getJson("/api/admin/logs?file={$logFile}&level=errors")
            ->assertStatus(200)
            ->assertJsonCount(2, 'entries');

        // 3. Search filter
        $this->actingAs($admin)
            ->getJson("/api/admin/logs?file={$logFile}&search=Quota")
            ->assertStatus(200)
            ->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.level', 'warning');

        // 3b. Date & time range filters
        $this->actingAs($admin)
            ->getJson("/api/admin/logs?file={$logFile}&date_from=2026-12-21&date_to=2026-12-21&time_from=10:05&time_to=10:12")
            ->assertStatus(200)
            ->assertJsonPath('counts.all', 2)
            ->assertJsonCount(2, 'entries');

        // 4. Path traversal protection
        $this->actingAs($admin)
            ->getJson('/api/admin/logs?file=../.env')
            ->assertStatus(422);

        // 5. Dashboard exposes log KPIs
        $this->actingAs($admin)
            ->getJson('/api/admin/dashboard')
            ->assertStatus(200)
            ->assertJsonStructure([
                'kpis' => ['log_errors_count', 'log_warnings_count'],
                'recent_log_errors',
            ]);

        // 6. Clear selected log file
        $this->actingAs($admin)
            ->deleteJson("/api/admin/logs?file={$logFile}")
            ->assertStatus(200);

        $this->assertSame('', file_get_contents($this->tempLogPath));

        $this->actingAs($admin)
            ->getJson("/api/admin/logs?file={$logFile}")
            ->assertStatus(200)
            ->assertJsonPath('counts.all', 0)
            ->assertJsonCount(0, 'entries');
    }
}
