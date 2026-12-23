<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Company;
use App\Models\DoctorAbsence;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Support\BookingSettings;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class DoctorPortalController extends Controller
{
    /**
     * Hydrate schedule.doctors with linked doctor login metadata (email + has_account).
     * Never exposes password hashes.
     */
    public static function hydrateDoctorAccounts(Company $company, array $schedule): array
    {
        if (empty($schedule['doctors']) || !is_array($schedule['doctors'])) {
            return $schedule;
        }

        $doctorUsers = User::where('company_id', $company->id)
            ->where('role', 'doctor')
            ->whereNotNull('doctor_id')
            ->get()
            ->keyBy('doctor_id');

        foreach ($schedule['doctors'] as &$doc) {
            $docId = (string) ($doc['id'] ?? '');
            /** @var User|null $u */
            $u = $docId !== '' ? $doctorUsers->get($docId) : null;
            $doc['has_account'] = $u !== null;
            $doc['account_email'] = $u?->email ?? '';
            $doc['account_status'] = $u?->status ?? 'inactive';
        }
        unset($doc);

        return $schedule;
    }

    /**
     * Sync doctor email/password accounts submitted alongside schedule.doctors in BookingSettings / ClinicDoctors.
     *
     * @throws ValidationException
     */
    public static function syncDoctorAccountsFromSchedule(
        Company $company,
        array $rawDoctors,
        array $sanitizedDoctors
    ): void {
        foreach ($sanitizedDoctors as $idx => $sDoc) {
            $raw = $rawDoctors[$idx] ?? null;
            if (!is_array($raw)) {
                continue;
            }

            $email = strtolower(trim((string) ($raw['account_email'] ?? '')));
            $password = trim((string) ($raw['account_password'] ?? ''));

            if ($email === '' && $password === '') {
                // Keep existing user name/status synced if an account already exists
                $existing = User::where('company_id', $company->id)
                    ->where('role', 'doctor')
                    ->where('doctor_id', $sDoc['id'])
                    ->first();
                if ($existing) {
                    $existing->update([
                        'name' => $sDoc['name'],
                        'status' => !empty($sDoc['active']) ? 'active' : 'inactive',
                    ]);
                }
                continue;
            }

            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    "schedule.doctors.{$idx}.account_email" => [
                        "البريد الإلكتروني للطبيب «{$sDoc['name']}» غير صالح.",
                    ],
                ]);
            }

            $existing = User::where('company_id', $company->id)
                ->where('role', 'doctor')
                ->where('doctor_id', $sDoc['id'])
                ->first();

            $duplicate = User::where('email', $email)
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages([
                    "schedule.doctors.{$idx}.account_email" => [
                        "البريد الإلكتروني «{$email}» مستخدم بالفعل لحساب آخر في النظام.",
                    ],
                ]);
            }

            if (!$existing) {
                if (strlen($password) < 6) {
                    throw ValidationException::withMessages([
                        "schedule.doctors.{$idx}.account_password" => [
                            "يرجى إدخال كلمة مرور (6 أحرف على الأقل) لإنشاء حساب للطبيب «{$sDoc['name']}».",
                        ],
                    ]);
                }

                User::create([
                    'company_id' => $company->id,
                    'doctor_id' => $sDoc['id'],
                    'name' => $sDoc['name'],
                    'email' => $email,
                    'password' => Hash::make($password),
                    'role' => 'doctor',
                    'status' => !empty($sDoc['active']) ? 'active' : 'inactive',
                ]);
            } else {
                $updates = [
                    'name' => $sDoc['name'],
                    'email' => $email,
                    'status' => !empty($sDoc['active']) ? 'active' : 'inactive',
                ];
                if ($password !== '') {
                    if (strlen($password) < 6) {
                        throw ValidationException::withMessages([
                            "schedule.doctors.{$idx}.account_password" => [
                                "كلمة المرور للطبيب «{$sDoc['name']}» يجب أن تكون 6 أحرف على الأقل.",
                            ],
                        ]);
                    }
                    $updates['password'] = Hash::make($password);
                }
                $existing->update($updates);
            }
        }
    }

    /**
     * Resolve the logged-in doctor user, their company, and their profile from BookingSettings.
     *
     * @return array{user: User, company: Company, doctor: array, schedule: array}|JsonResponse
     */
    protected function resolveDoctorContext(Request $request): array|JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->isDoctor() || !$user->company_id || empty($user->doctor_id)) {
            return response()->json(['message' => 'هذه الصفحة مخصصة لحسابات الأطباء فقط.'], 403);
        }

        $company = Company::find($user->company_id);
        if (!$company || !$company->isSubscriptionActive()) {
            return response()->json(['message' => 'حساب المنشأة غير نشط حالياً.'], 403);
        }

        $cfg = BookingSettings::forCompany($company);
        $schedule = $cfg['schedule'] ?? [];
        $doctor = null;
        foreach ((array) ($schedule['doctors'] ?? []) as $d) {
            if ((string) ($d['id'] ?? '') === (string) $user->doctor_id) {
                $doctor = $d;
                break;
            }
        }

        if (!$doctor) {
            return response()->json([
                'message' => 'لم يتم العثور على ملف الطبيب في جدول أطباء المنشأة. يرجى مراجعة مدير المستشفى.',
            ], 404);
        }

        return [
            'user' => $user,
            'company' => $company,
            'doctor' => $doctor,
            'schedule' => $schedule,
        ];
    }

    protected function resolveAdminCompany(Request $request): ?Company
    {
        $user = $request->user();
        if (!$user || $user->isDoctor()) {
            return null;
        }
        if ($user->isSuperAdmin()) {
            $requestedId = $request->header('X-Company-Id') ?: $request->query('company_id');
            if ($requestedId) {
                return Company::find((int) $requestedId);
            }
            return $user->company_id ? Company::find($user->company_id) : Company::first();
        }
        return $user->company_id ? Company::find($user->company_id) : null;
    }

    /**
     * Build today's shift cards + live cutoff deadlines for a specific doctor.
     */
    protected function buildTodayShifts(
        Company $company,
        array $doctor,
        array $schedule,
        AppointmentBookingService $bookingService
    ): array {
        $tz = $bookingService->getCompanyTimezone($company);
        $now = Carbon::now($tz);
        $todayStr = $now->toDateString();
        $dayKey = strtolower($now->format('D'));
        $shiftsCfg = $schedule['shifts'] ?? [];
        $defaultCutoffHours = (float) ($schedule['absence_cutoff_hours'] ?? 3.0);
        $docCutoffHours = isset($doctor['absence_cutoff_hours']) && is_numeric($doctor['absence_cutoff_hours'])
            ? (float) $doctor['absence_cutoff_hours']
            : $defaultCutoffHours;

        $todayAbsences = DoctorAbsence::where('company_id', $company->id)
            ->where('doctor_id', (string) $doctor['id'])
            ->whereDate('absence_date', $todayStr)
            ->whereIn('status', DoctorAbsence::ACTIVE_STATUSES)
            ->get()
            ->keyBy('shift');

        $docDaySlots = $doctor['slots'][$dayKey] ?? [];
        $cards = [];

        foreach (['morning', 'evening'] as $shiftKey) {
            $slotEntry = $docDaySlots[$shiftKey] ?? null;
            if (empty($slotEntry['enabled'])) {
                continue;
            }

            $startTime = !empty($slotEntry['start_time'])
                ? (string) $slotEntry['start_time']
                : (string) ($shiftsCfg[$shiftKey]['default_time'] ?? ($shiftKey === 'morning' ? '08:00' : '16:00'));
            $endTime = !empty($slotEntry['end_time'])
                ? (string) $slotEntry['end_time']
                : (string) ($shiftsCfg[$shiftKey]['end_time'] ?? ($shiftKey === 'morning' ? '12:00' : '20:00'));
            $shiftLabel = (string) ($shiftsCfg[$shiftKey]['label'] ?? ($shiftKey === 'morning' ? 'الفترة الصباحية' : 'الفترة المسائية'));

            $startAt = Carbon::parse("{$todayStr} {$startTime}", $tz);
            $cutoffMinutes = (int) round($docCutoffHours * 60);
            $cutoffAt = $startAt->copy()->subMinutes($cutoffMinutes);
            $secondsUntilCutoff = (int) $now->diffInSeconds($cutoffAt, false);
            $isBeforeCutoff = $now->lt($cutoffAt);

            /** @var DoctorAbsence|null $absence */
            $absence = $todayAbsences->get($shiftKey);

            $affectedCount = Appointment::where('company_id', $company->id)
                ->whereDate('appointment_date', $todayStr)
                ->where('doctor_name', (string) $doctor['name'])
                ->where('shift', $shiftKey)
                ->whereIn('status', Appointment::ACTIVE_STATUSES)
                ->count();

            $cards[] = [
                'shift' => $shiftKey,
                'shift_label' => $shiftLabel,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'cutoff_hours' => $docCutoffHours,
                'start_at_iso' => $startAt->toIso8601String(),
                'cutoff_at_iso' => $cutoffAt->toIso8601String(),
                'cutoff_time_formatted' => $cutoffAt->format('H:i'),
                'is_before_cutoff' => $isBeforeCutoff,
                'seconds_until_cutoff' => max(0, $secondsUntilCutoff),
                'can_submit_absence' => $isBeforeCutoff && $absence === null,
                'affected_appointments_count' => $affectedCount,
                'absence' => $absence ? [
                    'id' => $absence->id,
                    'reason' => $absence->reason,
                    'status' => $absence->status,
                    'status_label' => $absence->statusLabelArabic(),
                    'submitted_at' => $absence->submitted_at?->copy()->setTimezone($tz)->format('Y-m-d H:i'),
                    'acknowledged_at' => $absence->acknowledged_at?->copy()->setTimezone($tz)->format('Y-m-d H:i'),
                ] : null,
            ];
        }

        return [
            'timezone' => $tz,
            'now_iso' => $now->toIso8601String(),
            'today_date' => $todayStr,
            'today_arabic_day' => $bookingService->arabicDayName($now),
            'cutoff_hours' => $docCutoffHours,
            'shifts' => $cards,
        ];
    }

    /**
     * GET /api/doctor/dashboard
     */
    public function dashboard(Request $request, AppointmentBookingService $bookingService): JsonResponse
    {
        $ctx = $this->resolveDoctorContext($request);
        if ($ctx instanceof JsonResponse) {
            return $ctx;
        }

        /** @var Company $company */
        $company = $ctx['company'];
        $doctor = $ctx['doctor'];
        $schedule = $ctx['schedule'];

        $todayInfo = $this->buildTodayShifts($company, $doctor, $schedule, $bookingService);
        $tz = $todayInfo['timezone'];

        $history = DoctorAbsence::where('company_id', $company->id)
            ->where('doctor_id', (string) $doctor['id'])
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (DoctorAbsence $a) => [
                'id' => $a->id,
                'absence_date' => $a->absence_date?->format('Y-m-d'),
                'shift' => $a->shift,
                'shift_label' => $a->shift_label ?: ($a->shift === 'evening' ? 'الفترة المسائية' : 'الفترة الصباحية'),
                'shift_start_time' => $a->shift_start_time,
                'reason' => $a->reason,
                'affected_appointments_count' => $a->affected_appointments_count,
                'status' => $a->status,
                'status_label' => $a->statusLabelArabic(),
                'submitted_at' => $a->submitted_at?->copy()->setTimezone($tz)->format('Y-m-d H:i'),
                'cancelled_at' => $a->cancelled_at?->copy()->setTimezone($tz)->format('Y-m-d H:i'),
            ])
            ->values();

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
            ],
            'doctor' => [
                'id' => $doctor['id'],
                'name' => $doctor['name'],
                'specialty' => $doctor['specialty'] ?? '',
                'active' => (bool) ($doctor['active'] ?? true),
            ],
            ...$todayInfo,
            'history' => $history,
        ]);
    }

    /**
     * POST /api/doctor/absences
     */
    public function submitAbsence(Request $request, AppointmentBookingService $bookingService): JsonResponse
    {
        $ctx = $this->resolveDoctorContext($request);
        if ($ctx instanceof JsonResponse) {
            return $ctx;
        }

        $validated = $request->validate([
            'shift' => 'required|in:morning,evening',
            'reason' => 'required|string|min:3|max:1000',
        ], [
            'reason.required' => 'يرجى كتابة سبب الاعتذار.',
            'reason.min' => 'يرجى توضيح سبب الاعتذار بشكل مختصر (3 أحرف على الأقل).',
        ]);

        /** @var User $user */
        $user = $ctx['user'];
        /** @var Company $company */
        $company = $ctx['company'];
        $doctor = $ctx['doctor'];
        $schedule = $ctx['schedule'];

        $todayInfo = $this->buildTodayShifts($company, $doctor, $schedule, $bookingService);
        $shiftCard = collect($todayInfo['shifts'])->firstWhere('shift', $validated['shift']);

        if (!$shiftCard) {
            return response()->json([
                'message' => 'لا توجد مناوبة مجدولة لك في هذه الفترة اليوم.',
            ], 422);
        }

        if ($shiftCard['absence'] !== null) {
            return response()->json([
                'message' => 'تم تسجيل اعتذارك مسبقاً لهذه الفترة اليوم. في حال رغبتك بالإلغاء يرجى التواصل مع مدير المستشفى.',
            ], 422);
        }

        // Strict server-side cutoff check (prevents bypassing hidden frontend button)
        if (!$shiftCard['is_before_cutoff']) {
            return response()->json([
                'message' => "انتهى الوقت المسموح لتقديم الاعتذار عن {$shiftCard['shift_label']} (كان آخر موعد {$shiftCard['cutoff_time_formatted']}). يرجى التواصل مع إدارة المستشفى مباشرة.",
            ], 422);
        }

        $cleanReason = trim($validated['reason']);
        $absence = DoctorAbsence::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'doctor_id' => (string) $doctor['id'],
            'doctor_name' => (string) $doctor['name'],
            'absence_date' => $todayInfo['today_date'],
            'shift' => $validated['shift'],
            'shift_label' => $shiftCard['shift_label'],
            'shift_start_time' => $shiftCard['start_time'],
            'reason' => $cleanReason,
            'affected_appointments_count' => (int) $shiftCard['affected_appointments_count'],
            'status' => 'active',
            'submitted_at' => Carbon::now(),
        ]);

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => "اعتذار طبيب عن الحضور: {$doctor['name']}",
            'message' => "اعتذر د. {$doctor['name']} عن {$shiftCard['shift_label']} اليوم ({$todayInfo['today_date']}) — السبب: {$cleanReason} | عدد المراجعين المسجلين: {$absence->affected_appointments_count}.",
            'type' => 'warning',
        ]);

        return response()->json([
            'message' => 'تم إرسال اعتذارك إلى إدارة المستشفى بنجاح، وتم إيقاف الحجوزات الجديدة لهذه الفترة تلقائياً.',
            'absence' => $absence,
        ], 201);
    }

    /**
     * GET /api/company/doctor-absences (Hospital Admin)
     */
    public function adminIndex(Request $request, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveAdminCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح لك بالوصول إلى هذه الصفحة.'], 403);
        }

        $tz = $bookingService->getCompanyTimezone($company);
        $statusFilter = trim((string) $request->query('status', 'all'));
        $dateFilter = trim((string) $request->query('date', ''));

        $all = DoctorAbsence::where('company_id', $company->id)->latest('id')->get();
        $counts = [
            'all' => $all->count(),
            'active' => $all->where('status', 'active')->count(),
            'acknowledged' => $all->where('status', 'acknowledged')->count(),
            'cancelled' => $all->where('status', 'cancelled')->count(),
            'today_active' => $all->filter(fn (DoctorAbsence $a) => $a->isActive() && $a->absence_date?->format('Y-m-d') === Carbon::now($tz)->toDateString())->count(),
        ];

        $query = DoctorAbsence::where('company_id', $company->id)
            ->with('cancelledByUser:id,name')
            ->latest('id');

        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }
        if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
            $query->whereDate('absence_date', $dateFilter);
        }

        $absences = $query->limit(100)->get()->map(function (DoctorAbsence $a) use ($company, $tz) {
            $dateStr = $a->absence_date?->format('Y-m-d') ?? '';
            $affected = Appointment::where('company_id', $company->id)
                ->whereDate('appointment_date', $dateStr)
                ->where('doctor_name', $a->doctor_name)
                ->where('shift', $a->shift)
                ->whereIn('status', Appointment::ACTIVE_STATUSES)
                ->orderBy('queue_number')
                ->get(['id', 'booking_code', 'customer_name', 'customer_phone', 'queue_number', 'status', 'channel']);

            return [
                'id' => $a->id,
                'doctor_id' => $a->doctor_id,
                'doctor_name' => $a->doctor_name,
                'absence_date' => $dateStr,
                'shift' => $a->shift,
                'shift_label' => $a->shift_label ?: ($a->shift === 'evening' ? 'الفترة المسائية' : 'الفترة الصباحية'),
                'shift_start_time' => $a->shift_start_time,
                'reason' => $a->reason,
                'status' => $a->status,
                'status_label' => $a->statusLabelArabic(),
                'submitted_at' => $a->submitted_at?->copy()->setTimezone($tz)->format('Y-m-d H:i'),
                'acknowledged_at' => $a->acknowledged_at?->copy()->setTimezone($tz)->format('Y-m-d H:i'),
                'cancelled_at' => $a->cancelled_at?->copy()->setTimezone($tz)->format('Y-m-d H:i'),
                'cancelled_by_name' => $a->cancelledByUser?->name,
                'patients_notified_at' => $a->patients_notified_at?->copy()->setTimezone($tz)->format('Y-m-d H:i'),
                'affected_appointments_count' => $affected->count(),
                'affected_appointments' => $affected->map(fn (Appointment $ap) => [
                    'id' => $ap->id,
                    'booking_code' => $ap->booking_code,
                    'customer_name' => $ap->customer_name,
                    'customer_phone' => $ap->customer_phone,
                    'queue_number' => $ap->queue_number,
                    'status' => $ap->status,
                    'channel' => $ap->channel,
                ])->values(),
            ];
        })->values();

        return response()->json([
            'absences' => $absences,
            'counts' => $counts,
        ]);
    }

    /**
     * POST /api/company/doctor-absences/{id}/acknowledge (Hospital Admin)
     */
    public function adminAcknowledge(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveAdminCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح لك بهذا الإجراء.'], 403);
        }

        $absence = DoctorAbsence::where('company_id', $company->id)->findOrFail($id);
        if ($absence->status === 'cancelled') {
            return response()->json(['message' => 'هذا الاعتذار ملغي بالفعل.'], 422);
        }

        $absence->update([
            'status' => 'acknowledged',
            'acknowledged_at' => Carbon::now(),
        ]);

        return response()->json([
            'message' => 'تم تأكيد الاطلاع على اعتذار الطبيب.',
            'absence' => $absence->fresh(),
        ]);
    }

    /**
     * POST /api/company/doctor-absences/{id}/cancel (Hospital Admin ONLY)
     */
    public function adminCancel(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveAdminCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح لك بهذا الإجراء.'], 403);
        }

        $absence = DoctorAbsence::where('company_id', $company->id)->findOrFail($id);
        if ($absence->status === 'cancelled') {
            return response()->json(['message' => 'الاعتذار ملغي مسبقاً.']);
        }

        $absence->update([
            'status' => 'cancelled',
            'cancelled_at' => Carbon::now(),
            'cancelled_by' => $request->user()?->id,
        ]);

        return response()->json([
            'message' => "تم إلغاء اعتذار د. {$absence->doctor_name} وإعادة فتح الحجوزات لهذه الفترة بنجاح.",
            'absence' => $absence->fresh(),
        ]);
    }

    /**
     * POST /api/company/doctors/{doctorId}/account (Hospital Admin)
     * Dedicated endpoint to create or update a doctor's email/password login account.
     */
    public function upsertDoctorAccount(Request $request, string $doctorId): JsonResponse
    {
        $company = $this->resolveAdminCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح لك بهذا الإجراء.'], 403);
        }

        $cfg = BookingSettings::forCompany($company);
        $doctor = collect($cfg['schedule']['doctors'] ?? [])->firstWhere('id', $doctorId);
        if (!$doctor) {
            return response()->json(['message' => 'لم يتم العثور على هذا الطبيب في جدول العيادة.'], 404);
        }

        $existing = User::where('company_id', $company->id)
            ->where('role', 'doctor')
            ->where('doctor_id', $doctorId)
            ->first();

        $validated = $request->validate([
            'email' => 'required|email|max:180',
            'password' => $existing ? 'nullable|string|min:6|max:100' : 'required|string|min:6|max:100',
        ], [
            'email.required' => 'يرجى إدخال البريد الإلكتروني للطبيب.',
            'email.email' => 'يرجى إدخال بريد إلكتروني صحيح.',
            'password.required' => 'يرجى إدخال كلمة مرور (6 أحرف على الأقل) لحساب الطبيب.',
            'password.min' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل.',
        ]);

        $email = strtolower(trim($validated['email']));
        $dup = User::where('email', $email)
            ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
            ->exists();
        if ($dup) {
            return response()->json(['message' => 'هذا البريد الإلكتروني مستخدم بالفعل لحساب آخر.'], 422);
        }

        if ($existing) {
            $updates = [
                'name' => $doctor['name'],
                'email' => $email,
                'status' => !empty($doctor['active']) ? 'active' : 'inactive',
            ];
            if (!empty($validated['password'])) {
                $updates['password'] = Hash::make($validated['password']);
            }
            $existing->update($updates);
            $user = $existing->fresh();
        } else {
            $user = User::create([
                'company_id' => $company->id,
                'doctor_id' => $doctorId,
                'name' => $doctor['name'],
                'email' => $email,
                'password' => Hash::make($validated['password']),
                'role' => 'doctor',
                'status' => !empty($doctor['active']) ? 'active' : 'inactive',
            ]);
        }

        return response()->json([
            'message' => "تم حفظ بيانات دخول د. {$doctor['name']} بنجاح!",
            'account' => [
                'doctor_id' => $user->doctor_id,
                'email' => $user->email,
                'status' => $user->status,
            ],
        ]);
    }
}
