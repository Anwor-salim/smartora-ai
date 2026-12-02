<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Complaint;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClinicPortalTest extends TestCase
{
    use RefreshDatabase;

    private function createClinicCompany(array $overrides = []): Company
    {
        return Company::create(array_merge([
            'name' => 'عيادة النور التخصصية',
            'slug' => 'alnoor-clinic',
            'industry_type' => 'clinic',
            'subscription_status' => 'active',
            'subscription_ends_at' => Carbon::now()->addMonth(),
            'is_active' => true,
            'enabled_modules' => ['appointments', 'complaints'],
            'booking_settings' => [
                'enabled' => true,
                'fields' => [
                    ['key' => 'age', 'label' => 'العمر', 'type' => 'number', 'required' => false],
                ],
                'deposit' => ['enabled' => false],
            ],
        ], $overrides));
    }

    public function test_public_clinic_portal_returns_clinic_info_and_booking_settings(): void
    {
        $company = $this->createClinicCompany();

        $res = $this->getJson("/api/clinic/{$company->slug}");

        $res->assertOk()
            ->assertJsonPath('company.name', 'عيادة النور التخصصية')
            ->assertJsonPath('company.slug', 'alnoor-clinic')
            ->assertJsonPath('booking.enabled', true)
            ->assertJsonPath('complaints_enabled', true)
            ->assertJsonPath('inquiries_enabled', true);
    }

    public function test_public_clinic_portal_returns_404_for_unknown_slug(): void
    {
        $this->getJson('/api/clinic/non-existent-clinic-slug')->assertNotFound();
    }

    public function test_visitor_can_book_appointment_via_clinic_portal(): void
    {
        $company = $this->createClinicCompany();
        $date = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        $res = $this->postJson("/api/clinic/{$company->slug}/appointments", [
            'customer_name' => 'سارة أحمد',
            'customer_phone' => '770123456',
            'appointment_date' => $date,
            'appointment_time' => '10:30 ص',
            'form_data' => ['age' => 28],
        ]);

        $res->assertCreated()
            ->assertJsonStructure(['message', 'appointment' => ['id', 'booking_code', 'status', 'appointment_date']]);

        $this->assertDatabaseHas('appointments', [
            'company_id' => $company->id,
            'customer_name' => 'سارة أحمد',
            'customer_phone' => '770123456',
        ]);
    }

    public function test_visitor_can_submit_complaint_via_clinic_portal(): void
    {
        $company = $this->createClinicCompany();

        $res = $this->postJson("/api/clinic/{$company->slug}/complaints", [
            'customer_name' => 'خالد علي',
            'customer_phone' => '771112233',
            'subject' => 'تأخر الموعد',
            'details' => 'انتظرت أكثر من نصف ساعة عن موعدي المحدد.',
        ]);

        $res->assertCreated()
            ->assertJsonStructure(['message', 'complaint' => ['id', 'ticket_code', 'status']]);

        $this->assertDatabaseHas('complaints', [
            'company_id' => $company->id,
            'channel' => 'clinic_portal',
            'subject' => 'تأخر الموعد',
        ]);
    }

    public function test_visitor_can_submit_inquiry_via_clinic_portal(): void
    {
        $company = $this->createClinicCompany();

        $res = $this->postJson("/api/clinic/{$company->slug}/inquiries", [
            'customer_name' => 'منى حسن',
            'customer_phone' => '772223344',
            'interest' => 'سعر تنظيف الأسنان',
            'notes' => 'هل يوجد عرض لتنظيف وتبييض الأسنان هذا الأسبوع؟',
        ]);

        $res->assertCreated()
            ->assertJsonStructure(['message', 'inquiry' => ['id', 'lead_code', 'status']]);

        $this->assertDatabaseHas('leads', [
            'company_id' => $company->id,
            'channel' => 'clinic_portal',
            'interest' => 'سعر تنظيف الأسنان',
        ]);
    }
}
