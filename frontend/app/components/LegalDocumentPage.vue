<template>
  <div class="min-h-screen bg-[#F6F7F9] text-[#181A1F]">
    <!-- Top Public Header -->
    <header class="sticky top-0 z-30 border-b border-gray-200/80 bg-white/95 backdrop-blur-xs">
      <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6">
        <NuxtLink to="/login" class="flex items-center gap-3 min-w-0">
          <img src="/app-icon.svg" alt="SmartOra AI" class="h-9 w-9 shrink-0 rounded-xl shadow-sm" />
          <div class="min-w-0">
            <p class="truncate text-sm font-black tracking-tight text-[#181A1F]">SmartOra AI</p>
            <p class="truncate text-[11px] font-bold text-slate-500">
              {{ lang === 'ar' ? 'السياسات القانونية وحماية البيانات' : 'Legal Policies & Data Protection' }}
            </p>
          </div>
        </NuxtLink>

        <div class="flex items-center gap-2">
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-extrabold text-slate-700 hover:bg-slate-50"
            @click="lang = lang === 'ar' ? 'en' : 'ar'"
          >
            <Globe class="h-3.5 w-3.5 text-[#10B981]" />
            <span>{{ lang === 'ar' ? 'English' : 'العربية' }}</span>
          </button>
          <NuxtLink
            to="/login"
            class="rounded-xl bg-[#10B981] px-4 py-1.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669]"
          >
            {{ lang === 'ar' ? 'تسجيل الدخول' : 'Sign In' }}
          </NuxtLink>
        </div>
      </div>
    </header>

    <main :dir="lang === 'ar' ? 'rtl' : 'ltr'" class="mx-auto max-w-5xl px-4 py-8 sm:px-6 sm:py-10 space-y-6">
      <!-- Navigation Tabs -->
      <div class="flex flex-wrap items-center gap-2 rounded-2xl border border-gray-100 bg-white p-2">
        <NuxtLink
          v-for="tab in tabs"
          :key="tab.key"
          :to="tab.path"
          class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-black transition"
          :class="activeTab === tab.key
            ? 'bg-[#10B981] text-white shadow-xs'
            : 'text-slate-600 hover:bg-slate-100'"
        >
          <component :is="tab.icon" class="h-4 w-4 shrink-0" />
          <span>{{ lang === 'ar' ? tab.labelAr : tab.labelEn }}</span>
        </NuxtLink>
      </div>

      <!-- Document Card -->
      <article class="rounded-3xl border border-gray-100 bg-white p-6 shadow-xs sm:p-10 space-y-6">
        <div class="border-b border-gray-100 pb-5">
          <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-black text-emerald-700">
            <ShieldCheck class="h-3.5 w-3.5" />
            <span>{{ lang === 'ar' ? 'وثيقة رسمية معتمدة — SmartOra AI' : 'Official Platform Policy — SmartOra AI' }}</span>
          </span>
          <h1 class="mt-3 text-2xl font-black text-[#181A1F] sm:text-3xl">
            {{ currentDoc.title }}
          </h1>
          <p class="mt-1.5 text-xs font-bold text-slate-400">
            {{ lang === 'ar' ? 'آخر تحديث: 1 ديسمبر 2026' : 'Last Updated: December 1, 2026' }}
          </p>
        </div>

        <section v-for="(sec, idx) in currentDoc.sections" :key="idx" class="space-y-2.5">
          <h2 class="text-base font-black text-[#181A1F]">
            {{ idx + 1 }}. {{ sec.heading }}
          </h2>
          <p class="text-sm leading-7 text-slate-600 whitespace-pre-line">
            {{ sec.body }}
          </p>
          <ul v-if="sec.bullets?.length" class="list-disc space-y-1.5 ps-5 text-sm leading-7 text-slate-600">
            <li v-for="(b, bIdx) in sec.bullets" :key="bIdx">{{ b }}</li>
          </ul>
        </section>
      </article>

      <footer class="flex flex-wrap items-center justify-between gap-3 px-2 text-xs font-bold text-slate-500">
        <p>© {{ new Date().getFullYear() }} SmartOra AI · {{ lang === 'ar' ? 'جميع الحقوق محفوظة' : 'All Rights Reserved' }}</p>
        <div class="flex items-center gap-4">
          <NuxtLink to="/privacy" class="hover:text-[#10B981]">{{ lang === 'ar' ? 'الخصوصية' : 'Privacy Policy' }}</NuxtLink>
          <NuxtLink to="/terms" class="hover:text-[#10B981]">{{ lang === 'ar' ? 'الشروط' : 'Terms of Service' }}</NuxtLink>
          <NuxtLink to="/data-deletion" class="hover:text-[#10B981]">{{ lang === 'ar' ? 'حذف البيانات' : 'Data Deletion' }}</NuxtLink>
        </div>
      </footer>
    </main>
  </div>
</template>

<script setup lang="ts">
import { FileText, Globe, ShieldCheck, Trash2 } from 'lucide-vue-next'

const props = defineProps<{
  initialTab: 'privacy' | 'terms' | 'deletion'
}>()

const lang = ref<'ar' | 'en'>('ar')
const activeTab = computed(() => props.initialTab)

const tabs = [
  { key: 'privacy', path: '/privacy', labelAr: 'سياسة الخصوصية', labelEn: 'Privacy Policy', icon: ShieldCheck },
  { key: 'terms', path: '/terms', labelAr: 'شروط الاستخدام', labelEn: 'Terms of Service', icon: FileText },
  { key: 'deletion', path: '/data-deletion', labelAr: 'حذف بيانات المستخدم', labelEn: 'User Data Deletion', icon: Trash2 },
] as const

interface PolicySection {
  heading: string
  body: string
  bullets?: string[]
}

const docs: Record<'ar' | 'en', Record<'privacy' | 'terms' | 'deletion', { title: string; sections: PolicySection[] }>> = {
  ar: {
    privacy: {
      title: 'سياسة الخصوصية وحماية البيانات',
      sections: [
        {
          heading: 'مقدمة ونطاق التطبيق',
          body: 'تلتزم منصة SmartOra AI بحماية خصوصية بيانات المنشآت التجارية والعيادات وعملائها المتفاعلين عبر قنوات التواصل المربوطة (مثل إنستقرام، فيسبوك ماسنجر، وواتساب) عبر واجهات برمجة التطبيقات الرسمية المعتمدة من Meta.',
        },
        {
          heading: 'البيانات التي نجمعها عبر التكامل مع Meta / Instagram',
          body: 'عند قيام صاحب النشاط بربط حسابه طوعياً عبر تسجيل الدخول الرسمي (Meta OAuth)، يقتصر جمع البيانات على ما يلزم لتشغيل الخدمات المطلوبة:',
          bullets: [
            'معلومات الحساب الأساسي (معرّف الحساب التجاري، اسم المستخدم، ورمز الوصول المشفر).',
            'الرسائل المباشرة الواردة والصادرة والتعليقات على المنشورات بغرض الرد الآلي وخدمة العملاء وتأكيد الطلبات أو المواعيد.',
            'بيانات المنشورات والستوري وإحصاءات التفاعل (المشاهدات، الإعجابات، الوصول، التعليقات) لعرضها في لوحة تحليلات النشاط.',
            'بيانات الطلب أو الحجز التي يقدمها العميل طوعاً أثناء المحادثة (الاسم، رقم الهاتف، العنوان، والمنتجات المختارة).',
          ],
        },
        {
          heading: 'كيف نستخدم البيانات',
          body: 'تُستخدم البيانات حصرياً لتقديم خدمة الرد الذكي، إدارة الكتالوج والطلبات، جدولة المنشورات، وإدارة التعليقات لصاحب الحساب المربوط. لا نبيع ولا نؤجر بيانات المستخدمين أو محادثاتهم لأي طرف ثالث لأغراض إعلانية.',
        },
        {
          heading: 'أمن المعلومات والاحتفاظ بالبيانات',
          body: 'تُعزل بيانات كل منشأة في قاعدة بيانات مفصولة منطقياً، وتُحفظ رموز الوصول عبر اتصالات HTTPS مشفرة. يُحتفظ بالبيانات فقط طوال فترة اشتراك النشاط أو لحين طلب الحذف أو فك ربط القناة.',
        },
        {
          heading: 'حقوق المستخدم والتواصل',
          body: 'يحق لأي مستخدم أو صاحب منشأة طلب الاطلاع على بياناته أو تعديلها أو حذفها نهائياً في أي وقت عبر صفحة حذف البيانات أو من إعدادات القناة بفك الربط.',
        },
      ],
    },
    terms: {
      title: 'شروط الاستخدام واتفاقية الخدمة',
      sections: [
        {
          heading: 'القبول بالشروط',
          body: 'باستخدامك لمنصة SmartOra AI أو ربط قنوات التواصل الاجتماعي الخاصة بمنشأتك بها، فإنك توافق على الالتزام بهذه الشروط وبسياسات المنصات المتصلة، وعلى رأسها سياسات Meta Platform Terms وإرشادات مجتمع Instagram.',
        },
        {
          heading: 'الاستخدام المصرّح به وضوابط الامتثال',
          body: 'يلتزم المشترك باستخدام أدوات النشر والرد الآلي لأغراض تجارية وخدمية مشروعة فقط، ويُحظر استخدام المنصة في:',
          bullets: [
            'إرسال رسائل دعائية عشوائية (Spam) أو مراسلة مستخدمين خارج نافذة الـ 24 ساعة المعتمدة من Meta.',
            'نشر محتوى مخالف للقوانين أو لحقوق الملكية الفكرية أو لسياسات الإعلان في Meta.',
            'محاولة التحايل على حدود النشر اليومية أو إساءة استخدام أذونات الـ API.',
          ],
        },
        {
          heading: 'المسؤولية عن الحسابات والمحتوى',
          body: 'تبقى المنشأة المشتركة مسؤولة بالكامل عن صحة بيانات منتجاتها وخدماتها وأسعارها والردود المخصصة التي تدخلها في إعدادات الذكاء الاصطناعي أو الردود العلنية.',
        },
        {
          heading: 'توفر الخدمة وإنهاء الربط',
          body: 'يجوز لصاحب الحساب فصل ربط قناة إنستقرام أو ماسنجر في أي وقت بضغطة زر من لوحة التحكم، كما يحق لإدارة SmartOra تعليق أي حساب يثبت استخدامه للخدمة في أنشطة مخالفة لسياسات Meta.',
        },
      ],
    },
    deletion: {
      title: 'تعليمات حذف بيانات المستخدم وفك الربط',
      sections: [
        {
          heading: 'فك ربط حساب إنستقرام أو فيسبوك فوراً',
          body: 'يمكن لصاحب المنشأة إيقاف مشاركة البيانات مع SmartOra AI في أي وقت من خلال إحدى الطريقتين:',
          bullets: [
            'من داخل لوحة تحكم SmartOra: انتقل إلى القنوات -> إنستقرام (أو ماسنجر) -> اضغط «فصل الربط»، فيتم مسح رمز الوصول (Access Token) فوراً وإيقاف استقبال الأحداث.',
            'من إعدادات حسابك في فيسبوك/إنستقرام: انتقل إلى الإعدادات والخصوصية -> تطبيقات ومواقع الويب (Business Integrations) -> أزل تطبيق SmartOra AI.',
          ],
        },
        {
          heading: 'طلب مسح كامل السجلات والبيانات',
          body: 'لحذف جميع المحادثات، الطلبات، المنشورات المؤرشفة، وبيانات المنشأة نهائياً من خوادمنا، تواصل مع دعم SmartOra عبر البريد المسجل لإدارة المنشأة وسيُنفذ الحذف الكامل خلال مدة أقصاها 7 أيام عمل مع تأكيد كتابي بإتمام الإزالة.',
        },
      ],
    },
  },
  en: {
    privacy: {
      title: 'Privacy Policy & Data Protection',
      sections: [
        {
          heading: 'Introduction & Scope',
          body: 'SmartOra AI ("Platform") respects the privacy of connected businesses, clinics, and their end customers interacting via official Meta channels (Instagram, Facebook Messenger, and WhatsApp Cloud/Business APIs).',
        },
        {
          heading: 'Information We Collect via Meta Integrations',
          body: 'When a business administrator connects an account through official Meta OAuth Login, SmartOra AI processes only the data strictly required to deliver the enabled features:',
          bullets: [
            'Business account metadata (Instagram Account ID, username, linked Page ID, and access token).',
            'Direct messages and post comments strictly for automated AI customer support, order intake, and appointment booking.',
            'Published media, active stories, and engagement insights (likes, comments, views, reach, saves, shares) displayed inside the business analytics dashboard.',
            'Customer-provided order or appointment details submitted voluntarily during support conversations.',
          ],
        },
        {
          heading: 'How We Use Information',
          body: 'Data is processed solely to provide automated customer replies, catalog management, post/story scheduling, and comment moderation for the authenticated business owner. We never sell, rent, or share user data with third-party data brokers.',
        },
        {
          heading: 'Security & Data Retention',
          body: 'Each business workspace is strictly tenant-isolated. All communications occur over HTTPS. Data is retained only while the business subscription and channel connection remain active or until deletion is requested.',
        },
        {
          heading: 'Your Rights & Contact',
          body: 'Users and business administrators may request access, correction, or permanent deletion of their data at any time via the User Data Deletion page or by disconnecting the channel inside SmartOra AI.',
        },
      ],
    },
    terms: {
      title: 'Terms of Service',
      sections: [
        {
          heading: 'Acceptance of Terms',
          body: 'By accessing SmartOra AI or connecting your social messaging channels, you agree to comply with these Terms of Service as well as Meta Platform Terms and Instagram Community Guidelines.',
        },
        {
          heading: 'Permitted Use & Anti-Spam Compliance',
          body: 'Subscribers must use publishing, comment automation, and messaging tools exclusively for legitimate customer service and commerce workflows. Users are prohibited from:',
          bullets: [
            'Sending unsolicited bulk promotional messages or violating Meta 24-hour messaging window policies.',
            'Publishing unlawful, misleading, or policy-violating content or counterfeit merchandise.',
            'Attempting to bypass official API rate limits or misusing granted permissions.',
          ],
        },
        {
          heading: 'Business Responsibility',
          body: 'Each connected business is solely responsible for the accuracy of its catalog pricing, availability, customer agreements, and custom AI/comment response prompts.',
        },
        {
          heading: 'Termination & Disconnection',
          body: 'Account owners may revoke access and disconnect channels at any time. SmartOra AI reserves the right to suspend accounts that violate Meta anti-spam or safety rules.',
        },
      ],
    },
    deletion: {
      title: 'User Data Deletion Instructions',
      sections: [
        {
          heading: 'Revoke Access Immediately',
          body: 'You can revoke SmartOra AI access to your Instagram or Facebook data at any time using either option:',
          bullets: [
            'Inside SmartOra AI Dashboard: Open Channels -> Instagram (or Messenger) -> click Disconnect to immediately clear stored tokens and stop webhook processing.',
            'Inside Facebook Settings: Go to Settings & Privacy -> Settings -> Business Integrations -> find SmartOra AI and click Remove.',
          ],
        },
        {
          heading: 'Permanent Data Erasure Request',
          body: 'To permanently purge all stored messages, media analytics, orders, and business records from SmartOra AI servers, submit a deletion request from your registered business email to our support team. Complete deletion is processed within 7 business days.',
        },
      ],
    },
  },
}

const currentDoc = computed(() => docs[lang.value][activeTab.value])

useHead(() => ({
  title: `${currentDoc.value.title} — SmartOra AI`,
}))
</script>
