<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\SystemNotification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminPortalApiTest extends TestCase
{
    use RefreshDatabase;

    protected function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'السوبر أدمن',
            'email' => 'admin@smartora.com',
            'password' => Hash::make('password123'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);
    }

    protected function createCompanyWithManager(string $status = 'active'): array
    {
        $company = Company::create([
            'name' => 'منشأة تجريبية ' . uniqid(),
            'slug' => 'comp-' . uniqid(),
            'phone' => '771000222',
            'whatsapp_number' => '9677710' . random_int(1000, 9999),
            'email' => 'comp' . uniqid() . '@example.com',
            'status' => $status,
            'subscription_plan' => '3_months',
            'subscription_starts_at' => Carbon::now()->subDay(),
            'subscription_expires_at' => Carbon::now()->addMonths(3),
            'settings' => ['greeting_message' => 'مرحباً بكم!'],
        ]);

        $manager = User::create([
            'company_id' => $company->id,
            'name' => 'مدير المنشأة',
            'email' => 'mgr-' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'company_admin',
            'status' => $status === 'active' ? 'active' : 'inactive',
        ]);

        return compact('company', 'manager');
    }

    public function test_company_admin_is_forbidden_from_admin_portal_endpoints(): void
    {
        ['manager' => $manager] = $this->createCompanyWithManager();

        $this->actingAs($manager)
            ->getJson('/api/admin/dashboard')
            ->assertStatus(403);

        $this->actingAs($manager)
            ->getJson('/api/admin/companies')
            ->assertStatus(403);

        $this->actingAs($manager)
            ->getJson('/api/admin/users')
            ->assertStatus(403);
    }

    public function test_super_admin_dashboard_and_company_lifecycle_endpoints(): void
    {
        $admin = $this->createSuperAdmin();
        ['company' => $pendingComp, 'manager' => $pendingMgr] = $this->createCompanyWithManager('pending');

        // Create a conversation & unread notification for dashboard analytics
        $conv = Conversation::create([
            'company_id' => $pendingComp->id,
            'channel' => 'whatsapp',
            'customer_phone' => '967773000111',
            'customer_name' => 'خالد',
            'last_message' => 'السلام عليكم',
            'last_interaction_at' => Carbon::now(),
        ]);
        Message::create(['conversation_id' => $conv->id, 'sender' => 'customer', 'message' => 'السلام عليكم']);

        Appointment::create([
            'company_id' => $pendingComp->id,
            'conversation_id' => $conv->id,
            'booking_code' => 'BK-ADM-01',
            'channel' => 'whatsapp',
            'customer_phone' => '967773000111',
            'customer_name' => 'خالد',
            'appointment_date' => Carbon::tomorrow()->toDateString(),
            'queue_number' => 1,
            'status' => 'pending',
        ]);

        SystemNotification::create([
            'company_id' => $pendingComp->id,
            'title' => 'طلب تسجيل',
            'message' => 'منشأة جديدة بانتظار التفعيل',
            'type' => 'warning',
            'is_read' => false,
        ]);

        // 1. Dashboard stats & charts
        $dash = $this->actingAs($admin)
            ->getJson('/api/admin/dashboard?range=all')
            ->assertStatus(200)
            ->assertJsonStructure([
                'kpis' => [
                    'total_companies',
                    'active_companies',
                    'pending_companies',
                    'total_conversations',
                    'total_appointments',
                    'total_users',
                    'unread_notifications',
                ],
                'charts' => [
                    'top_companies',
                    'subscription_breakdown',
                    'channel_breakdown',
                ],
                'recent_companies',
                'recent_notifications',
            ]);

        $this->assertEquals(1, $dash->json('kpis.pending_companies'));
        $this->assertEquals(1, $dash->json('kpis.unread_notifications'));

        // 2. Approve pending company
        $this->actingAs($admin)
            ->postJson("/api/admin/companies/{$pendingComp->id}/approve", ['approved_plan' => '6_months'])
            ->assertStatus(200)
            ->assertJsonPath('company.status', 'active');

        $this->assertEquals('active', $pendingMgr->fresh()->status);
        $this->assertEquals('6_months', $pendingComp->fresh()->subscription_plan);

        // 3. Create new company via admin modal
        $createRes = $this->actingAs($admin)
            ->postJson('/api/admin/companies', [
                'name' => 'عيادة الوفاء',
                'phone' => '772233445',
                'whatsapp_number' => '967772233445',
                'subscription_plan' => 'yearly',
                'subscription_months' => 12,
                'user_name' => 'د. صالح',
                'user_email' => 'wafa@smartora.com',
                'user_password' => 'secret123',
            ])
            ->assertStatus(201);

        $newId = (int) $createRes->json('company.id');

        // 4. Show + Update company
        $this->actingAs($admin)
            ->getJson("/api/admin/companies/{$newId}")
            ->assertStatus(200)
            ->assertJsonPath('company.name', 'عيادة الوفاء');

        $this->actingAs($admin)
            ->putJson("/api/admin/companies/{$newId}", [
                'name' => 'عيادة الوفاء التخصصية',
                'whatsapp_number' => '967772233445',
                'status' => 'active',
                'subscription_plan' => 'yearly',
                'about_us' => 'عيادة متكاملة',
                'greeting_message' => 'أهلاً بكم في الوفاء التخصصية',
            ])
            ->assertStatus(200)
            ->assertJsonPath('company.name', 'عيادة الوفاء التخصصية');

        // 5. Update credentials + Extend + Toggle status + Delete
        $this->actingAs($admin)
            ->postJson("/api/admin/companies/{$newId}/credentials", [
                'email' => 'wafa-new@smartora.com',
                'name' => 'د. صالح الجديد',
                'password' => 'newpass123',
            ])
            ->assertStatus(200)
            ->assertJsonPath('admin_user.email', 'wafa-new@smartora.com');

        $this->actingAs($admin)
            ->postJson("/api/admin/companies/{$newId}/extend-subscription", ['days' => 30])
            ->assertStatus(200);

        $this->actingAs($admin)
            ->postJson("/api/admin/companies/{$newId}/toggle-status")
            ->assertStatus(200)
            ->assertJsonPath('status', 'suspended');

        $this->actingAs($admin)
            ->deleteJson("/api/admin/companies/{$newId}")
            ->assertStatus(200);
    }

    public function test_super_admin_users_conversations_notifications_and_simulator_endpoints(): void
    {
        $admin = $this->createSuperAdmin();
        ['company' => $comp] = $this->createCompanyWithManager('active');

        // 1. Users CRUD + self-delete protection
        $userRes = $this->actingAs($admin)
            ->postJson('/api/admin/users', [
                'name' => 'مشرف مساعد',
                'email' => 'subadmin@smartora.com',
                'password' => 'pass1234',
                'role' => 'super_admin',
                'status' => 'active',
            ])
            ->assertStatus(201);

        $createdUserId = (int) $userRes->json('user.id');

        $this->actingAs($admin)
            ->getJson('/api/admin/users')
            ->assertStatus(200)
            ->assertJsonPath('counts.super_admin', 2);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$createdUserId}", [
                'name' => 'مشرف محدث',
                'email' => 'subadmin@smartora.com',
                'role' => 'company_admin',
                'company_id' => $comp->id,
                'status' => 'active',
            ])
            ->assertStatus(200)
            ->assertJsonPath('user.name', 'مشرف محدث');

        // Cannot delete self
        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$admin->id}")
            ->assertStatus(422);

        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$createdUserId}")
            ->assertStatus(200);

        // 2. Global conversations + pause + reset + delete
        $conv = Conversation::create([
            'company_id' => $comp->id,
            'channel' => 'instagram',
            'customer_phone' => 'ig:123456',
            'customer_name' => 'سارة',
            'conversation_state' => 'booking',
            'last_message' => 'كم السعر؟',
            'last_interaction_at' => Carbon::now(),
        ]);
        Message::create(['conversation_id' => $conv->id, 'sender' => 'customer', 'message' => 'كم السعر؟']);

        $this->actingAs($admin)
            ->getJson('/api/admin/conversations?channel=instagram')
            ->assertStatus(200)
            ->assertJsonCount(1, 'conversations');

        $this->actingAs($admin)
            ->getJson("/api/admin/conversations/{$conv->id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'messages');

        $this->actingAs($admin)
            ->postJson("/api/admin/conversations/{$conv->id}/toggle-pause")
            ->assertStatus(200)
            ->assertJsonPath('ai_paused', true);

        $this->actingAs($admin)
            ->postJson("/api/admin/conversations/{$conv->id}/reset-context")
            ->assertStatus(200)
            ->assertJsonPath('conversation_state', 'browsing');

        $this->actingAs($admin)
            ->deleteJson("/api/admin/conversations/{$conv->id}")
            ->assertStatus(200);

        // 3. Notifications CRUD & mark all read
        $notifRes = $this->actingAs($admin)
            ->postJson('/api/admin/notifications', [
                'company_id' => $comp->id,
                'title' => 'إشعار إداري',
                'message' => 'رسالة اختبار',
                'type' => 'info',
            ])
            ->assertStatus(201);
        $notifId = (int) $notifRes->json('notification.id');

        $this->actingAs($admin)
            ->getJson('/api/admin/notifications')
            ->assertStatus(200)
            ->assertJsonPath('counts.unread', 1);

        $this->actingAs($admin)
            ->postJson('/api/admin/notifications/read-all')
            ->assertStatus(200);

        $this->actingAs($admin)
            ->deleteJson("/api/admin/notifications/{$notifId}")
            ->assertStatus(200);

        // 4. Global simulator send & reset
        $this->actingAs($admin)
            ->postJson('/api/admin/simulator/send', [
                'company_id' => $comp->id,
                'message' => 'مرحبا',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->actingAs($admin)
            ->postJson('/api/admin/simulator/reset', [
                'company_id' => $comp->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('greeting', 'مرحباً بكم!');
    }
}
