<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use App\Services\AppointmentBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReservedQueueSlotsTest extends TestCase
{
    use RefreshDatabase;

    private function createClinicWithReservedSlots(): array
    {
        $monday = strtolower(Carbon::now()->next(Carbon::MONDAY)->format('D'));

        $company = Company::create([
            'name' => 'عيادة الأمل',
            'slug' => 'alamal-clinic',
            'industry_type' => 'clinic',
            'status' => 'active',
            'subscription_expires_at' => Carbon::now()->addMonth(),
            'enabled_modules' => ['appointments'],
            'settings' => [
                'booking_enabled' => true,
                'booking_schedule' => [
                    'enabled' => true,
                    'default_slot_capacity' => 15,
                    'default_queue_start_from' => 4,
                    'doctors' => [
                        [
                            'id' => 'doc_1',
                            'name' => 'د. سعيد وحدين',
                            'specialty' => 'أطفال',
                            'active' => true,
                            'queue_start_from' => 4,
                            'slots' => [
                                $monday => ['morning' => ['enabled' => true, 'capacity' => 15]],
                            ],
                        ],
                        [
                            'id' => 'doc_2',
                            'name' => 'د. آمنة سرور',
                            'specialty' => 'قلب',
                            'active' => true,
                            'queue_start_from' => 2,
                            'slots' => [
                                $monday => ['morning' => ['enabled' => true, 'capacity' => 10]],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $admin = User::create([
            'company_id' => $company->id,
            'name' => 'مدير العيادة',
            'email' => 'admin@alamal.test',
            'password' => 'password123',
            'role' => 'company_admin',
            'status' => 'active',
            'staff_permissions' => [],
        ]);

        $staffNoPerm = User::create([
            'company_id' => $company->id,
            'name' => 'موظف استقبال',
            'email' => 'staff@alamal.test',
            'password' => 'password123',
            'role' => 'company_admin',
            'status' => 'active',
            'staff_permissions' => [
                'appointments' => ['view' => true, 'create' => true, 'edit' => false, 'delete' => false, 'book_reserved_slots' => false],
            ],
        ]);

        $staffWithPerm = User::create([
            'company_id' => $company->id,
            'name' => 'مشرف استقبال',
            'email' => 'supervisor@alamal.test',
            'password' => 'password123',
            'role' => 'company_admin',
            'status' => 'active',
            'staff_permissions' => [
                'appointments' => ['view' => true, 'create' => true, 'edit' => true, 'delete' => false, 'book_reserved_slots' => true],
            ],
        ]);

        return [$company, $admin, $staffNoPerm, $staffWithPerm];
    }

    public function test_public_and_bot_bookings_start_from_configured_queue_number_even_after_admin_books_reserved_slot(): void
    {
        [$company, $admin] = $this->createClinicWithReservedSlots();
        $date = Carbon::now()->next(Carbon::MONDAY);

        // 1. Admin books reserved slot #2 first
        $adminRes = $this->actingAs($admin)->postJson('/api/company/appointments', [
            'customer_name' => 'مراجع VIP',
            'customer_phone' => '967770000002',
            'doctor_name' => 'د. سعيد وحدين',
            'appointment_date' => $date->toDateString(),
            'shift' => 'morning',
            'requested_queue_number' => 2,
        ]);
        $adminRes->assertCreated()->assertJsonPath('appointment.queue_number', 2);

        // 2. Public/Bot booking must STILL start at #4 (not #3!)
        /** @var AppointmentBookingService $svc */
        $svc = app(AppointmentBookingService::class);
        $conv = Conversation::create([
            'company_id' => $company->id,
            'customer_phone' => '967771111111',
            'customer_name' => 'مراجع بوت',
            'channel' => 'whatsapp',
            'status' => 'active',
        ]);
        $botRes = $svc->createAppointment(
            $company,
            $conv,
            ['customer_name' => 'مراجع بوت'],
            $date,
            '08:00',
            'مراجع بوت',
            null,
            ['doctor_name' => 'د. سعيد وحدين', 'shift' => 'morning', 'capacity' => 15]
        );
        $this->assertTrue($botRes['ok']);
        $this->assertSame(4, $botRes['appointment']->queue_number);

        // 3. Per-doctor override: Dr. Amina starts from #2
        $conv2 = Conversation::create([
            'company_id' => $company->id,
            'customer_phone' => '967772222222',
            'customer_name' => 'مراجع د. آمنة',
            'channel' => 'whatsapp',
            'status' => 'active',
        ]);
        $botRes2 = $svc->createAppointment(
            $company,
            $conv2,
            ['customer_name' => 'مراجع د. آمنة'],
            $date,
            '08:00',
            'مراجع د. آمنة',
            null,
            ['doctor_name' => 'د. آمنة سرور', 'shift' => 'morning', 'capacity' => 10]
        );
        $this->assertTrue($botRes2['ok']);
        $this->assertSame(2, $botRes2['appointment']->queue_number);
    }

    public function test_staff_without_permission_cannot_book_reserved_slot_but_staff_with_permission_can(): void
    {
        [$company, $admin, $staffNoPerm, $staffWithPerm] = $this->createClinicWithReservedSlots();
        $dateStr = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        // Staff without permission trying to book #1 -> 403
        $this->actingAs($staffNoPerm)->postJson('/api/company/appointments', [
            'customer_name' => 'محاولة غير مصرحة',
            'customer_phone' => '967773333333',
            'doctor_name' => 'د. سعيد وحدين',
            'appointment_date' => $dateStr,
            'shift' => 'morning',
            'requested_queue_number' => 1,
        ])->assertForbidden();

        // Staff without permission doing normal booking -> succeeds starting at #4
        $this->actingAs($staffNoPerm)->postJson('/api/company/appointments', [
            'customer_name' => 'حجز استقبال عادي',
            'customer_phone' => '967774444444',
            'doctor_name' => 'د. سعيد وحدين',
            'appointment_date' => $dateStr,
            'shift' => 'morning',
        ])->assertCreated()->assertJsonPath('appointment.queue_number', 4);

        // Staff WITH permission can book reserved #1
        $this->actingAs($staffWithPerm)->postJson('/api/company/appointments', [
            'customer_name' => 'حجز مشرف مصرح',
            'customer_phone' => '967775555555',
            'doctor_name' => 'د. سعيد وحدين',
            'appointment_date' => $dateStr,
            'shift' => 'morning',
            'requested_queue_number' => 1,
        ])->assertCreated()->assertJsonPath('appointment.queue_number', 1);

        // Duplicate reserved slot #1 -> 422
        $this->actingAs($admin)->postJson('/api/company/appointments', [
            'customer_name' => 'تكرار دور',
            'customer_phone' => '967776666666',
            'doctor_name' => 'د. سعيد وحدين',
            'appointment_date' => $dateStr,
            'shift' => 'morning',
            'requested_queue_number' => 1,
        ])->assertStatus(422);
    }
}
