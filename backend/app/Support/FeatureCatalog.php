<?php

namespace App\Support;

class FeatureCatalog
{
    public static function channels(): array
    {
        return [
            'whatsapp' => [
                'key' => 'whatsapp',
                'label' => 'ربط الواتساب',
                'desc' => 'الرد الآلي عبر واتساب (QR أو Meta Cloud API)',
            ],
            'instagram' => [
                'key' => 'instagram',
                'label' => 'ربط إنستقرام',
                'desc' => 'رسائل الخاص (DM) والرد التلقائي على التعليقات',
            ],
            'messenger' => [
                'key' => 'messenger',
                'label' => 'ربط ماسنجر فيسبوك',
                'desc' => 'رسائل صفحة فيسبوك والرد على تعليقات المنشورات',
            ],
        ];
    }

    public static function modules(): array
    {
        return [
            'appointments' => [
                'key' => 'appointments',
                'label' => 'إدارة الحجوزات والمواعيد',
                'desc' => 'حجز تلقائي، سعة يومية، ترحيل أيام، ومزامنة Google Sheets',
            ],
            'orders' => [
                'key' => 'orders',
                'label' => 'إدارة الطلبات والمبيعات',
                'desc' => 'استقبال طلبات الشراء من البوت ومتابعة حالات التجهيز والتوصيل مع إشعار العميل',
            ],
            'complaints' => [
                'key' => 'complaints',
                'label' => 'إدارة الشكاوى والتذاكر',
                'desc' => 'التقاط شكاوى العملاء تلقائياً بإصدار رقم تذكرة وإشعار العميل عند الحل',
            ],
            'leads' => [
                'key' => 'leads',
                'label' => 'العملاء المحتملون (Leads)',
                'desc' => 'جمع بيانات المهتمين وطلبات عروض الأسعار وإدارتها كمبيعات Mini-CRM',
            ],
        ];
    }

    public static function industries(): array
    {
        return [
            'clinic' => [
                'key' => 'clinic',
                'label' => 'عيادات ومستشفيات وصالونات',
                'channels' => ['whatsapp', 'instagram'],
                'modules' => ['appointments', 'complaints'],
            ],
            'hotel' => [
                'key' => 'hotel',
                'label' => 'فنادق ومنتجعات وشقق فندقية',
                'channels' => ['whatsapp', 'instagram', 'messenger'],
                'modules' => ['appointments', 'complaints', 'leads'],
            ],
            'store' => [
                'key' => 'store',
                'label' => 'متاجر إلكترونية ومبيعات',
                'channels' => ['whatsapp', 'instagram', 'messenger'],
                'modules' => ['orders', 'complaints'],
            ],
            'restaurant' => [
                'key' => 'restaurant',
                'label' => 'مطاعم وكافيهات',
                'channels' => ['whatsapp', 'instagram'],
                'modules' => ['orders', 'complaints'],
            ],
            'real_estate' => [
                'key' => 'real_estate',
                'label' => 'عقارات ومقاولات',
                'channels' => ['whatsapp', 'instagram'],
                'modules' => ['leads', 'appointments'],
            ],
            'services' => [
                'key' => 'services',
                'label' => 'شركات خدمات وصيانة واستشارات',
                'channels' => ['whatsapp', 'instagram'],
                'modules' => ['appointments', 'leads', 'complaints'],
            ],
            'academy' => [
                'key' => 'academy',
                'label' => 'أكاديميات ومعاهد تدريب',
                'channels' => ['whatsapp', 'instagram', 'messenger'],
                'modules' => ['leads', 'orders'],
            ],
            'custom' => [
                'key' => 'custom',
                'label' => 'مجال مخصص',
                'channels' => ['whatsapp'],
                'modules' => [],
            ],
        ];
    }

    public static function toArray(): array
    {
        return [
            'channels' => array_values(self::channels()),
            'modules' => array_values(self::modules()),
            'industries' => array_values(self::industries()),
        ];
    }

    public static function validChannelKeys(): array
    {
        return array_keys(self::channels());
    }

    public static function validModuleKeys(): array
    {
        return array_keys(self::modules());
    }

    public static function validIndustryKeys(): array
    {
        return array_keys(self::industries());
    }

    public static function presetFor(string $industry): array
    {
        $all = self::industries();

        return $all[$industry] ?? $all['custom'];
    }
}
