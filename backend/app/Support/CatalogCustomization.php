<?php

namespace App\Support;

use App\Models\CatalogItem;
use App\Models\Company;
use Illuminate\Support\Str;

/**
 * Universal multi-industry product customization schema, presets, sanitization & inheritance.
 *
 * Shared by:
 * - Stage 1: Merchant Dashboard & API (category/store rules + per-product overrides)
 * - Stage 2: AiChatService (conversational slot filling, Quick Replies & price deltas)
 * - Stage 3: Public Storefront (/store/{slug})
 */
class CatalogCustomization
{
    public const OPTION_TYPES = ['choice', 'text', 'boolean', 'image'];

    /**
     * Ready-to-use industry templates so merchants can configure their store in 1 click.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function industryPresets(): array
    {
        return [
            [
                'id' => 'mugs_gifts',
                'name' => 'أكواب وهدايا بالنقش',
                'icon' => '☕',
                'description' => 'اختيار اللون + نقش اسم أو عبارة + نوع الخط + تغليف هدية',
                'default_category_hint' => 'أكواب سيراميك',
                'options' => [
                    [
                        'key' => 'color',
                        'label' => 'اللون المفضل',
                        'type' => 'choice',
                        'required' => true,
                        'prompt' => 'أي لون تفضل للكوب؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'بيج رملي', 'price_delta' => 0],
                            ['label' => 'أخضر زيتوني', 'price_delta' => 0],
                            ['label' => 'أبيض مطفي', 'price_delta' => 0],
                            ['label' => 'أسود مطفي', 'price_delta' => 0],
                        ],
                    ],
                    [
                        'key' => 'engraving_text',
                        'label' => 'الاسم أو العبارة للنقش',
                        'type' => 'text',
                        'required' => false,
                        'prompt' => 'ما الاسم أو العبارة التي تحب ننقشها على الكوب؟',
                        'placeholder' => 'مثال: أنور / قهوة الصباح',
                        'price_delta' => 10,
                        'choices' => [],
                    ],
                    [
                        'key' => 'font_style',
                        'label' => 'نوع الخط',
                        'type' => 'choice',
                        'required' => false,
                        'prompt' => 'أي نوع خط تفضل للنقش؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'عربي نسخ', 'price_delta' => 0],
                            ['label' => 'عربي رقعة', 'price_delta' => 0],
                            ['label' => 'إنجليزي أنيق', 'price_delta' => 0],
                        ],
                    ],
                    [
                        'key' => 'gift_wrap',
                        'label' => 'تغليف هدية فاخر مع بطاقة',
                        'type' => 'boolean',
                        'required' => false,
                        'prompt' => 'هل ترغب بإضافة تغليف هدية فاخر مع بطاقة إهداء؟',
                        'placeholder' => '',
                        'price_delta' => 15,
                        'choices' => [],
                    ],
                ],
            ],
            [
                'id' => 'bakery_cake',
                'name' => 'كيك وحلويات مخصصة',
                'icon' => '🎂',
                'description' => 'الحجم + النكهة + العبارة على الكيكة + صورة التصميم',
                'default_category_hint' => 'كيك المناسبات',
                'options' => [
                    [
                        'key' => 'cake_size',
                        'label' => 'حجم الكيكة',
                        'type' => 'choice',
                        'required' => true,
                        'prompt' => 'أي حجم تفضل للكيكة؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'صغير (6 إنش)', 'price_delta' => 0],
                            ['label' => 'وسط (8 إنش)', 'price_delta' => 40],
                            ['label' => 'كبير (10 إنش)', 'price_delta' => 80],
                        ],
                    ],
                    [
                        'key' => 'flavor',
                        'label' => 'النكهة',
                        'type' => 'choice',
                        'required' => true,
                        'prompt' => 'ما النكهة المفضلة؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'شوكولاتة بلجيكية', 'price_delta' => 0],
                            ['label' => 'فانيلا بالتوت', 'price_delta' => 0],
                            ['label' => 'ريد فيلفيت', 'price_delta' => 0],
                            ['label' => 'بستاشيو', 'price_delta' => 15],
                        ],
                    ],
                    [
                        'key' => 'cake_message',
                        'label' => 'العبارة على الكيكة',
                        'type' => 'text',
                        'required' => false,
                        'prompt' => 'وش العبارة التي تحب نكتبها على الكيكة؟',
                        'placeholder' => 'مثال: كل عام وأنت بخير',
                        'price_delta' => 0,
                        'choices' => [],
                    ],
                    [
                        'key' => 'design_reference',
                        'label' => 'صورة التصميم المطلوب',
                        'type' => 'image',
                        'required' => false,
                        'prompt' => 'إذا عندك صورة تصميم معين أرسلها هنا (أو اضغط تخطي)',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [],
                    ],
                ],
            ],
            [
                'id' => 'fashion',
                'name' => 'ملابس وأحذية',
                'icon' => '👕',
                'description' => 'المقاس + اللون',
                'default_category_hint' => 'ملابس',
                'options' => [
                    [
                        'key' => 'size',
                        'label' => 'المقاس',
                        'type' => 'choice',
                        'required' => true,
                        'prompt' => 'ما المقاس المطلوب؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'S', 'price_delta' => 0],
                            ['label' => 'M', 'price_delta' => 0],
                            ['label' => 'L', 'price_delta' => 0],
                            ['label' => 'XL', 'price_delta' => 0],
                            ['label' => 'XXL', 'price_delta' => 0],
                        ],
                    ],
                    [
                        'key' => 'color',
                        'label' => 'اللون',
                        'type' => 'choice',
                        'required' => true,
                        'prompt' => 'أي لون تفضل؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'أسود', 'price_delta' => 0],
                            ['label' => 'أبيض', 'price_delta' => 0],
                            ['label' => 'بيج', 'price_delta' => 0],
                            ['label' => 'كحلي', 'price_delta' => 0],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'flowers',
                'name' => 'باقات ورد وهدايا',
                'icon' => '💐',
                'description' => 'لون التغليف + نص بطاقة الإهداء + إضافة شوكولاتة',
                'default_category_hint' => 'باقات ورد',
                'options' => [
                    [
                        'key' => 'wrap_color',
                        'label' => 'لون التغليف',
                        'type' => 'choice',
                        'required' => true,
                        'prompt' => 'أي لون تغليف تفضل للباقة؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'أبيض كريمي', 'price_delta' => 0],
                            ['label' => 'أسود فاخر', 'price_delta' => 0],
                            ['label' => 'وردي ناعم', 'price_delta' => 0],
                            ['label' => 'كرافت طبيعي', 'price_delta' => 0],
                        ],
                    ],
                    [
                        'key' => 'gift_card_text',
                        'label' => 'نص بطاقة الإهداء',
                        'type' => 'text',
                        'required' => false,
                        'prompt' => 'وش العبارة التي تحب نكتبها على بطاقة الإهداء؟',
                        'placeholder' => 'مثال: ألف مبروك التخرج...',
                        'price_delta' => 0,
                        'choices' => [],
                    ],
                    [
                        'key' => 'add_chocolate',
                        'label' => 'إضافة علبة شوكولاتة فاخرة',
                        'type' => 'boolean',
                        'required' => false,
                        'prompt' => 'هل ترغب بإضافة علبة شوكولاتة فاخرة مع الباقة؟',
                        'placeholder' => '',
                        'price_delta' => 35,
                        'choices' => [],
                    ],
                ],
            ],
            [
                'id' => 'cafe_restaurant',
                'name' => 'كافيه ومطعم',
                'icon' => '🥤',
                'description' => 'الحجم + نوع الحليب / الإضافات + ملاحظة التحضير',
                'default_category_hint' => 'مشروبات',
                'options' => [
                    [
                        'key' => 'drink_size',
                        'label' => 'الحجم',
                        'type' => 'choice',
                        'required' => true,
                        'prompt' => 'أي حجم تفضل؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'وسط', 'price_delta' => 0],
                            ['label' => 'كبير', 'price_delta' => 5],
                        ],
                    ],
                    [
                        'key' => 'milk_type',
                        'label' => 'نوع الحليب',
                        'type' => 'choice',
                        'required' => false,
                        'prompt' => 'هل تفضل نوع حليب معين؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'حليب عادي', 'price_delta' => 0],
                            ['label' => 'قليل الدسم', 'price_delta' => 0],
                            ['label' => 'حليب شوفان', 'price_delta' => 4],
                            ['label' => 'حليب لوز', 'price_delta' => 4],
                        ],
                    ],
                    [
                        'key' => 'prep_notes',
                        'label' => 'ملاحظة التحضير',
                        'type' => 'text',
                        'required' => false,
                        'prompt' => 'هل عندك ملاحظة على التحضير (مثل: بدون سكر أو ثلج قليل)؟',
                        'placeholder' => 'مثال: بدون سكر، ثلج قليل',
                        'price_delta' => 0,
                        'choices' => [],
                    ],
                ],
            ],
            [
                'id' => 'printing_tailoring',
                'name' => 'طباعة وتصميم / تفصيل',
                'icon' => '🎨',
                'description' => 'الخامة أو المقاس + تفاصيل خاصة + رفع الشعار أو الصورة',
                'default_category_hint' => 'طباعة مخصصة',
                'options' => [
                    [
                        'key' => 'material_grade',
                        'label' => 'نوع الخامة',
                        'type' => 'choice',
                        'required' => true,
                        'prompt' => 'أي نوع خامة تفضل؟',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [
                            ['label' => 'قياسي', 'price_delta' => 0],
                            ['label' => 'خامة فاخرة', 'price_delta' => 25],
                        ],
                    ],
                    [
                        'key' => 'custom_specs',
                        'label' => 'النص أو المقاسات المطلوبة',
                        'type' => 'text',
                        'required' => false,
                        'prompt' => 'أرسل النص أو المقاسات الخاصة التي ترغب بتنفيذها:',
                        'placeholder' => 'مثال: مقاس 50×70 أو نص الشعار...',
                        'price_delta' => 0,
                        'choices' => [],
                    ],
                    [
                        'key' => 'logo_image',
                        'label' => 'صورة الشعار أو التصميم',
                        'type' => 'image',
                        'required' => false,
                        'prompt' => 'أرسل صورة الشعار أو التصميم المراد طباعته (اختياري):',
                        'placeholder' => '',
                        'price_delta' => 0,
                        'choices' => [],
                    ],
                ],
            ],
        ];
    }

    /**
     * Sanitize an array of customization options (for either a category rule or an individual CatalogItem).
     *
     * @param  mixed  $rawOptions
     * @return array<int, array<string, mixed>>
     */
    public static function sanitizeOptions(mixed $rawOptions): array
    {
        if (!is_array($rawOptions)) {
            return [];
        }

        $clean = [];
        $usedKeys = [];

        foreach ($rawOptions as $idx => $opt) {
            if (!is_array($opt)) {
                continue;
            }

            $label = mb_substr(trim((string) ($opt['label'] ?? '')), 0, 120);
            if ($label === '') {
                continue;
            }

            $type = strtolower(trim((string) ($opt['type'] ?? 'choice')));
            if (!in_array($type, self::OPTION_TYPES, true)) {
                $type = 'choice';
            }

            $rawKey = trim((string) ($opt['key'] ?? ''));
            $baseKey = $rawKey !== ''
                ? Str::slug($rawKey, '_')
                : Str::slug($label, '_');
            if ($baseKey === '') {
                $baseKey = 'opt_' . ($idx + 1);
            }

            $key = $baseKey;
            $suffix = 2;
            while (in_array($key, $usedKeys, true)) {
                $key = $baseKey . '_' . $suffix;
                $suffix++;
            }
            $usedKeys[] = $key;

            $priceDelta = isset($opt['price_delta']) && is_numeric($opt['price_delta'])
                ? round(max(0.0, (float) $opt['price_delta']), 2)
                : 0.0;

            $choices = [];
            if ($type === 'choice') {
                $rawChoices = $opt['choices'] ?? [];
                if (is_string($rawChoices)) {
                    $rawChoices = preg_split('/[,،\n]+/u', $rawChoices) ?: [];
                }
                if (is_array($rawChoices)) {
                    $seenChoice = [];
                    foreach ($rawChoices as $ch) {
                        if (is_string($ch)) {
                            $cLabel = mb_substr(trim($ch), 0, 80);
                            $cDelta = 0.0;
                        } elseif (is_array($ch)) {
                            $cLabel = mb_substr(trim((string) ($ch['label'] ?? $ch['value'] ?? '')), 0, 80);
                            $cDelta = isset($ch['price_delta']) && is_numeric($ch['price_delta'])
                                ? round(max(0.0, (float) $ch['price_delta']), 2)
                                : 0.0;
                        } else {
                            continue;
                        }

                        if ($cLabel === '' || isset($seenChoice[mb_strtolower($cLabel)])) {
                            continue;
                        }
                        $seenChoice[mb_strtolower($cLabel)] = true;
                        $choices[] = [
                            'label' => $cLabel,
                            'price_delta' => $cDelta,
                        ];

                        if (count($choices) >= 20) {
                            break;
                        }
                    }
                }

                // Skip empty choice options that have no choices configured
                if (empty($choices)) {
                    continue;
                }
            }

            $clean[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'required' => (bool) ($opt['required'] ?? false),
                'prompt' => mb_substr(trim((string) ($opt['prompt'] ?? '')), 0, 240),
                'placeholder' => mb_substr(trim((string) ($opt['placeholder'] ?? '')), 0, 160),
                'price_delta' => $type === 'choice' ? 0.0 : $priceDelta,
                'choices' => $choices,
            ];

            if (count($clean) >= 12) {
                break;
            }
        }

        return $clean;
    }

    /**
     * Sanitize company-level customization rules (store-wide or per-category).
     *
     * @param  mixed  $rawRules
     * @return array<int, array<string, mixed>>
     */
    public static function sanitizeRules(mixed $rawRules): array
    {
        if (!is_array($rawRules)) {
            return [];
        }

        $clean = [];
        $usedIds = [];

        foreach ($rawRules as $idx => $rule) {
            if (!is_array($rule)) {
                continue;
            }

            $options = self::sanitizeOptions($rule['options'] ?? []);
            if (empty($options)) {
                continue;
            }

            $scope = strtolower(trim((string) ($rule['scope'] ?? 'all')));
            if (!in_array($scope, ['all', 'category'], true)) {
                $scope = 'all';
            }

            $category = $scope === 'category'
                ? mb_substr(trim((string) ($rule['category'] ?? '')), 0, 100)
                : '';
            if ($scope === 'category' && $category === '') {
                $scope = 'all';
            }

            $name = mb_substr(trim((string) ($rule['name'] ?? '')), 0, 120);
            if ($name === '') {
                $name = $scope === 'category' ? "تخصيص قسم {$category}" : 'تخصيص عام لجميع المنتجات';
            }

            $rawId = trim((string) ($rule['id'] ?? ''));
            $baseId = $rawId !== '' ? Str::slug($rawId, '_') : ('rule_' . ($idx + 1));
            if ($baseId === '') {
                $baseId = 'rule_' . ($idx + 1);
            }
            $id = $baseId;
            $s = 2;
            while (in_array($id, $usedIds, true)) {
                $id = $baseId . '_' . $s;
                $s++;
            }
            $usedIds[] = $id;

            $clean[] = [
                'id' => $id,
                'name' => $name,
                'scope' => $scope,
                'category' => $category,
                'enabled' => array_key_exists('enabled', $rule) ? (bool) $rule['enabled'] : true,
                'options' => $options,
            ];

            if (count($clean) >= 25) {
                break;
            }
        }

        return $clean;
    }

    /**
     * Fetch sanitized company-level customization rules.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function rulesForCompany(Company $company): array
    {
        $settings = is_array($company->settings) ? $company->settings : [];

        return self::sanitizeRules($settings['catalog_customization_rules'] ?? []);
    }

    /**
     * Resolve the effective customization options for a specific CatalogItem:
     * 1. Active company rules matching scope='all' or matching the item's category
     * 2. Per-item customization_options (override same key, or append extra options)
     *
     * @return array{options: array<int, array<string, mixed>>, source: string, matched_rules: array<int, string>}
     */
    public static function resolveForItem(Company $company, CatalogItem $item): array
    {
        $mergedByKey = [];
        $matchedRules = [];
        $itemCat = mb_strtolower(trim((string) ($item->category ?? '')));

        foreach (self::rulesForCompany($company) as $rule) {
            if (empty($rule['enabled'])) {
                continue;
            }
            $matches = $rule['scope'] === 'all'
                || ($rule['scope'] === 'category' && $itemCat !== '' && mb_strtolower(trim((string) $rule['category'])) === $itemCat);

            if (!$matches) {
                continue;
            }

            $matchedRules[] = (string) $rule['name'];
            foreach ($rule['options'] as $opt) {
                $mergedByKey[$opt['key']] = array_merge($opt, ['_source' => 'rule', '_rule_name' => $rule['name']]);
            }
        }

        $itemOptions = self::sanitizeOptions($item->customization_options ?? []);
        foreach ($itemOptions as $opt) {
            $mergedByKey[$opt['key']] = array_merge($opt, ['_source' => 'item']);
        }

        $hasRule = !empty($matchedRules);
        $hasItem = !empty($itemOptions);
        $source = match (true) {
            $hasRule && $hasItem => 'both',
            $hasItem => 'item',
            $hasRule => 'rule',
            default => 'none',
        };

        return [
            'options' => array_values($mergedByKey),
            'source' => $source,
            'matched_rules' => $matchedRules,
        ];
    }
}
