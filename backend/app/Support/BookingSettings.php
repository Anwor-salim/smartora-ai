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
            'is_customized' => $isCustomized,
            'presets' => self::suggestedPresets(),
            'deposit_types' => self::depositTypes(),
        ];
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
