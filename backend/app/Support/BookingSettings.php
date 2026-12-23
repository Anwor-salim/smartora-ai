<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Str;

class BookingSettings
{
    public static function defaultFields(): array
    {
        return [
            [
                'key' => 'customer_name',
                'label' => 'الاسم',
                'type' => 'name',
                'required' => true,
                'prompt' => '',
            ],
            [
                'key' => 'appointment_date',
                'label' => 'التاريخ',
                'type' => 'date',
                'required' => true,
                'prompt' => 'مثال: غداً أو 2026-12-01',
            ],
            [
                'key' => 'appointment_time',
                'label' => 'الوقت',
                'type' => 'time',
                'required' => true,
                'prompt' => 'مثال: 5 مساءً',
            ],
        ];
    }

    public static function suggestedPresets(): array
    {
        return [
            [
                'key' => 'customer_name',
                'label' => 'الاسم الكامل',
                'type' => 'name',
                'required' => true,
                'prompt' => 'مثال: أحمد محمد',
            ],
            [
                'key' => 'phone',
                'label' => 'رقم الجوال',
                'type' => 'phone',
                'required' => true,
                'prompt' => 'مثال: 771234567',
            ],
            [
                'key' => 'appointment_date',
                'label' => 'تاريخ الموعد',
                'type' => 'date',
                'required' => true,
                'prompt' => 'مثال: غداً أو يوم الخميس',
            ],
            [
                'key' => 'appointment_time',
                'label' => 'الوقت المفضل',
                'type' => 'time',
                'required' => true,
                'prompt' => 'مثال: 4:30 عصراً',
            ],
            [
                'key' => 'service_type',
                'label' => 'نوع الخدمة / القسم',
                'type' => 'text',
                'required' => true,
                'prompt' => 'مثال: كشف أسنان / صيانة / استشارة',
            ],
            [
                'key' => 'branch',
                'label' => 'الفرع',
                'type' => 'text',
                'required' => false,
                'prompt' => 'مثال: فرع المكلا / الفرع الرئيسي',
            ],
            [
                'key' => 'age',
                'label' => 'العمر',
                'type' => 'text',
                'required' => false,
                'prompt' => 'اختياري',
            ],
            [
                'key' => 'notes',
                'label' => 'ملاحظات إضافية',
                'type' => 'text',
                'required' => false,
                'prompt' => 'أي تفاصيل تود إضافتها',
            ],
        ];
    }

    public static function depositTypes(): array
    {
        return [
            [
                'key' => 'receipt_image',
                'label' => 'إرفاق صورة إيصال الحجز / التحويل',
                'desc' => 'يطلب البوت صورة الإيصال إلزامياً وتظهر للأدمن عند مراجعة الطلب',
            ],
            [
                'key' => 'transfer_reference',
                'label' => 'رقم الحوالة / المرجع البنكي',
                'desc' => 'يطلب البوت رقم الحوالة البنكية واسم المحوّل للمراجعة',
            ],
            [
                'key' => 'receipt_or_reference',
                'label' => 'صورة إيصال أو رقم حوالة',
                'desc' => 'يقبل البوت إرفاق صورة الإيصال أو كتابة رقم الحوالة',
            ],
        ];
    }

    public static function inferFieldType(string $label): string
    {
        $norm = mb_strtolower(trim($label));

        if (preg_match('/(اسم|الاسم|مريض|عميل|زائر|name)/u', $norm)) {
            return 'name';
        }
        if (preg_match('/(تاريخ|التاريخ|يوم|اليوم|date|day)/u', $norm)) {
            return 'date';
        }
        if (preg_match('/(وقت|الوقت|ساعه|الساعة|موعد|فتره|time|hour)/u', $norm)) {
            return 'time';
        }
        if (preg_match('/(جوال|هاتف|تلفون|موبايل|واتساب|رقم التواصل|phone|mobile)/u', $norm)) {
            return 'phone';
        }

        return 'text';
    }

    public static function sanitizeFields(array $rawFields): array
    {
        $clean = [];
        $usedKeys = [];
        $allowedTypes = ['name', 'date', 'time', 'phone', 'text'];

        foreach ($rawFields as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $rawKey = trim((string) ($item['key'] ?? ''));
            $baseKey = $rawKey !== '' ? Str::slug($rawKey, '_') : Str::slug($label, '_');
            if ($baseKey === '') {
                $baseKey = 'field_' . ($index + 1);
            }

            $key = $baseKey;
            $suffix = 2;
            while (in_array($key, $usedKeys, true)) {
                $key = $baseKey . '_' . $suffix;
                $suffix++;
            }
            $usedKeys[] = $key;

            $type = trim((string) ($item['type'] ?? ''));
            if (!in_array($type, $allowedTypes, true)) {
                $type = self::inferFieldType($label);
            }

            $clean[] = [
                'key' => $key,
                'label' => mb_substr($label, 0, 100),
                'type' => $type,
                'required' => array_key_exists('required', $item) ? (bool) $item['required'] : true,
                'prompt' => mb_substr(trim((string) ($item['prompt'] ?? '')), 0, 250),
            ];

            if (count($clean) >= 12) {
                break;
            }
        }

        return !empty($clean) ? $clean : self::defaultFields();
    }

    public static function sanitizeDeposit(array $raw): array
    {
        $allowedTypes = ['receipt_image', 'transfer_reference', 'receipt_or_reference'];
        $type = trim((string) ($raw['type'] ?? 'receipt_image'));
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'receipt_image';
        }

        $amount = $raw['amount'] ?? null;
        $numericAmount = ($amount !== null && $amount !== '' && is_numeric($amount) && (float) $amount > 0)
            ? round((float) $amount, 2)
            : null;

        $currency = trim((string) ($raw['currency'] ?? 'ر.س'));
        if ($currency === '') {
            $currency = 'ر.س';
        }

        return [
            'enabled' => (bool) ($raw['enabled'] ?? false),
            'type' => $type,
            'amount' => $numericAmount,
            'currency' => mb_substr($currency, 0, 20),
            'instructions' => mb_substr(trim((string) ($raw['instructions'] ?? '')), 0, 1500),
            'prompt' => mb_substr(trim((string) ($raw['prompt'] ?? '')), 0, 1000),
        ];
    }

    public static function forCompany(Company $company): array
    {
        $settings = is_array($company->settings) ? $company->settings : [];
        $rawFields = $settings['booking_fields'] ?? null;
        $isCustomized = is_array($rawFields) && !empty($rawFields);

        if ($isCustomized) {
            $fields = self::sanitizeFields($rawFields);
        } else {
            $legacyCustom = $settings['booking_custom_fields'] ?? null;
            if (is_string($legacyCustom) && trim($legacyCustom) !== '') {
                $labels = array_values(array_filter(array_map('trim', preg_split('/[,،\n]+/u', $legacyCustom) ?: [])));
            } elseif (is_array($legacyCustom) && !empty($legacyCustom)) {
                $labels = array_values(array_filter(array_map('trim', $legacyCustom)));
            } else {
                $labels = [];
            }

            if (!empty($labels)) {
                $fields = self::sanitizeFields(array_map(fn (string $lbl) => [
                    'label' => $lbl,
                    'type' => self::inferFieldType($lbl),
                    'required' => true,
                    'prompt' => '',
                ], $labels));
            } else {
                $fields = self::defaultFields();
            }
        }

        $mode = (string) ($settings['booking_collection_mode'] ?? 'all_at_once');
        if (!in_array($mode, ['all_at_once', 'step_by_step'], true)) {
            $mode = 'all_at_once';
        }

        $rawDeposit = is_array($settings['booking_deposit'] ?? null) ? $settings['booking_deposit'] : [];

        return [
            'fields' => $fields,
            'collection_mode' => $mode,
            'welcome_message' => trim((string) ($settings['booking_welcome_message'] ?? '')),
            'deposit' => self::sanitizeDeposit($rawDeposit),
            'horizon' => self::sanitizeHorizon(is_array($settings['booking_horizon'] ?? null) ? $settings['booking_horizon'] : []),
            'registration_window' => self::sanitizeRegistrationWindow(is_array($settings['booking_registration_window'] ?? null) ? $settings['booking_registration_window'] : []),
            'schedule' => self::sanitizeSchedule(is_array($settings['booking_schedule'] ?? null) ? $settings['booking_schedule'] : []),
            'is_customized' => $isCustomized,
            'presets' => self::suggestedPresets(),
            'deposit_types' => self::depositTypes(),
        ];
    }

    public static function dayLabelsArabic(): array
    {
        return [
            'sat' => 'السبت',
            'sun' => 'الأحد',
            'mon' => 'الاثنين',
            'tue' => 'الثلاثاء',
            'wed' => 'الأربعاء',
            'thu' => 'الخميس',
            'fri' => 'الجمعة',
        ];
    }

    public static function shiftLabelsArabic(): array
    {
        return [
            'morning' => 'الفترة الصباحية',
            'evening' => 'الفترة المسائية',
        ];
    }

    public static function sanitizeHorizon(?array $raw): array
    {
        $raw = $raw ?? [];
        $mode = (string) ($raw['mode'] ?? 'unlimited');
        if (!in_array($mode, ['unlimited', 'current_week_sat_thu', 'rolling_days'], true)) {
            $mode = 'unlimited';
        }

        $maxDays = (int) ($raw['max_days'] ?? 7);
        if ($maxDays < 1) {
            $maxDays = 1;
        } elseif ($maxDays > 90) {
            $maxDays = 90;
        }

        return [
            'mode' => $mode,
            'max_days' => $maxDays,
        ];
    }

    public static function sanitizeRegistrationWindow(?array $raw): array
    {
        $raw = $raw ?? [];
        $validDays = array_keys(self::dayLabelsArabic());
        $days = array_values(array_unique(array_filter(
            array_map(fn ($d) => strtolower(trim((string) $d)), (array) ($raw['days'] ?? ['sat'])),
            fn ($d) => in_array($d, $validDays, true)
        )));
        if (empty($days)) {
            $days = ['sat'];
        }

        $startTime = self::sanitizeTimeString((string) ($raw['start_time'] ?? '09:00'), '09:00');
        $endTime = self::sanitizeTimeString((string) ($raw['end_time'] ?? '12:00'), '12:00');

        $tz = trim((string) ($raw['timezone'] ?? 'Asia/Aden'));
        if ($tz === '' || !in_array($tz, timezone_identifiers_list(), true)) {
            $tz = 'Asia/Aden';
        }

        $override = (string) ($raw['manual_override'] ?? 'auto');
        if (!in_array($override, ['auto', 'force_open', 'force_closed'], true)) {
            $override = 'auto';
        }

        $defaultClosed = "عذراً، التسجيل في العيادات مغلق حالياً.\nيُفتح التسجيل أسبوعياً يوم السبت من الساعة 9:00 صباحاً حتى 12:00 ظهراً لحجز مواعيد الأسبوع الحالي فقط.";
        $closedMsg = mb_substr(trim((string) ($raw['closed_message'] ?? '')), 0, 1000);

        return [
            'enabled' => (bool) ($raw['enabled'] ?? false),
            'days' => $days,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'timezone' => $tz,
            'manual_override' => $override,
            'closed_message' => $closedMsg !== '' ? $closedMsg : $defaultClosed,
        ];
    }

    public static function sanitizeDoctorRegistrationWindow(?array $raw, string $defaultTz = 'Asia/Aden'): array
    {
        $raw = $raw ?? [];
        $mode = (string) ($raw['mode'] ?? 'inherit');
        if (!in_array($mode, ['inherit', 'always_open', 'custom'], true)) {
            $mode = 'inherit';
        }

        $validDays = array_keys(self::dayLabelsArabic());
        $days = array_values(array_unique(array_filter(
            array_map(fn ($d) => strtolower(trim((string) $d)), (array) ($raw['days'] ?? ['sat'])),
            fn ($d) => in_array($d, $validDays, true)
        )));
        if (empty($days)) {
            $days = ['sat'];
        }

        $startTime = self::sanitizeTimeString((string) ($raw['start_time'] ?? '09:00'), '09:00');
        $endTime = self::sanitizeTimeString((string) ($raw['end_time'] ?? '12:00'), '12:00');

        $tz = trim((string) ($raw['timezone'] ?? $defaultTz));
        if ($tz === '' || !in_array($tz, timezone_identifiers_list(), true)) {
            $tz = in_array($defaultTz, timezone_identifiers_list(), true) ? $defaultTz : 'Asia/Aden';
        }

        $override = (string) ($raw['manual_override'] ?? 'auto');
        if (!in_array($override, ['auto', 'force_open', 'force_closed'], true)) {
            $override = 'auto';
        }

        return [
            'mode' => $mode,
            'days' => $days,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'timezone' => $tz,
            'manual_override' => $override,
            'closed_message' => mb_substr(trim((string) ($raw['closed_message'] ?? '')), 0, 1000),
        ];
    }

    public static function sanitizeSchedule(?array $raw): array
    {
        $raw = $raw ?? [];
        $validDays = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];
        $rawShifts = is_array($raw['shifts'] ?? null) ? $raw['shifts'] : [];

        $shifts = [
            'morning' => [
                'label' => mb_substr(trim((string) ($rawShifts['morning']['label'] ?? 'الفترة الصباحية')), 0, 60) ?: 'الفترة الصباحية',
                'default_time' => self::sanitizeTimeString((string) ($rawShifts['morning']['default_time'] ?? '08:00'), '08:00'),
                'end_time' => self::sanitizeTimeString((string) ($rawShifts['morning']['end_time'] ?? '12:00'), '12:00'),
            ],
            'evening' => [
                'label' => mb_substr(trim((string) ($rawShifts['evening']['label'] ?? 'الفترة المسائية')), 0, 60) ?: 'الفترة المسائية',
                'default_time' => self::sanitizeTimeString((string) ($rawShifts['evening']['default_time'] ?? '16:00'), '16:00'),
                'end_time' => self::sanitizeTimeString((string) ($rawShifts['evening']['end_time'] ?? '20:00'), '20:00'),
            ],
        ];

        $defaultCap = (int) ($raw['default_slot_capacity'] ?? 15);
        if ($defaultCap < 1) {
            $defaultCap = 1;
        } elseif ($defaultCap > 500) {
            $defaultCap = 500;
        }

        $defaultQueueStart = (int) ($raw['default_queue_start_from'] ?? 1);
        if ($defaultQueueStart < 1) {
            $defaultQueueStart = 1;
        } elseif ($defaultQueueStart > 500) {
            $defaultQueueStart = 500;
        }

        $doctors = [];
        $seenIds = [];
        foreach ((array) ($raw['doctors'] ?? []) as $index => $doc) {
            if (!is_array($doc)) {
                continue;
            }
            $name = mb_substr(trim((string) ($doc['name'] ?? '')), 0, 120);
            if ($name === '') {
                continue;
            }

            $baseId = trim((string) ($doc['id'] ?? ''));
            if ($baseId === '') {
                $baseId = 'doc_' . ($index + 1);
            }
            $id = $baseId;
            $suffix = 2;
            while (in_array($id, $seenIds, true)) {
                $id = $baseId . '_' . $suffix++;
            }
            $seenIds[] = $id;

            $slots = [];
            $rawSlots = is_array($doc['slots'] ?? null) ? $doc['slots'] : [];
            foreach ($validDays as $dayKey) {
                $daySlots = $rawSlots[$dayKey] ?? null;
                if (!is_array($daySlots)) {
                    continue;
                }
                foreach (['morning', 'evening'] as $shiftKey) {
                    if (!array_key_exists($shiftKey, $daySlots)) {
                        continue;
                    }
                    $val = $daySlots[$shiftKey];
                    $slotEnabled = false;
                    $slotCap = null;

                    if (is_array($val)) {
                        $slotEnabled = (bool) ($val['enabled'] ?? false);
                        if ($slotEnabled && isset($val['capacity']) && $val['capacity'] !== '' && is_numeric($val['capacity']) && (int) $val['capacity'] > 0) {
                            $slotCap = min(500, (int) $val['capacity']);
                        }
                        $slotStart = !empty($val['start_time']) ? self::sanitizeTimeString((string) $val['start_time'], '') : '';
                        $slotEnd = !empty($val['end_time']) ? self::sanitizeTimeString((string) $val['end_time'], '') : '';
                    } elseif (is_bool($val)) {
                        $slotEnabled = $val;
                        $slotStart = '';
                        $slotEnd = '';
                    } elseif (is_numeric($val) && (int) $val > 0) {
                        $slotEnabled = true;
                        $slotCap = min(500, (int) $val);
                        $slotStart = '';
                        $slotEnd = '';
                    } elseif ($val === 0 || $val === '0') {
                        $slotEnabled = true;
                        $slotStart = '';
                        $slotEnd = '';
                    } else {
                        $slotStart = '';
                        $slotEnd = '';
                    }

                    if ($slotEnabled) {
                        $slots[$dayKey][$shiftKey] = [
                            'enabled' => true,
                            'capacity' => $slotCap,
                            'start_time' => $slotStart !== '' ? $slotStart : null,
                            'end_time' => $slotEnd !== '' ? $slotEnd : null,
                        ];
                    }
                }
            }

            $docQueueStart = null;
            if (isset($doc['queue_start_from']) && $doc['queue_start_from'] !== '' && is_numeric($doc['queue_start_from']) && (int) $doc['queue_start_from'] >= 1) {
                $docQueueStart = min(500, (int) $doc['queue_start_from']);
            }

            $docCutoffHours = null;
            if (isset($doc['absence_cutoff_hours']) && $doc['absence_cutoff_hours'] !== '' && is_numeric($doc['absence_cutoff_hours'])) {
                $docCutoffHours = round(min(24, max(0.5, (float) $doc['absence_cutoff_hours'])), 2);
            }

            $doctors[] = [
                'id' => $id,
                'name' => $name,
                'specialty' => mb_substr(trim((string) ($doc['specialty'] ?? '')), 0, 120),
                'entry_fee' => isset($doc['entry_fee']) && $doc['entry_fee'] !== '' && is_numeric($doc['entry_fee']) ? max(0, (float) $doc['entry_fee']) : null,
                'queue_start_from' => $docQueueStart,
                'absence_cutoff_hours' => $docCutoffHours,
                'active' => array_key_exists('active', $doc) ? (bool) $doc['active'] : true,
                'registration_window' => self::sanitizeDoctorRegistrationWindow(
                    is_array($doc['registration_window'] ?? null) ? $doc['registration_window'] : null
                ),
                'slots' => $slots,
            ];
        }

        $absenceCutoffHours = 3.0;
        if (isset($raw['absence_cutoff_hours']) && $raw['absence_cutoff_hours'] !== '' && is_numeric($raw['absence_cutoff_hours'])) {
            $absenceCutoffHours = round(min(24, max(0.5, (float) $raw['absence_cutoff_hours'])), 2);
        }

        return [
            'enabled' => (bool) ($raw['enabled'] ?? false),
            'default_slot_capacity' => $defaultCap,
            'default_queue_start_from' => $defaultQueueStart,
            'absence_cutoff_hours' => $absenceCutoffHours,
            'shifts' => $shifts,
            'doctors' => $doctors,
        ];
    }

    public static function heartCenterTemplate(): array
    {
        $slot = fn (?int $cap = null) => ['enabled' => true, 'capacity' => $cap, 'start_time' => null, 'end_time' => null];
        $defaultDocWin = self::sanitizeDoctorRegistrationWindow(null);

        return [
            'horizon' => [
                'mode' => 'current_week_sat_thu',
                'max_days' => 7,
            ],
            'registration_window' => [
                'enabled' => true,
                'days' => ['sat'],
                'start_time' => '09:00',
                'end_time' => '12:00',
                'timezone' => 'Asia/Aden',
                'manual_override' => 'auto',
                'closed_message' => "عذراً، التسجيل في عيادات مؤسسة القلب مغلق حالياً.\nيُفتح التسجيل أسبوعياً يوم السبت من الساعة 9:00 صباحاً حتى 12:00 ظهراً لحجز مواعيد الأسبوع الحالي (السبت - الخميس) فقط.",
            ],
            'schedule' => [
                'enabled' => true,
                'default_slot_capacity' => 15,
                'default_queue_start_from' => 1,
                'shifts' => [
                    'morning' => ['label' => 'الفترة الصباحية', 'default_time' => '08:00', 'end_time' => '12:00'],
                    'evening' => ['label' => 'الفترة المسائية', 'default_time' => '16:00', 'end_time' => '20:00'],
                ],
                'doctors' => array_map(fn (array $d) => $d + ['registration_window' => $defaultDocWin], [
                    [
                        'id' => 'doc_saeed_wahdeen',
                        'name' => 'د. سعيد وحدين',
                        'specialty' => 'أطفال',
                        'active' => true,
                        'slots' => [
                            'sat' => ['morning' => $slot(10), 'evening' => $slot(7)],
                            'sun' => ['evening' => $slot(10)],
                            'mon' => ['morning' => $slot(7), 'evening' => $slot(10)],
                            'tue' => ['morning' => $slot(10), 'evening' => $slot(7)],
                            'wed' => ['morning' => $slot(7), 'evening' => $slot(10)],
                        ],
                    ],
                    [
                        'id' => 'doc_amna_sorour',
                        'name' => 'د. آمنة سرور',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'sat' => ['morning' => $slot(), 'evening' => $slot()],
                            'tue' => ['morning' => $slot()],
                            'wed' => ['evening' => $slot()],
                        ],
                    ],
                    [
                        'id' => 'doc_ajlan_alajili',
                        'name' => 'د. عجلان العجيلي',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'sat' => ['morning' => $slot(), 'evening' => $slot()],
                            'tue' => ['evening' => $slot()],
                        ],
                    ],
                    [
                        'id' => 'doc_afnan_amara',
                        'name' => 'د. أفنان عمارة',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'sat' => ['morning' => $slot()],
                            'mon' => ['morning' => $slot()],
                        ],
                    ],
                    [
                        'id' => 'doc_shifa_baashan',
                        'name' => 'د. شفاء باعشن',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'sat' => ['evening' => $slot()],
                            'wed' => ['morning' => $slot()],
                        ],
                    ],
                    [
                        'id' => 'doc_abdullah_alaidarous',
                        'name' => 'د. عبدالله العيدروس',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'sun' => ['morning' => $slot()],
                            'mon' => ['evening' => $slot()],
                            'wed' => ['morning' => $slot(), 'evening' => $slot()],
                        ],
                    ],
                    [
                        'id' => 'doc_amani_qandous',
                        'name' => 'د. أماني قندوس',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'sun' => ['morning' => $slot()],
                            'thu' => ['morning' => $slot()],
                        ],
                    ],
                    [
                        'id' => 'doc_waseem_aljabri',
                        'name' => 'د. وسيم الجابري',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'sun' => ['evening' => $slot()],
                            'tue' => ['morning' => $slot()],
                        ],
                    ],
                    [
                        'id' => 'doc_sharif_aldhamad',
                        'name' => 'د. شريف حمدي الضماد',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'sun' => ['evening' => $slot()],
                            'tue' => ['morning' => $slot()],
                            'wed' => ['morning' => $slot()],
                            'thu' => ['morning' => $slot()],
                        ],
                    ],
                    [
                        'id' => 'doc_tayeb_bafadl',
                        'name' => 'د. طيب بافضل',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'sun' => ['evening' => $slot()],
                            'mon' => ['evening' => $slot()],
                            'tue' => ['evening' => $slot()],
                        ],
                    ],
                    [
                        'id' => 'doc_suhair_salem',
                        'name' => 'د. سهير سالم',
                        'specialty' => 'عيادة قلب',
                        'active' => true,
                        'slots' => [
                            'mon' => ['morning' => $slot(), 'evening' => $slot()],
                            'tue' => ['evening' => $slot()],
                            'thu' => ['morning' => $slot()],
                        ],
                    ],
                ]),
            ],
        ];
    }

    private static function sanitizeTimeString(string $value, string $fallback): string
    {
        $clean = trim($value);
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $clean, $m)) {
            return str_pad($m[1], 2, '0', STR_PAD_LEFT) . ':' . $m[2];
        }
        return $fallback;
    }

    public static function formatDepositPrompt(Company $company): string
    {
        $cfg = self::forCompany($company);
        $deposit = $cfg['deposit'];

        if (!empty($deposit['prompt'])) {
            return $deposit['prompt'];
        }

        $lines = ["💳 **خطوة أخيرة لتسجيل حجزك في {$company->name} (العربون):**"];

        if (!empty($deposit['amount'])) {
            $formatted = rtrim(rtrim(number_format((float) $deposit['amount'], 2, '.', ''), '0'), '.');
            $lines[] = "• قيمة العربون المطلوب: **{$formatted} {$deposit['currency']}**";
        }

        if (!empty($deposit['instructions'])) {
            $lines[] = "• بيانات التحويل:\n{$deposit['instructions']}";
        }

        $requirementLine = match ($deposit['type']) {
            'transfer_reference' => 'يرجى إرسال **رقم الحوالة / المرجع البنكي** (واسم المحوّل) الآن ليتم مراجعته من الإدارة وتأكيد موعدك.',
            'receipt_or_reference' => 'يرجى إرفاق **صورة إيصال التحويل/الحجز** أو إرسال **رقم الحوالة** الآن ليتم مراجعته من الإدارة وتأكيد موعدك.',
            default => 'يرجى إرفاق **صورة إيصال التحويل/الحجز** الآن لتظهر للإدارة عند مراجعة الطلب وإرسال التأكيد لك.',
        };

        $lines[] = "\n{$requirementLine}";

        return implode("\n", $lines);
    }
}
