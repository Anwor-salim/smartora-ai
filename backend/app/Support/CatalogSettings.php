<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Str;

class CatalogSettings
{
    public const CORE_KEYS = ['name', 'price', 'currency', 'category', 'sku', 'description'];

    public static function defaultFields(): array
    {
        return [
            [
                'key' => 'name',
                'label' => 'اسم المنتج أو الخدمة',
                'type' => 'text',
                'required' => true,
                'enabled' => true,
                'is_core' => true,
                'placeholder' => 'مثال: قهوة مختصة / تنظيف أسنان',
                'aliases' => 'المنتج, الصنف, الخدمة, الاسم, product, service, item, name, title',
            ],
            [
                'key' => 'price',
                'label' => 'السعر',
                'type' => 'number',
                'required' => true,
                'enabled' => true,
                'is_core' => true,
                'placeholder' => '0',
                'aliases' => 'سعر, التكلفة, القيمة, price, cost, amount',
            ],
            [
                'key' => 'currency',
                'label' => 'العملة',
                'type' => 'text',
                'required' => false,
                'enabled' => true,
                'is_core' => true,
                'placeholder' => 'ر.س / ريال / $',
                'aliases' => 'عملة, currency',
            ],
            [
                'key' => 'category',
                'label' => 'التصنيف',
                'type' => 'text',
                'required' => false,
                'enabled' => true,
                'is_core' => true,
                'placeholder' => 'مثال: مشروبات / عيادة الأسنان',
                'aliases' => 'القسم, الفئة, النوع, category, section, group',
            ],
            [
                'key' => 'sku',
                'label' => 'الكود / SKU',
                'type' => 'text',
                'required' => false,
                'enabled' => true,
                'is_core' => true,
                'placeholder' => 'مثال: PRD-001',
                'aliases' => 'الكود, الرمز, رقم الصنف, sku, code, ref',
            ],
            [
                'key' => 'description',
                'label' => 'الوصف',
                'type' => 'textarea',
                'required' => false,
                'enabled' => true,
                'is_core' => true,
                'placeholder' => 'وصف مختصر يقرأه البوت للعملاء',
                'aliases' => 'التفاصيل, المواصفات, ملاحظات, description, details, notes',
            ],
        ];
    }

    public static function suggestedPresets(): array
    {
        return [
            [
                'key' => 'size',
                'label' => 'المقاس / الحجم',
                'type' => 'text',
                'required' => false,
                'placeholder' => 'مثال: صغير / وسط / كبير',
                'aliases' => 'المقاس, الحجم, مقاس, حجم, size',
            ],
            [
                'key' => 'color',
                'label' => 'اللون',
                'type' => 'text',
                'required' => false,
                'placeholder' => 'مثال: أسود / أبيض',
                'aliases' => 'اللون, الألوان, color',
            ],
            [
                'key' => 'stock_qty',
                'label' => 'الكمية المتوفرة',
                'type' => 'number',
                'required' => false,
                'placeholder' => 'مثال: 25',
                'aliases' => 'الكمية, المخزون, المتاح, stock, qty, quantity',
            ],
            [
                'key' => 'warranty',
                'label' => 'الضمان',
                'type' => 'text',
                'required' => false,
                'placeholder' => 'مثال: سنتان',
                'aliases' => 'ضمان, مدة الضمان, warranty',
            ],
            [
                'key' => 'duration',
                'label' => 'مدة التنفيذ / الجلسة',
                'type' => 'text',
                'required' => false,
                'placeholder' => 'مثال: 30 دقيقة / يومين',
                'aliases' => 'المدة, الوقت, مدة الجلسة, duration',
            ],
            [
                'key' => 'brand',
                'label' => 'الماركة / الشركة',
                'type' => 'text',
                'required' => false,
                'placeholder' => 'مثال: سامسونج / نايك',
                'aliases' => 'الماركة, العلامة التجارية, البراند, brand',
            ],
        ];
    }

    public static function sanitizeFields(array $rawFields): array
    {
        $defaultsByKey = [];
        foreach (self::defaultFields() as $df) {
            $defaultsByKey[$df['key']] = $df;
        }

        $clean = [];
        $usedKeys = [];

        foreach ($rawFields as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $rawKey = trim((string) ($item['key'] ?? ''));
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '' && $rawKey !== '' && isset($defaultsByKey[$rawKey])) {
                $label = $defaultsByKey[$rawKey]['label'];
            }
            if ($label === '') {
                continue;
            }

            $isCore = in_array($rawKey, self::CORE_KEYS, true);
            $baseKey = $isCore ? $rawKey : ($rawKey !== '' ? Str::slug($rawKey, '_') : Str::slug($label, '_'));
            if ($baseKey === '') {
                $baseKey = 'custom_' . ($index + 1);
            }

            $key = $baseKey;
            $suffix = 2;
            while (in_array($key, $usedKeys, true)) {
                $key = $baseKey . '_' . $suffix;
                $suffix++;
                $isCore = false;
            }
            $usedKeys[] = $key;

            $type = strtolower(trim((string) ($item['type'] ?? ($defaultsByKey[$key]['type'] ?? 'text'))));
            if (!in_array($type, ['text', 'number', 'textarea'], true)) {
                $type = 'text';
            }

            $alwaysRequired = in_array($key, ['name', 'price'], true);
            $enabled = $alwaysRequired ? true : (array_key_exists('enabled', $item) ? (bool) $item['enabled'] : true);
            $required = $alwaysRequired ? true : (array_key_exists('required', $item) ? (bool) $item['required'] : false);

            $clean[] = [
                'key' => $key,
                'label' => mb_substr($label, 0, 100),
                'type' => $type,
                'required' => $required,
                'enabled' => $enabled,
                'is_core' => $isCore,
                'placeholder' => mb_substr(trim((string) ($item['placeholder'] ?? '')), 0, 200),
                'aliases' => mb_substr(trim((string) ($item['aliases'] ?? '')), 0, 300),
            ];

            if (count($clean) >= 20) {
                break;
            }
        }

        // Ensure mandatory core fields (`name`, `price`) are always present
        foreach (['name', 'price'] as $mandatoryKey) {
            if (!in_array($mandatoryKey, $usedKeys, true)) {
                array_unshift($clean, $defaultsByKey[$mandatoryKey]);
            }
        }

        return $clean;
    }

    public static function forCompany(Company $company): array
    {
        $settings = is_array($company->settings) ? $company->settings : [];
        $rawFields = $settings['catalog_fields'] ?? null;
        $isCustomized = is_array($rawFields) && !empty($rawFields);
        $fields = $isCustomized ? self::sanitizeFields($rawFields) : self::defaultFields();

        $defaultCurrency = trim((string) ($settings['catalog_default_currency'] ?? 'ر.س')) ?: 'ر.س';

        return [
            'fields' => $fields,
            'default_currency' => $defaultCurrency,
            'is_customized' => $isCustomized,
            'presets' => self::suggestedPresets(),
        ];
    }

    /**
     * Extract only custom (non-core) enabled fields for dynamic rendering & extra_fields storage.
     */
    public static function customFields(Company $company): array
    {
        $cfg = self::forCompany($company);

        return array_values(array_filter(
            $cfg['fields'],
            fn (array $f) => empty($f['is_core']) && !empty($f['enabled'])
        ));
    }
}
