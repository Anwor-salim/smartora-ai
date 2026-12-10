<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\DentalAttachment;
use App\Models\DentalPatient;
use App\Models\User;
use App\Services\AiChatService;
use App\Support\FeatureCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DentalRecordsTest extends TestCase
{
    use RefreshDatabase;

    private function createDentalCompany(): array
    {
        $company = Company::create([
            'name' => 'عيادة الابتسامة للأسنان',
            'slug' => 'smile-dental',
            'industry_type' => 'dental',
            'status' => 'active',
            'subscription_expires_at' => Carbon::now()->addMonth(),
            'enabled_channels' => ['whatsapp'],
            'enabled_modules' => ['appointments', 'dental_records', 'complaints', 'leads', 'reminders'],
        ]);

        $admin = User::create([
            'company_id' => $company->id,
            'name' => 'د. سارة',
            'email' => 'dental@example.com',
            'password' => 'password123',
            'role' => 'company_admin',
            'status' => 'active',
        ]);

        return [$company, $admin];
    }

    public function test_dental_industry_preset_is_whatsapp_only_with_dental_records(): void
    {
        $preset = FeatureCatalog::industries()['dental'];

        $this->assertSame(['whatsapp'], $preset['channels']);
        $this->assertContains('appointments', $preset['modules']);
        $this->assertContains('dental_records', $preset['modules']);
    }

    public function test_clinic_doctors_endpoint_treats_dental_as_clinic(): void
    {
        [, $admin] = $this->createDentalCompany();

        $this->actingAs($admin)
            ->getJson('/api/company/clinic-doctors')
            ->assertOk()
            ->assertJsonPath('is_clinic', true);
    }

    public function test_create_patient_plan_session_attachment_and_auto_next_appointment(): void
    {
        Storage::fake('public');
        [$company, $admin] = $this->createDentalCompany();

        // 1. Create patient with medical alerts
        $pRes = $this->actingAs($admin)->postJson('/api/company/dental/patients', [
            'name' => 'خالد سالم',
            'phone' => '967771234567',
            'age' => 32,
            'medical_alerts' => ['حساسية بنج', 'سكري'],
        ]);
        $pRes->assertCreated();
        $patientId = $pRes->json('patient.id');

        // 2. Create 3-session crown treatment plan
        $planRes = $this->actingAs($admin)->postJson("/api/company/dental/patients/{$patientId}/plans", [
            'title' => 'تركيب تاج زيركون',
            'tooth_number' => '16',
            'procedure_type' => 'crown',
            'doctor_name' => 'د. سارة',
            'planned_sessions_count' => 3,
            'total_cost' => 1200,
        ]);
        $planRes->assertCreated();
        $planId = $planRes->json('plan.id');

        // 3. Record Session 1 with payment and next session date
        $nextDate = Carbon::now()->addDays(7)->toDateString();
        $sessRes = $this->actingAs($admin)->postJson("/api/company/dental/plans/{$planId}/sessions", [
            'title' => 'كشف شامل وأشعة وأخذ مقاس',
            'paid_in_session' => 400,
            'notes' => 'تم أخذ المقاس وإرسالها للمعمل.',
            'next_session_date' => $nextDate,
            'next_session_time' => '11:00',
        ]);
        $sessRes->assertCreated();
        $sessionId = $sessRes->json('session.id');
        $this->assertNotNull($sessRes->json('appointment_id'));

        $this->assertDatabaseHas('appointments', [
            'id' => $sessRes->json('appointment_id'),
            'company_id' => $company->id,
            'customer_name' => 'خالد سالم',
            'status' => 'approved',
        ]);

        // 4. Upload X-ray attachment to session
        $attRes = $this->actingAs($admin)->post("/api/company/dental/sessions/{$sessionId}/attachments", [
            'file' => UploadedFile::fake()->image('xray.jpg'),
            'title' => 'أشعة بانوراما',
            'category' => 'xray',
        ]);
        $attRes->assertCreated();
        $this->assertSame(1, DentalAttachment::where('dental_patient_id', $patientId)->count());

        // 5. Fetch full dossier & verify financial balance
        $dossier = $this->actingAs($admin)->getJson("/api/company/dental/patients/{$patientId}");
        $dossier->assertOk()
            ->assertJsonPath('patient.name', 'خالد سالم')
            ->assertJsonPath('financial.total_cost', 1200)
            ->assertJsonPath('financial.paid_amount', 400)
            ->assertJsonPath('financial.balance_due', 800);
    }

    public function test_whatsapp_bot_answers_dental_patient_next_session_inquiry(): void
    {
        [$company, $admin] = $this->createDentalCompany();
        $nextDate = Carbon::now()->addDays(4)->toDateString();

        $patient = DentalPatient::create([
            'company_id' => $company->id,
            'name' => 'ليلى حسن',
            'phone' => '967770001122',
        ]);

        $planRes = $this->actingAs($admin)->postJson("/api/company/dental/patients/{$patient->id}/plans", [
            'title' => 'سحب عصب ضرس',
            'tooth_number' => '36',
            'procedure_type' => 'root_canal',
            'doctor_name' => 'د. سارة',
            'planned_sessions_count' => 3,
        ])->assertCreated();

        $this->actingAs($admin)->postJson("/api/company/dental/plans/{$planRes->json('plan.id')}/sessions", [
            'title' => 'فتح العصب والتنظيف الأولي',
            'next_session_date' => $nextDate,
            'next_session_time' => '17:00',
        ])->assertCreated();

        /** @var AiChatService $ai */
        $ai = app(AiChatService::class);
        $reply = $ai->handleCustomerMessage($company, '967770001122', 'متى جلستي الجاية؟', 'whatsapp', 'ليلى حسن');

        $this->assertSame('dental_records_engine', $reply['engine']);
        $this->assertStringContainsString('سحب عصب ضرس', $reply['reply']);
        $this->assertStringContainsString($nextDate, $reply['reply']);
    }
}
