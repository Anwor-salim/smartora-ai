<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Str;

class OrderSettings
{
    public static function defaultFields(): array
    {
        return [
            [
                'key' => 'items',
                'label' => 'المنتجات المطلوبة والكمية',
                'required' => true,
                'prompt' => 'مثال: بوكس هدية مزاج القهوة - عدد 1',
            ],
            [
                'key' => 'customer_name',
                'label' => 'الاسم الكامل',
                'required' => true,
                'prompt' => '',
            ],
            [
                'key' => 'delivery_type',
                'label' => 'طريقة الاستلام (توصيل / استلام من المتجر)',
                'required' => true,
                'prompt' => 'اكتب: توصيل أو استلام من المتجر',
            ],
            [
                'key' => 'address',
                'label' => 'العنوان أو حي التوصيل',
                'required' => true,
                'prompt' => 'يُطلب في حال اختيار التوصيل',
            ],
        ];
    }

    public static function suggestedPresets(): array
    {
        return [
            [
                'key' => 'items',
                'label' => 'المنتجات المطلوبة والكمية',
                'required' => true,
                'prompt' => 'مثال: كوب سيراميك - عدد 2',
            ],
            [
                'key' => 'customer_name',
                'label' => 'الاسم الكامل',
                'required' => true,
                'prompt' => '',
            ],
            [
                'key' => 'customer_phone',
                'label' => 'رقم الجوال للتواصل',
                'required' => true,
                'prompt' => 'مثال: 77xxxxxxx',
            ],
            [
                'key' => 'delivery_type',
                'label' => 'طريقة الاستلام (توصيل / استلام من المتجر)',
                'required' => true,
                'prompt' => 'اكتب: توصيل أو استلام من المتجر',
            ],
            [
                'key' => 'address',
                'label' => 'العنوان أو حي التوصيل',
                'required' => true,
                'prompt' => 'مثال: الرياض - حي العليا، شارع...',
            ],
            [
                'key' => 'payment_method',
                'label' => 'طريقة الدفع المفضلة',
                'required' => false,
                'prompt' => 'مثال: عند الاستلام / تحويل بنكي',
            ],
            [
                'key' => 'notes',
                'label' => 'ملاحظات إضافية على الطلب',
                'required' => false,
                'prompt' => 'مثال: تغليف هدية أو وقت التوصيل المفضل',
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
        $rawFields = $settings['order_fields'] ?? null;
        $isCustomized = is_array($rawFields) && !empty($rawFields);
        $fields = $isCustomized ? self::sanitizeFields($rawFields) : self::defaultFields();

        $mode = (string) ($settings['order_collection_mode'] ?? 'step_by_step');
        if (!in_array($mode, ['all_at_once', 'step_by_step'], true)) {
            $mode = 'step_by_step';
        }

        return [
            'fields' => $fields,
            'collection_mode' => $mode,
            'welcome_message' => trim((string) ($settings['order_welcome_message'] ?? '')),
            'is_customized' => $isCustomized,
            'presets' => self::suggestedPresets(),
        ];
    }
}
