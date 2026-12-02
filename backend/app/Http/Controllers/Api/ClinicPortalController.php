<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Complaint;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\SystemNotification;
use App\Services\AppointmentBookingService;
use App\Support\BookingSettings;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ClinicPortalController extends Controller
{
    protected function resolveActiveClinic(string $slug): ?Company
    {
        $company = Company::where('slug', trim($slug))->first();
        if (!$company || !$company->isSubscriptionActive()) {
            return null;
        }

        return $company;
    }

    public function show(string $slug, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveActiveClinic($slug);
        if (!$company) {
            return response()->json(['message' => 'بوابة العيادة غير متاحة أو الاشتراك غير نشط حالياً.'], 404);
        }

        $bookingCfg = BookingSettings::forCompany($company);
        $doctorScheduleEnabled = $bookingService->isDoctorScheduleEnabled($company);
        $registrationStatus = $bookingService->getRegistrationWindowStatus($company);
        $doctors = [];

        if ($doctorScheduleEnabled) {
            foreach ($bookingService->getActiveDoctors($company) as $doc) {
                $docReg = $bookingService->getDoctorRegistrationWindowStatus($company, $doc);
                $rawSlots = array_slice($bookingService->getAvailableSlotsForDoctor($company, $doc, null, true), 0, 20);
                $slots = array_map(static function (array $slot): array {
                    return [
                        'date' => (string) ($slot['date_string'] ?? ''),
                        'arabic_day' => (string) ($slot['arabic_day'] ?? ''),
                        'shift' => (string) ($slot['shift'] ?? 'morning'),
                        'shift_label' => (string) ($slot['shift_label'] ?? ''),
                        'time_range' => (string) ($slot['time_range'] ?? ''),
                        'start_time' => (string) ($slot['start_time'] ?? ''),
                        'remaining' => (int) ($slot['remaining'] ?? 0),
                        'capacity' => (int) ($slot['capacity'] ?? 0),
                    ];
                }, $rawSlots);

                $doctors[] = [
                    'name' => $doc['name'] ?? '',
                    'specialty' => $doc['specialty'] ?? '',
                    'shifts' => $doc['shifts'] ?? ['morning', 'evening'],
                    'registration_status' => [
                        'open' => (bool) ($docReg['open'] ?? true),
                        'message' => $docReg['message'] ?? null,
                    ],
                    'available_slots' => $slots,
                ];
            }
        }

        $depositCfg = (array) ($bookingCfg['deposit'] ?? []);

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'industry_type' => $company->industry_type,
                'address' => $company->address,
                'google_maps_url' => $company->google_maps_url,
                'working_hours' => $company->working_hours,
                'phone' => $company->phone,
                'whatsapp_number' => $company->whatsapp_number,
                'support_phone' => $company->support_phone,
                'about_us' => $company->about_us,
                'services_offered' => $company->services_offered,
            ],
            'booking' => [
                'enabled' => $company->hasModule('appointments'),
                'registration_status' => [
                    'open' => (bool) ($registrationStatus['open'] ?? true),
                    'message' => $registrationStatus['message'] ?? null,
                ],
                'fields' => array_values((array) ($bookingCfg['fields'] ?? BookingSettings::defaultFields())),
                'doctor_schedule_enabled' => $doctorScheduleEnabled,
                'doctors' => $doctors,
                'available_dates' => $bookingService->getAvailableDatesSummary($company, 10),
                'deposit' => [
                    'enabled' => !empty($depositCfg['enabled']),
                    'amount' => $depositCfg['amount'] ?? null,
                    'currency' => $depositCfg['currency'] ?? 'SAR',
                    'instructions' => $depositCfg['instructions'] ?? null,
                ],
            ],
            'complaints_enabled' => $company->hasModule('complaints'),
            'inquiries_enabled' => true,
        ]);
    }

    public function bookAppointment(Request $request, string $slug, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveActiveClinic($slug);
        if (!$company) {
            return response()->json(['message' => 'بوابة العيادة غير متاحة أو الاشتراك غير نشط حالياً.'], 404);
        }
        if (!$company->hasModule('appointments')) {
            return response()->json(['message' => 'خدمة حجز المواعيد غير مفعلة لهذه العيادة حالياً.'], 403);
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|min:2|max:120',
            'customer_phone' => 'required|string|min:6|max:30',
            'appointment_date' => 'required|date',
            'appointment_time' => 'nullable|string|max:40',
            'doctor_name' => 'nullable|string|max:120',
            'shift' => 'nullable|string|in:morning,evening',
            'form_data' => 'nullable|array',
            'deposit_reference' => 'nullable|string|max:120',
            'deposit_receipt' => 'nullable|image|max:5120',
        ]);

        $phone = PhoneNormalizer::normalize($validated['customer_phone'])
            ?? preg_replace('/\D+/', '', $validated['customer_phone']);

        if (!$phone) {
            return response()->json(['message' => 'يرجى إدخال رقم هاتف صحيح.'], 422);
        }

        $tz = $bookingService->getCompanyTimezone($company);
        $targetDate = Carbon::parse($validated['appointment_date'], $tz)->startOfDay();

        $conversation = Conversation::firstOrCreate(
            [
                'company_id' => $company->id,
                'customer_phone' => $phone,
                'channel' => 'clinic_portal',
            ],
            [
                'customer_name' => trim($validated['customer_name']),
                'status' => 'open',
                'last_message_at' => now(),
            ]
        );

        $depositData = null;
        if ($request->hasFile('deposit_receipt')) {
            $file = $request->file('deposit_receipt');
            $path = $file->store("deposit_receipts/{$company->id}", 'public');
            $depositData = [
                'deposit_status' => 'submitted',
                'deposit_reference' => $validated['deposit_reference'] ?? null,
                'deposit_receipt_path' => $path,
                'deposit_receipt_mime' => $file->getMimeType(),
                'deposit_submitted_at' => now(),
            ];
        } elseif (!empty($validated['deposit_reference'])) {
            $depositData = [
                'deposit_status' => 'submitted',
                'deposit_reference' => trim($validated['deposit_reference']),
                'deposit_submitted_at' => now(),
            ];
        }

        $doctorSlot = null;
        if (!empty($validated['doctor_name'])) {
            $doctorSlot = [
                'doctor_name' => trim($validated['doctor_name']),
                'shift' => $validated['shift'] ?? 'morning',
            ];
        }

        $formData = array_merge(
            (array) ($validated['form_data'] ?? []),
            [
                'customer_name' => trim($validated['customer_name']),
                'customer_phone' => $phone,
            ]
        );

        $res = $bookingService->createAppointment(
            $company,
            $conversation,
            $formData,
            $targetDate,
            $validated['appointment_time'] ?? null,
            trim($validated['customer_name']),
            $depositData,
            $doctorSlot
        );

        if (empty($res['ok'])) {
            return response()->json([
                'message' => $res['message'] ?? 'تعذر تثبيت الموعد، يرجى اختيار يوم أو موعد آخر.',
            ], 422);
        }

        $appt = $res['appointment'];

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => 'حجز موعد جديد من بوابة العيادة',
            'message' => "قام {$appt->customer_name} ({$phone}) بحجز موعد #{$appt->booking_code} بتاريخ {$appt->appointment_date}.",
            'type' => 'info',
            'is_read' => false,
        ]);

        return response()->json([
            'message' => 'تم إرسال طلب حجز الموعد بنجاح!',
            'appointment' => [
                'id' => $appt->id,
                'booking_code' => $appt->booking_code,
                'status' => $appt->status,
                'appointment_date' => $appt->appointment_date?->format('Y-m-d') ?? (string) $appt->appointment_date,
                'appointment_time' => $appt->appointment_time,
                'queue_number' => $appt->queue_number,
                'doctor_name' => $appt->doctor_name,
                'shift' => $appt->shift,
            ],
        ], 201);
    }

    public function submitComplaint(Request $request, string $slug): JsonResponse
    {
        $company = $this->resolveActiveClinic($slug);
        if (!$company) {
            return response()->json(['message' => 'بوابة العيادة غير متاحة أو الاشتراك غير نشط حالياً.'], 404);
        }
        if (!$company->hasModule('complaints')) {
            return response()->json(['message' => 'خدمة استقبال الشكاوى غير مفعلة لهذه العيادة حالياً.'], 403);
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|min:2|max:120',
            'customer_phone' => 'required|string|min:6|max:30',
            'subject' => 'required|string|min:2|max:180',
            'details' => 'required|string|min:5|max:2000',
        ]);

        $phone = PhoneNormalizer::normalize($validated['customer_phone'])
            ?? preg_replace('/\D+/', '', $validated['customer_phone']);

        $ticketCode = 'CMP-' . strtoupper(Str::random(6));

        $complaint = Complaint::create([
            'company_id' => $company->id,
            'ticket_code' => $ticketCode,
            'channel' => 'clinic_portal',
            'customer_phone' => $phone,
            'customer_name' => trim($validated['customer_name']),
            'subject' => trim($validated['subject']),
            'details' => trim($validated['details']),
            'priority' => 'normal',
            'status' => 'open',
        ]);

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => 'شكوى جديدة من بوابة العيادة',
            'message' => "تذكرة #{$complaint->ticket_code} من {$complaint->customer_name}: {$complaint->subject}",
            'type' => 'warning',
            'is_read' => false,
        ]);

        return response()->json([
            'message' => 'تم استلام شكواك بنجاح، وسيتم متابعتها من قبل الإدارة.',
            'complaint' => [
                'id' => $complaint->id,
                'ticket_code' => $complaint->ticket_code,
                'status' => $complaint->status,
            ],
        ], 201);
    }

    public function submitInquiry(Request $request, string $slug): JsonResponse
    {
        $company = $this->resolveActiveClinic($slug);
        if (!$company) {
            return response()->json(['message' => 'بوابة العيادة غير متاحة أو الاشتراك غير نشط حالياً.'], 404);
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|min:2|max:120',
            'customer_phone' => 'required|string|min:6|max:30',
            'interest' => 'required|string|min:2|max:180',
            'notes' => 'required|string|min:4|max:2000',
        ]);

        $phone = PhoneNormalizer::normalize($validated['customer_phone'])
            ?? preg_replace('/\D+/', '', $validated['customer_phone']);

        $leadCode = 'INQ-' . strtoupper(Str::random(6));

        $lead = Lead::create([
            'company_id' => $company->id,
            'lead_code' => $leadCode,
            'channel' => 'clinic_portal',
            'customer_phone' => $phone,
            'customer_name' => trim($validated['customer_name']),
            'interest' => trim($validated['interest']),
            'notes' => trim($validated['notes']),
            'status' => 'new',
        ]);

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => 'استفسار جديد من بوابة العيادة',
            'message' => "استفسار #{$lead->lead_code} من {$lead->customer_name} حول: {$lead->interest}",
            'type' => 'info',
            'is_read' => false,
        ]);

        return response()->json([
            'message' => 'تم إرسال استفسارك بنجاح، سيتواصل معك فريق العيادة قريباً.',
            'inquiry' => [
                'id' => $lead->id,
                'lead_code' => $lead->lead_code,
                'status' => $lead->status,
            ],
        ], 201);
    }
}
