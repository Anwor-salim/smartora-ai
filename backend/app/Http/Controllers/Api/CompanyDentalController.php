<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\DentalAttachment;
use App\Models\DentalPatient;
use App\Models\DentalSession;
use App\Models\DentalTreatmentPlan;
use App\Services\AppointmentBookingService;
use App\Services\ChannelMessageService;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CompanyDentalController extends Controller
{
    protected function resolveCompany(Request $request): ?Company
    {
        $user = $request->user();
        if (!$user) {
            return null;
        }

        if ($user->isCompanyAdmin()) {
            return $user->company_id ? Company::find($user->company_id) : null;
        }

        return ($user->company_id ? Company::find($user->company_id) : null) ?? Company::first();
    }

    public function patients(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $query = DentalPatient::where('company_id', $company->id)
            ->with(['treatmentPlans:id,dental_patient_id,total_cost,paid_amount,status', 'sessions:id,dental_patient_id,session_date,status'])
            ->orderByDesc('updated_at');

        if ($search = trim((string) $request->query('search', ''))) {
            $normPhone = preg_replace('/\D+/', '', $search);
            $query->where(function ($q) use ($search, $normPhone) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
                if ($normPhone !== '') {
                    $q->orWhere('phone', 'like', "%{$normPhone}%");
                }
            });
        }

        $patients = $query->limit(200)->get()->map(function (DentalPatient $p) {
            $totalCost = (float) $p->treatmentPlans->sum('total_cost');
            $paid = (float) $p->treatmentPlans->sum('paid_amount');
            $lastSession = $p->sessions->sortByDesc('session_date')->first();

            return [
                'id' => $p->id,
                'name' => $p->name,
                'phone' => $p->phone,
                'age' => $p->age,
                'gender' => $p->gender,
                'medical_alerts' => $p->medical_alerts ?? [],
                'plans_count' => $p->treatmentPlans->count(),
                'active_plans_count' => $p->treatmentPlans->where('status', 'active')->count(),
                'sessions_count' => $p->sessions->count(),
                'total_cost' => $totalCost,
                'paid_amount' => $paid,
                'balance_due' => max(0, $totalCost - $paid),
                'last_visit_date' => $lastSession?->session_date?->toDateString(),
            ];
        })->values();

        return response()->json([
            'patients' => $patients,
            'counts' => [
                'total_patients' => DentalPatient::where('company_id', $company->id)->count(),
                'active_plans' => DentalTreatmentPlan::where('company_id', $company->id)->where('status', 'active')->count(),
                'completed_sessions' => DentalSession::where('company_id', $company->id)->where('status', 'completed')->count(),
            ],
        ]);
    }

    public function storePatient(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $validated = $request->validate([
            'name' => 'required|string|min:2|max:150',
            'phone' => 'required|string|min:6|max:32',
            'gender' => 'nullable|in:male,female',
            'age' => 'nullable|integer|min:1|max:120',
            'medical_alerts' => 'nullable|array',
            'notes' => 'nullable|string|max:2000',
        ]);

        $phone = PhoneNormalizer::normalize($validated['phone'])
            ?? preg_replace('/\D+/', '', $validated['phone']);

        if (!$phone) {
            return response()->json(['message' => 'يرجى إدخال رقم هاتف صحيح.'], 422);
        }

        $patient = DentalPatient::updateOrCreate(
            ['company_id' => $company->id, 'phone' => $phone],
            [
                'name' => trim($validated['name']),
                'gender' => $validated['gender'] ?? null,
                'age' => $validated['age'] ?? null,
                'medical_alerts' => array_values(array_filter(array_map('trim', (array) ($validated['medical_alerts'] ?? [])))),
                'notes' => $validated['notes'] ?? null,
            ]
        );

        return response()->json([
            'message' => 'تم حفظ ملف المراجع بنجاح.',
            'patient' => $patient,
        ], 201);
    }

    public function showPatient(Request $request, int $id, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $patient = DentalPatient::where('company_id', $company->id)->find($id);
        if (!$patient) {
            return response()->json(['message' => 'ملف المراجع غير موجود.'], 404);
        }

        $plans = $patient->treatmentPlans()->with(['sessions.attachments'])->get()->map(function (DentalTreatmentPlan $plan) {
            return [
                'id' => $plan->id,
                'title' => $plan->title,
                'tooth_number' => $plan->tooth_number,
                'procedure_type' => $plan->procedure_type,
                'doctor_name' => $plan->doctor_name,
                'planned_sessions_count' => $plan->planned_sessions_count,
                'completed_sessions_count' => $plan->sessions->where('status', 'completed')->count(),
                'total_cost' => (float) $plan->total_cost,
                'paid_amount' => (float) $plan->paid_amount,
                'balance_due' => max(0, (float) $plan->total_cost - (float) $plan->paid_amount),
                'status' => $plan->status,
                'created_at' => $plan->created_at?->toDateString(),
                'sessions' => $plan->sessions->map(fn (DentalSession $s) => [
                    'id' => $s->id,
                    'session_number' => $s->session_number,
                    'title' => $s->title,
                    'doctor_name' => $s->doctor_name,
                    'session_date' => $s->session_date?->toDateString(),
                    'notes' => $s->notes,
                    'post_care_instructions' => $s->post_care_instructions,
                    'paid_in_session' => (float) $s->paid_in_session,
                    'status' => $s->status,
                    'next_session_date' => $s->next_session_date?->toDateString(),
                    'next_session_time' => $s->next_session_time,
                    'appointment_id' => $s->appointment_id,
                    'attachments' => $s->attachments->map(fn (DentalAttachment $a) => $this->formatAttachment($a))->values(),
                ])->values(),
            ];
        })->values();

        $allAttachments = $patient->attachments()->get()->map(fn (DentalAttachment $a) => $this->formatAttachment($a))->values();

        $appointments = Appointment::where('company_id', $company->id)
            ->where('customer_phone', $patient->phone)
            ->orderByDesc('appointment_date')
            ->limit(25)
            ->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'booking_code' => $a->booking_code,
                'doctor_name' => $a->doctor_name,
                'appointment_date' => $a->appointment_date?->toDateString(),
                'appointment_time' => $a->appointment_time,
                'status' => $a->status,
            ])->values();

        $totalCost = (float) $plans->sum('total_cost');
        $totalPaid = (float) $plans->sum('paid_amount');

        $doctors = collect($bookingService->getActiveDoctors($company))->pluck('name')->filter()->values();

        return response()->json([
            'patient' => $patient,
            'plans' => $plans,
            'attachments' => $allAttachments,
            'appointments' => $appointments,
            'doctors' => $doctors,
            'financial' => [
                'total_cost' => $totalCost,
                'paid_amount' => $totalPaid,
                'balance_due' => max(0, $totalCost - $totalPaid),
            ],
        ]);
    }

    public function updatePatient(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $patient = DentalPatient::where('company_id', $company->id)->find($id);
        if (!$patient) {
            return response()->json(['message' => 'ملف المراجع غير موجود.'], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|min:2|max:150',
            'gender' => 'nullable|in:male,female',
            'age' => 'nullable|integer|min:1|max:120',
            'medical_alerts' => 'nullable|array',
            'notes' => 'nullable|string|max:2000',
        ]);

        if (array_key_exists('medical_alerts', $validated)) {
            $validated['medical_alerts'] = array_values(array_filter(array_map('trim', (array) $validated['medical_alerts'])));
        }

        $patient->update($validated);

        return response()->json([
            'message' => 'تم تحديث بيانات المراجع بنجاح.',
            'patient' => $patient->fresh(),
        ]);
    }

    public function storePlan(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $patient = DentalPatient::where('company_id', $company->id)->find($id);
        if (!$patient) {
            return response()->json(['message' => 'ملف المراجع غير موجود.'], 404);
        }

        $validated = $request->validate([
            'title' => 'required|string|min:2|max:180',
            'tooth_number' => 'nullable|string|max:50',
            'procedure_type' => 'nullable|string|in:checkup,filling,root_canal,extraction,crown,implant,orthodontics,cleaning,other',
            'doctor_name' => 'nullable|string|max:120',
            'planned_sessions_count' => 'nullable|integer|min:1|max:30',
            'total_cost' => 'nullable|numeric|min:0',
            'paid_amount' => 'nullable|numeric|min:0',
        ]);

        $plan = DentalTreatmentPlan::create([
            'company_id' => $company->id,
            'dental_patient_id' => $patient->id,
            'title' => trim($validated['title']),
            'tooth_number' => $validated['tooth_number'] ?? null,
            'procedure_type' => $validated['procedure_type'] ?? 'other',
            'doctor_name' => $validated['doctor_name'] ?? null,
            'planned_sessions_count' => (int) ($validated['planned_sessions_count'] ?? 1),
            'total_cost' => (float) ($validated['total_cost'] ?? 0),
            'paid_amount' => (float) ($validated['paid_amount'] ?? 0),
            'status' => 'active',
        ]);

        return response()->json([
            'message' => 'تم فتح خطة العلاج بنجاح.',
            'plan' => $plan,
        ], 201);
    }

    public function storeSession(Request $request, int $planId, ChannelMessageService $channelMessageService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $plan = DentalTreatmentPlan::where('company_id', $company->id)->with('patient')->find($planId);
        if (!$plan) {
            return response()->json(['message' => 'خطة العلاج غير موجودة.'], 404);
        }

        $validated = $request->validate([
            'title' => 'required|string|min:2|max:180',
            'session_number' => 'nullable|integer|min:1|max:50',
            'doctor_name' => 'nullable|string|max:120',
            'session_date' => 'nullable|date',
            'notes' => 'nullable|string|max:3000',
            'post_care_instructions' => 'nullable|string|max:2000',
            'paid_in_session' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:scheduled,completed,missed',
            'next_session_date' => 'nullable|date',
            'next_session_time' => 'nullable|string|max:30',
            'mark_plan_completed' => 'nullable|boolean',
            'send_post_care_whatsapp' => 'nullable|boolean',
        ]);

        $nextNumber = (int) ($validated['session_number'] ?? ($plan->sessions()->count() + 1));
        $doctorName = $validated['doctor_name'] ?? $plan->doctor_name;
        $paidInSession = (float) ($validated['paid_in_session'] ?? 0);

        $appointmentId = null;
        if (!empty($validated['next_session_date'])) {
            $patient = $plan->patient;
            $conv = Conversation::firstOrCreate(
                ['company_id' => $company->id, 'customer_phone' => $patient->phone],
                [
                    'customer_name' => $patient->name,
                    'channel' => 'whatsapp',
                    'status' => 'active',
                    'last_message_at' => now(),
                ]
            );

            $apt = Appointment::create([
                'company_id' => $company->id,
                'conversation_id' => $conv->id,
                'booking_code' => 'APT-' . strtoupper(Str::random(6)),
                'channel' => 'whatsapp',
                'customer_phone' => $patient->phone,
                'customer_name' => $patient->name,
                'doctor_name' => $doctorName,
                'appointment_date' => Carbon::parse($validated['next_session_date'])->toDateString(),
                'appointment_time' => $validated['next_session_time'] ?? '10:00',
                'status' => 'approved',
                'approved_at' => now(),
                'form_data' => [
                    'source' => 'dental_next_session',
                    'plan_title' => $plan->title,
                ],
            ]);
            $appointmentId = $apt->id;
        }

        $session = DentalSession::create([
            'company_id' => $company->id,
            'dental_treatment_plan_id' => $plan->id,
            'dental_patient_id' => $plan->dental_patient_id,
            'appointment_id' => $appointmentId,
            'session_number' => $nextNumber,
            'title' => trim($validated['title']),
            'doctor_name' => $doctorName,
            'session_date' => !empty($validated['session_date']) ? Carbon::parse($validated['session_date'])->toDateString() : now()->toDateString(),
            'notes' => $validated['notes'] ?? null,
            'post_care_instructions' => $validated['post_care_instructions'] ?? null,
            'paid_in_session' => $paidInSession,
            'status' => $validated['status'] ?? 'completed',
            'next_session_date' => !empty($validated['next_session_date']) ? Carbon::parse($validated['next_session_date'])->toDateString() : null,
            'next_session_time' => $validated['next_session_time'] ?? null,
        ]);

        // Recalculate plan paid amount & completion status
        $sessionsPaid = (float) $plan->sessions()->sum('paid_in_session');
        $completedCount = $plan->sessions()->where('status', 'completed')->count();
        $planUpdates = [
            'paid_amount' => max((float) $plan->paid_amount, $sessionsPaid),
        ];
        if (!empty($validated['mark_plan_completed']) || ($completedCount >= $plan->planned_sessions_count && empty($validated['next_session_date']))) {
            $planUpdates['status'] = 'completed';
        }
        $plan->update($planUpdates);

        if (!empty($validated['send_post_care_whatsapp']) && !empty($validated['post_care_instructions'])) {
            $msg = "🦷 تعليمات العناية بعد جلستك في {$company->name}:\n"
                . trim($validated['post_care_instructions']);
            if (!empty($validated['next_session_date'])) {
                $msg .= "\n\n📅 موعد جلستك القادمة: {$validated['next_session_date']}"
                    . (!empty($validated['next_session_time']) ? " الساعة {$validated['next_session_time']}" : '');
            }
            $channelMessageService->sendToCustomer(
                $company,
                $plan->patient->phone,
                $msg,
                'whatsapp'
            );
        }

        return response()->json([
            'message' => 'تم تسجيل الجلسة بنجاح.',
            'session' => $session,
            'appointment_id' => $appointmentId,
        ], 201);
    }

    public function uploadAttachment(Request $request, int $sessionId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $session = DentalSession::where('company_id', $company->id)->find($sessionId);
        if (!$session) {
            return response()->json(['message' => 'الجلسة غير موجودة.'], 404);
        }

        $validated = $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'title' => 'nullable|string|max:180',
            'category' => 'nullable|in:xray,photo_before,photo_after,scan,report,other',
        ]);

        $file = $request->file('file');
        $path = $file->store("dental_attachments/{$company->id}", 'public');

        $attachment = DentalAttachment::create([
            'company_id' => $company->id,
            'dental_patient_id' => $session->dental_patient_id,
            'dental_session_id' => $session->id,
            'title' => trim((string) ($validated['title'] ?? $file->getClientOriginalName())),
            'category' => $validated['category'] ?? 'xray',
            'file_path' => $path,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
        ]);

        return response()->json([
            'message' => 'تم رفع المرفق الطبي بنجاح.',
            'attachment' => $this->formatAttachment($attachment),
        ], 201);
    }

    public function deleteAttachment(Request $request, int $attachmentId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب.'], 404);
        }

        $attachment = DentalAttachment::where('company_id', $company->id)->find($attachmentId);
        if (!$attachment) {
            return response()->json(['message' => 'المرفق غير موجود.'], 404);
        }

        if ($attachment->file_path && Storage::disk('public')->exists($attachment->file_path)) {
            Storage::disk('public')->delete($attachment->file_path);
        }
        $attachment->delete();

        return response()->json(['message' => 'تم حذف المرفق بنجاح.']);
    }

    protected function formatAttachment(DentalAttachment $a): array
    {
        return [
            'id' => $a->id,
            'dental_session_id' => $a->dental_session_id,
            'title' => $a->title,
            'category' => $a->category,
            'mime_type' => $a->mime_type,
            'file_size' => $a->file_size,
            'url' => Storage::disk('public')->url($a->file_path),
            'created_at' => $a->created_at?->toDateString(),
        ];
    }
}
