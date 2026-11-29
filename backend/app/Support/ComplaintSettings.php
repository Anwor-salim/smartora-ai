<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Str;

class ComplaintSettings
{
    public static function defaultFields(): array
    {
        return [
            [
                'key' => 'details',
                'label' => 'تفاصيل المشكلة',
                'required' => true,
                'prompt' => '',
            ],
            [
                'key' => 'customer_name',
                'label' => 'الاسم الكريم',
                'required' => true,
                'prompt' => '',
            ],
        ];
    }

    public static function suggestedPresets(): array
    {
        return [
            [
                'key' => 'subject',
                'label' => 'عنوان المشكلة',
                'required' => true,
                'prompt' => 'مثال: تأخر الموعد أو مشكلة في الطلب',
            ],
            [
                'key' => 'details',
                'label' => 'شرح وتفاصيل المشكلة',
                'required' => true,
                'prompt' => 'اشرح لنا ما حدث بالتفصيل',
            ],
            [
                'key' => 'incident_time',
                'label' => 'وقت حدوث المشكلة',
                'required' => true,
                'prompt' => 'مثال: اليوم الساعة 5 مساءً',
            ],
            [
                'key' => 'incident_location',
                'label' => 'أين واجهتك المشكلة',
                'required' => true,
                'prompt' => 'مثال: فرع المكلا / قسم الأسنان / الموقع الإلكتروني',
            ],
            [
                'key' => 'reference_number',
                'label' => 'رقم الطلب أو الموعد',
                'required' => false,
                'prompt' => 'اختياري إن وجد',
            ],
            [
                'key' => 'customer_name',
                'label' => 'الاسم الكريم',
                'required' => true,
                'prompt' => '',
            ],
        ];
    }

    public static function sanitizeFields(array $rawFields): array
    {
        $clean = [];
        $usedKeys = [];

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

            $clean[] = [
                'key' => $key,
                'label' => mb_substr($label, 0, 100),
                'required' => array_key_exists('required', $item) ? (bool) $item['required'] : true,
                'prompt' => mb_substr(trim((string) ($item['prompt'] ?? '')), 0, 250),
            ];

            if (count($clean) >= 12) {
                break;
            }
        }

        return !empty($clean) ? $clean : self::defaultFields();
    }

    public static function forCompany(Company $company): array
    {
        $settings = is_array($company->settings) ? $company->settings : [];
        $rawFields = $settings['complaint_fields'] ?? null;
        $isCustomized = is_array($rawFields) && !empty($rawFields);
        $fields = $isCustomized ? self::sanitizeFields($rawFields) : self::defaultFields();

        $mode = (string) ($settings['complaint_collection_mode'] ?? 'all_at_once');
        if (!in_array($mode, ['all_at_once', 'step_by_step'], true)) {
            $mode = 'all_at_once';
        }

        return [
            'fields' => $fields,
            'collection_mode' => $mode,
            'welcome_message' => trim((string) ($settings['complaint_welcome_message'] ?? '')),
            'is_customized' => $isCustomized,
            'presets' => self::suggestedPresets(),
        ];
    }
}
