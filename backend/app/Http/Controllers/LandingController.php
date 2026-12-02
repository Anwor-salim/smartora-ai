<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\SystemNotification;
use App\Models\User;
use App\Support\FeatureCatalog;
use App\Support\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LandingController extends Controller
{
    public static function getPlans(): array
    {
        return [
            'free_trial' => [
                'key' => 'free_trial',
                'name' => 'الباقة التجريبية',
                'tier_range' => 'عيادة واحدة · 30 يوماً',
                'duration_label' => 'شهر واحد مجاناً (للتجربة)',
                'duration_days' => 30,
                'min_clinics' => 1,
                'max_clinics' => 1,
                'default_clinics' => 1,
                'monthly_price' => 0,
                'original_per_clinic' => 15,
                'offer_per_clinic' => 0,
                'invoice_discount' => 0,
                'price_display' => 'مجاناً',
                'price_unit' => 'لأول 30 يوماً',
                'per_month_note' => 'عيادة واحدة — بدون رسوم تأسيس',
                'discount_badge' => 'عرض البداية · شهر مجاناً',
                'extra_discount_badge' => null,
                'savings_text' => 'اختبر النظام بالكامل قبل الاشتراك الفعلي',
                'highlighted' => false,
                'vip' => false,
                'cta' => 'ابدأ شهرك المجاني',
                'features' => [
                    'تفعيل البوت الذكي 24/7 لعيادة واحدة',
                    'ربط قناة واحدة (واتساب QR أو إنستقرام)',
                    'نظام حجز المواعيد الأساسي + محاكي مباشر للبوت',
                    'رفع قائمة أسعار واحدة (PDF / Excel / CSV)',
                ],
            ],
            'clinics_1_5' => [
                'key' => 'clinics_1_5',
                'name' => 'باقة العيادات',
                'tier_range' => '1 – 5 عيادات مع بعض',
                'duration_label' => 'السعر الأصلي $15 لكل عيادة',
                'duration_days' => 30,
                'min_clinics' => 1,
                'max_clinics' => 5,
                'default_clinics' => 3,
                'monthly_price' => 10,
                'original_per_clinic' => 15,
                'offer_per_clinic' => 10,
                'invoice_discount' => 0,
                'price_display' => '$10',
                'price_unit' => '/ عيادة شهرياً',
                'per_month_note' => 'عرض خاص $10 بدلاً من $15 لكل عيادة',
                'discount_badge' => 'توفير $5 لكل عيادة شهرياً',
                'extra_discount_badge' => null,
                'savings_text' => 'مثال 5 عيادات: $50 شهرياً بدلاً من $75 (توفير $25)',
                'highlighted' => false,
                'vip' => false,
                'cta' => 'اختر باقة 1 – 5 عيادات',
                'features' => [
                    'ربط من 1 إلى 5 عيادات معاً بإدارة منظمة',
                    'ربط جميع القنوات (واتساب + إنستقرام + ماسنجر)',
                    'حجز المواعيد الذكي وجدول الأطباء والورديات',
                    'مزامنة فورية مع Google Sheets + تذكيرات قبل الموعد',
                    'استقبال الطلبات والشكاوى وإيصالات التحويل',
                ],
            ],
            'clinics_1_10' => [
                'key' => 'clinics_1_10',
                'name' => 'باقة المراكز والتوسع',
                'tier_range' => '1 – 10 عيادات مع بعض',
                'duration_label' => 'تغطية شاملة حتى 10 عيادات',
                'duration_days' => 30,
                'min_clinics' => 1,
                'max_clinics' => 10,
                'default_clinics' => 8,
                'monthly_price' => 10,
                'original_per_clinic' => 15,
                'offer_per_clinic' => 10,
                'invoice_discount' => 5,
                'price_display' => '$10',
                'price_unit' => '/ عيادة شهرياً',
                'per_month_note' => '$10 للعيادة + خصم $5 من إجمالي الفاتورة',
                'discount_badge' => 'الأكثر طلباً · خصم -$5 إجمالي',
                'extra_discount_badge' => 'ينقص $5 من الإجمالي الشهري',
                'savings_text' => 'مثال 10 عيادات: $95 شهرياً بدلاً من $150 (توفير $55)',
                'highlighted' => true,
                'vip' => false,
                'cta' => 'اختر باقة 1 – 10 عيادات',
                'features' => [
                    'كافة ميزات باقة 1–5 عيادات مع دعم حتى 10 عيادات',
                    'خصم إضافي ثابت -$5 يُطرح من إجمالي الفاتورة الشهرية',
                    'تفريغ الرسائل الصوتية وقراءة الصور والملفات بالذكاء الاصطناعي',
                    'محرك التقييمات التلقائي بعد الزيارة لرفع تقييم Google Maps',
                    'إدارة منشورات وستوري وتعليقات إنستقرام والرد في الخاص',
                    'أولوية في الدعم الفني وتحويل الحالات الحرجة للموظف',
                ],
            ],
            'clinics_10_plus' => [
                'key' => 'clinics_10_plus',
                'name' => 'باقة المجمعات والنخبة',
                'tier_range' => '+10 عيادات (11 فأكثر)',
                'duration_label' => 'للمجمعات الطبية والمستشفيات',
                'duration_days' => 30,
                'min_clinics' => 11,
                'max_clinics' => 100,
                'default_clinics' => 12,
                'monthly_price' => 10,
                'original_per_clinic' => 15,
                'offer_per_clinic' => 10,
                'invoice_discount' => 7,
                'price_display' => '$10',
                'price_unit' => '/ عيادة شهرياً',
                'per_month_note' => '$10 للعيادة + خصم $7 من إجمالي الفاتورة',
                'discount_badge' => 'باقة النخبة VIP · خصم -$7 إجمالي',
                'extra_discount_badge' => 'ينقص $7 من الإجمالي الشهري',
                'savings_text' => 'مثال 12 عيادة: $113 شهرياً بدلاً من $180 (توفير $67)',
                'highlighted' => false,
                'vip' => true,
                'cta' => 'اختر باقة +10 عيادات',
                'features' => [
                    'عدد مفتوح من العيادات والفروع (11 عيادة فأكثر)',
                    'خصم VIP مباشر -$7 يُطرح من إجمالي الفاتورة الشهرية',
                    'لوحة قيادة مركزية للتبديل الفوري بين جميع العيادات',
                    'تخصيص شخصية البوت (Custom AI Prompt) وتهيئة المعرفة مجاناً',
                    'تقارير أداء شاملة للعيادات والأطباء وتصدير كشوفات CSV',
                    'مدير حساب مخصص وأولوية قصوى في الدعم والتشغيل 24/7',
                ],
            ],
        ];
    }

    public function resolveSalesWhatsapp(): string
    {
        $raw = env('SALES_WHATSAPP_NUMBER');

        if (! $raw) {
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('users')) {
                    $raw = User::where('role', 'super_admin')->value('phone');
                }
            } catch (\Throwable) {
                $raw = null;
            }
        }

        return PhoneNormalizer::normalize($raw ?: '967771314738', '967') ?? '967771314738';
    }

    public function index(Request $request): View
    {
        $plans = self::getPlans();
        $requestedPlan = (string) $request->query('plan', 'free_trial');
        $selectedPlan = array_key_exists($requestedPlan, $plans) ? $requestedPlan : 'free_trial';

        return view('landing', [
            'plans' => $plans,
            'salesWhatsapp' => $this->resolveSalesWhatsapp(),
            'selectedPlan' => $selectedPlan,
            'scrollToRegister' => false,
            'industries' => array_values(FeatureCatalog::industries()),
            'channels' => array_values(FeatureCatalog::channels()),
            'modules' => array_values(FeatureCatalog::modules()),
            'countries' => PhoneNormalizer::countries(),
        ]);
    }

    public function registerPage(Request $request): View
    {
        $plans = self::getPlans();
        $requestedPlan = (string) $request->query('plan', 'free_trial');
        $selectedPlan = array_key_exists($requestedPlan, $plans) ? $requestedPlan : 'free_trial';

        return view('landing', [
            'plans' => $plans,
            'salesWhatsapp' => $this->resolveSalesWhatsapp(),
            'selectedPlan' => $selectedPlan,
            'scrollToRegister' => true,
            'industries' => array_values(FeatureCatalog::industries()),
            'channels' => array_values(FeatureCatalog::channels()),
            'modules' => array_values(FeatureCatalog::modules()),
            'countries' => PhoneNormalizer::countries(),
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'min:2', 'max:150'],
            'owner_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone_country_code' => ['nullable', 'string', 'max:8'],
            'phone' => ['required', 'string', 'min:6', 'max:30'],
            'whatsapp_country_code' => ['nullable', 'string', 'max:8'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'industry_type' => ['nullable', 'string', Rule::in(FeatureCatalog::validIndustryKeys())],
            'subscription_plan' => ['required', 'in:free_trial,clinics_1_5,clinics_1_10,clinics_10_plus,3_months,6_months,yearly'],
            'clinics_count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'company_name.required' => 'يرجى إدخال اسم الشركة أو المتجر.',
            'owner_name.required' => 'يرجى إدخال اسم المسؤول.',
            'email.required' => 'يرجى إدخال البريد الإلكتروني.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
            'email.unique' => 'هذا البريد الإلكتروني مسجل مسبقاً.',
            'phone.required' => 'يرجى إدخال رقم الهاتف للتواصل.',
            'phone.min' => 'يرجى إدخال رقم هاتف صحيح.',
            'subscription_plan.required' => 'يرجى اختيار الباقة المطلوبة.',
            'password.required' => 'يرجى إدخال كلمة المرور.',
            'password.min' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
        ]);

        $cleanPhone = PhoneNormalizer::normalize(
            $validated['phone'],
            $validated['phone_country_code'] ?? null
        );
        if (! $cleanPhone || strlen($cleanPhone) < 8 || strlen($cleanPhone) > 15) {
            throw ValidationException::withMessages([
                'phone' => 'يرجى إدخال رقم هاتف صحيح مع رمز الدولة.',
            ]);
        }

        $cleanWhatsapp = PhoneNormalizer::normalize(
            $validated['whatsapp_number'] ?? null,
            $validated['whatsapp_country_code'] ?? null
        );
        if ($cleanWhatsapp !== null && (strlen($cleanWhatsapp) < 8 || strlen($cleanWhatsapp) > 15)) {
            throw ValidationException::withMessages([
                'whatsapp_number' => 'يرجى إدخال رقم واتساب صحيح مع رمز الدولة.',
            ]);
        }

        if ($cleanWhatsapp !== null && Company::where('whatsapp_number', $cleanWhatsapp)->exists()) {
            throw ValidationException::withMessages([
                'whatsapp_number' => 'رقم الواتساب هذا مسجل مسبقاً لمنشأة أخرى.',
            ]);
        }

        $plans = self::getPlans();
        $planMeta = $plans[$validated['subscription_plan']] ?? $plans['free_trial'];
        $cleanEmail = strtolower(trim($validated['email']));
        $industry = $validated['industry_type'] ?? 'custom';
        $preset = FeatureCatalog::presetFor($industry);

        $result = DB::transaction(function () use ($validated, $cleanPhone, $cleanWhatsapp, $cleanEmail, $planMeta, $industry, $preset) {
            $baseSlug = Str::slug($validated['company_name']) ?: ('company-' . Str::lower(Str::random(6)));
            $slug = $baseSlug;
            $counter = 2;
            while (Company::where('slug', $slug)->exists()) {
                $slug = $baseSlug . '-' . $counter;
                $counter++;
            }

            $company = Company::create([
                'name' => trim($validated['company_name']),
                'slug' => $slug,
                'industry_type' => $industry,
                'enabled_channels' => $preset['channels'],
                'enabled_modules' => $preset['modules'],
                'phone' => $cleanPhone,
                'whatsapp_number' => $cleanWhatsapp,
                'email' => $cleanEmail,
                'status' => 'pending',
                'subscription_plan' => $validated['subscription_plan'],
                'subscription_starts_at' => null,
                'subscription_expires_at' => null,
                'settings' => [
                    'registered_via' => 'landing',
                    'clinics_count' => !empty($validated['clinics_count']) ? (int) $validated['clinics_count'] : ($planMeta['default_clinics'] ?? 1),
                    'registration_notes' => !empty($validated['notes']) ? trim($validated['notes']) : null,
                ],
            ]);

            $user = User::create([
                'company_id' => $company->id,
                'name' => trim($validated['owner_name']),
                'email' => $cleanEmail,
                'password' => Hash::make($validated['password']),
                'role' => 'company_admin',
                'phone' => $cleanPhone,
                'status' => 'inactive',
            ]);

            $clinicsNote = !empty($validated['clinics_count']) ? " ({$validated['clinics_count']} عيادات/فروع)" : '';

            SystemNotification::create([
                'company_id' => $company->id,
                'title' => 'طلب تسجيل شركة جديدة بانتظار التفعيل',
                'message' => "سجلت المنشأة \"{$company->name}\" ({$user->email}) على باقة ({$planMeta['name']}){$clinicsNote} وتنتظر مراجعة وتفعيل الإدارة.",
                'type' => 'warning',
                'is_read' => false,
            ]);

            return compact('company', 'user');
        });

        return redirect()
            ->to(url('/#register'))
            ->with('registration_success', [
                'company_name' => $result['company']->name,
                'email' => $result['user']->email,
                'plan_label' => $planMeta['name'],
            ]);
    }
}
