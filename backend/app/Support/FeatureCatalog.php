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
            'dental_records' => [
                'key' => 'dental_records',
                'label' => 'ملفات المراجعين وجلسات الأسنان',
                'desc' => 'سجل المراجع الطبي، خطط العلاج متعددة الجلسات، المرفقات والأشعة، ومتابعة الدفعات',
            ],
            'stadium_booking' => [
                'key' => 'stadium_booking',
                'label' => 'إدارة حجز الملاعب',
                'desc' => 'إدارة الملاعب وجدول الساعات اليومي، حجز ساعة أو ساعتين متتاليتين، الحجز الدائم الشهري، وبوابة الملعب',
            ],
            'entry_vouchers' => [
                'key' => 'entry_vouchers',
                'label' => 'سندات الدخول ودفع الدخولية',
                'desc' => 'معالجة دفع الدخولية للمواعيد المؤكدة واحتساب العربون وإصدار سند دخولية قابل للطباعة',
            ],
            'cashbox' => [
                'key' => 'cashbox',
                'label' => 'الصندوق والمحاسبة',
                'desc' => 'تسجيل مقبوضات الحجوزات وسندات الدخول والمصروفات مع تتبع المستخدم المستلم للمحاسب',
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
            'catalog' => [
                'key' => 'catalog',
                'label' => 'كتالوج المنتجات والخدمات',
                'desc' => 'إدارة المنتجات والخدمات والأسعار الدقيقة ليجيب البوت ويحسب إجمالي الطلبات تلقائياً',
            ],
            'reminders' => [
                'key' => 'reminders',
                'label' => 'التذكيرات التلقائية والمتابعة',
                'desc' => 'تذكير تلقائي قبل المواعيد بـ 24 ساعة وساعتين ومتابعة المحادثات المتوقفة',
            ],
            'feedback' => [
                'key' => 'feedback',
                'label' => 'تقييم رضا العملاء (Google Maps)',
                'desc' => 'إرسال تقييم تلقائي بعد إغلاق الخدمة، توجيه التقييم العالي لـ Google Maps وتنبيه الإدارة للسلبي',
            ],
            'voice_notes' => [
                'key' => 'voice_notes',
                'label' => 'فهم الرسائل الصوتية (واتساب)',
                'desc' => 'تحويل رسائل العملاء الصوتية في الواتساب إلى نص تلقائياً والرد عليها بالذكاء الاصطناعي',
            ],
            'social_publishing' => [
                'key' => 'social_publishing',
                'label' => 'النشر والتسويق عبر Buffer',
                'desc' => 'ربط حساب Buffer ونشر وجدولة منتجات المتجر على إنستقرام وفيسبوك وتيك توك وX ولينكدإن بالذكاء الاصطناعي',
            ],
        ];
    }

    public static function industries(): array
    {
        return [
            'clinic' => [
                'key' => 'clinic',
                'label' => 'عيادات ومستشفيات وصالونات',
                'channels' => ['whatsapp'],
                'modules' => ['appointments'],
            ],
            'dental' => [
                'key' => 'dental',
                'label' => 'عيادات ومراكز الأسنان',
                'channels' => ['whatsapp'],
                'modules' => ['appointments', 'dental_records', 'complaints', 'leads', 'reminders'],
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
            'stadium' => [
                'key' => 'stadium',
                'label' => 'ملاعب رياضية وصالات',
                'channels' => ['whatsapp', 'instagram'],
                'modules' => ['stadium_booking', 'leads', 'complaints'],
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
