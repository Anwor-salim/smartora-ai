<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">ربط ماسنجر فيسبوك</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">إدارة الرد التلقائي على رسائل صفحة فيسبوك واستقبال الطلبات والتعليقات.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <UiStatusBadge
          v-if="spState.connected"
          :label="`متصل عبر SendPulse${spState.bot_name ? ' • ' + spState.bot_name : ''}`"
          tone="emerald"
          dot
        />
        <UiStatusBadge
          v-else
          :label="state.connection_status === 'connected' ? 'متصل (Meta)' : 'غير متصل'"
          :tone="state.connection_status === 'connected' ? 'emerald' : 'rose'"
          dot
        />
      </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap items-center gap-2 rounded-2xl border border-gray-100 bg-white p-1.5">
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black transition"
        :class="activeTab === 'sendpulse' ? 'bg-[#10B981] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-50'"
        @click="activeTab = 'sendpulse'"
      >
        <span>ربط SendPulse (فيسبوك ماسنجر — بديل Meta)</span>
        <span
          v-if="spState.connected"
          class="rounded-full px-1.5 py-0.5 text-[10px] font-black"
          :class="activeTab === 'sendpulse' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-700'"
        >متصل</span>
      </button>

      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black transition"
        :class="activeTab === 'meta' ? 'bg-[#181A1F] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-50'"
        @click="activeTab = 'meta'"
      >
        <span>الربط الرسمي (Meta Official)</span>
        <span
          v-if="state.connection_status === 'connected'"
          class="rounded-full px-1.5 py-0.5 text-[10px] font-black"
          :class="activeTab === 'meta' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-700'"
        >متصل</span>
      </button>
    </div>

    <div v-if="loading" class="rounded-2xl border border-gray-100 bg-white p-10 text-center text-sm font-bold text-slate-400">
      جاري تحميل إعدادات ماسنجر...
    </div>

    <!-- TAB 1: SendPulse Facebook Messenger Bridge -->
    <div v-else-if="activeTab === 'sendpulse'" class="grid grid-cols-1 gap-5 lg:grid-cols-2">
      <!-- Left: Credentials & Bot Selection -->
      <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div>
            <h3 class="text-base font-black text-[#181A1F]">ربط فيسبوك ماسنجر عبر SendPulse</h3>
            <p class="mt-0.5 text-xs font-medium text-slate-500">
              يستخدم نفس مفاتيح حساب SendPulse (الوكالة أو الخاص) لردود الذكاء الاصطناعي والطلبات على ماسنجر بدون Meta App Review.
            </p>
          </div>
          <UiStatusBadge
            :label="spState.connected ? 'متصل' : 'غير متصل'"
            :tone="spState.connected ? 'emerald' : 'slate'"
            dot
          />
        </div>

        <!-- Credential Mode Toggle -->
        <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-1">
          <button
            type="button"
            class="rounded-lg px-3 py-2 text-xs font-black transition"
            :class="spForm.credential_mode === 'agency' ? 'bg-white text-[#181A1F] shadow-xs' : 'text-slate-500'"
            @click="spForm.credential_mode = 'agency'"
          >
            حساب وكالة موحّد (كل متاجرك)
          </button>
          <button
            type="button"
            class="rounded-lg px-3 py-2 text-xs font-black transition"
            :class="spForm.credential_mode === 'custom' ? 'bg-white text-[#181A1F] shadow-xs' : 'text-slate-500'"
            @click="spForm.credential_mode = 'custom'"
          >
            حساب SendPulse خاص بالمتجر
          </button>
        </div>

        <!-- Agency Mode Info / Super Admin Master Keys -->
        <div v-if="spForm.credential_mode === 'agency'" class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-black text-emerald-900">
              {{ spState.agency_configured ? 'مفاتيح الوكالة الموحّدة مضبوطة وجاهزة ✓' : 'أدخل مفاتيح حساب SendPulse الموحّد مرة واحدة' }}
            </span>
            <span v-if="spState.agency_client_id_masked" class="rounded-md bg-white px-2 py-0.5 font-mono text-[10px] font-bold text-emerald-700" dir="ltr">
              {{ spState.agency_client_id_masked }}
            </span>
          </div>

          <template v-if="spIsSuperAdmin">
            <p class="text-[11px] leading-relaxed text-emerald-800">
              أنت مسجّل كسوبر أدمن — المفاتيح المحفوظة هنا مشتركة تلقائياً بين <strong>ماسنجر فيسبوك</strong> و<strong>إنستقرام</strong> ولكل متاجرك (من SendPulse ← الإعدادات ← <strong>API</strong>).
            </p>
            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
              <div>
                <label class="mb-1 block text-[11px] font-extrabold text-slate-700">SendPulse Client ID (API ID)</label>
                <input
                  v-model="spForm.client_id"
                  type="text"
                  dir="ltr"
                  :placeholder="spState.agency_configured ? 'اتركه فارغاً للإبقاء على الحالي' : 'أدخل API ID من SendPulse'"
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-mono focus:border-[#10B981] focus:outline-none"
                />
              </div>
              <div>
                <label class="mb-1 block text-[11px] font-extrabold text-slate-700">SendPulse Client Secret</label>
                <input
                  v-model="spForm.client_secret"
                  type="password"
                  dir="ltr"
                  :placeholder="spState.agency_configured ? '••••••••••••' : 'أدخل API Secret من SendPulse'"
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-mono focus:border-[#10B981] focus:outline-none"
                />
              </div>
            </div>
          </template>
          <p v-else-if="!spState.agency_configured" class="text-[11px] text-amber-700">
            لم يضبط مدير المنصة مفاتيح الوكالة بعد؛ يمكنك التبديل لخيار «حساب SendPulse خاص بالمتجر» أو التواصل مع الدعم.
          </p>
        </div>

        <!-- Custom Store Credentials -->
        <div v-else class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">SendPulse Client ID *</label>
            <input
              v-model="spForm.client_id"
              type="text"
              dir="ltr"
              placeholder="API ID من إعدادات SendPulse"
              class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-xs font-mono focus:border-[#10B981] focus:outline-none"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">
              SendPulse Client Secret {{ spState.client_secret_masked ? `(${spState.client_secret_masked})` : '*' }}
            </label>
            <input
              v-model="spForm.client_secret"
              type="password"
              dir="ltr"
              placeholder="API Secret من إعدادات SendPulse"
              class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-xs font-mono focus:border-[#10B981] focus:outline-none"
            />
          </div>
        </div>

        <!-- Bot Picker -->
        <div class="space-y-2 border-t border-gray-100 pt-3">
          <div class="flex items-center justify-between">
            <label class="text-xs font-extrabold text-slate-700">بوت ماسنجر فيسبوك المرتبط بهذا المتجر (Bot ID)</label>
            <button
              v-if="spState.has_credentials"
              type="button"
              :disabled="spSyncing"
              class="inline-flex items-center gap-1 text-[11px] font-black text-emerald-700 hover:underline disabled:opacity-50"
              @click="syncSendpulseBots"
            >
              <RefreshCw class="h-3 w-3" :class="spSyncing ? 'animate-spin' : ''" />
              <span>تحديث قائمة البوتات</span>
            </button>
          </div>

          <select
            v-if="spState.bots?.length"
            v-model="spForm.bot_id"
            class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-[#181A1F] focus:border-[#10B981] focus:outline-none"
          >
            <option value="">-- اختر صفحة ماسنجر لهذا المتجر --</option>
            <option v-for="b in spState.bots" :key="b.id" :value="b.id">
              {{ b.name }} {{ b.page_id ? `(Page: ${b.page_id})` : '' }} — {{ b.id }}
            </option>
          </select>

          <input
            v-model="spForm.bot_id"
            type="text"
            dir="ltr"
            placeholder="أو الصق Bot ID مباشرة من SendPulse"
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-mono focus:border-[#10B981] focus:outline-none"
          />
        </div>

        <!-- Toggles -->
        <div class="space-y-2">
          <label class="flex cursor-pointer items-center justify-between rounded-xl border border-gray-200 px-3.5 py-2.5 text-xs font-extrabold text-[#181A1F]">
            <span>تفعيل استقبال والرد على رسائل ماسنجر عبر SendPulse</span>
            <input v-model="spForm.enabled" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
          </label>
          <label class="flex cursor-pointer items-center justify-between rounded-xl border border-gray-200 px-3.5 py-2.5 text-xs font-bold text-slate-700">
            <span>إرسال الرد تلقائياً عبر SendPulse API عند وصول Global Webhook</span>
            <input v-model="spForm.auto_reply_dm" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
          </label>
        </div>

        <div class="flex flex-wrap items-center gap-2 pt-1">
          <button
            type="button"
            :disabled="spSaving"
            class="rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white shadow-xs hover:bg-[#059669] disabled:opacity-60"
            @click="saveSendpulse"
          >
            {{ spSaving ? 'جاري التحقق والحفظ...' : 'حفظ وفحص الاتصال وجلب البوتات' }}
          </button>

          <button
            v-if="spState.connected || spState.bot_id"
            type="button"
            class="rounded-xl bg-rose-50 px-4 py-2.5 text-xs font-black text-rose-600 hover:bg-rose-100"
            @click="disconnectSendpulse"
          >
            فصل SendPulse
          </button>
        </div>

        <p v-if="spState.last_message_at" class="text-[11px] font-bold text-emerald-700">
          آخر رسالة ماسنجر واردة من SendPulse: {{ spState.last_message_at }}
        </p>
      </div>

      <!-- Right: Webhook URLs & Simulator -->
      <div class="space-y-5">
        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
          <h3 class="text-base font-black text-[#181A1F]">روابط Webhook للربط داخل SendPulse</h3>

          <div class="space-y-2">
            <label class="block text-xs font-extrabold text-slate-700">
              1️⃣ رابط Global Webhook الموحّد (يخدم ماسنجر وإنستقرام وكل متاجرك معاً)
            </label>
            <div class="flex gap-2">
              <input
                :value="spState.global_webhook_url"
                readonly
                dir="ltr"
                class="flex-1 rounded-xl border border-gray-200 bg-slate-50 px-3 py-2 text-xs font-mono text-slate-700"
              />
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                @click="copyText(spState.global_webhook_url)"
              >
                <Copy class="h-3.5 w-3.5" />
                <span>نسخ</span>
              </button>
            </div>
            <p class="text-[11px] text-slate-500">
              في SendPulse: ادخل لبوت ماسنجر ← <strong>Bot Settings → Webhooks</strong> ← أضف هذا الرابط لحدث <code>incoming_message</code>، ولا تنسَ إيقاف <strong>Standard reply</strong> الافتراضي في SendPulse حتى لا يرسل رداً مكرراً.
            </p>
          </div>

          <div class="space-y-2 border-t border-gray-100 pt-3">
            <label class="block text-xs font-extrabold text-slate-700">
              2️⃣ رابط Flow API Request (اختياري — للتعليق ← ماسنجر أو التدفقات المخصصة)
            </label>
            <div class="flex gap-2">
              <input
                :value="spState.flow_webhook_url"
                readonly
                dir="ltr"
                class="flex-1 rounded-xl border border-gray-200 bg-slate-50 px-3 py-2 text-xs font-mono text-slate-700"
              />
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                @click="copyText(spState.flow_webhook_url)"
              >
                <Copy class="h-3.5 w-3.5" />
                <span>نسخ</span>
              </button>
            </div>
            <pre class="overflow-x-auto rounded-xl bg-slate-900 p-3 text-[11px] text-emerald-300" dir="ltr">{
  "contact_id": "{{contact_id}}",
  "name": "{{name}}",
  "message": "{{last_message}}"
}</pre>
            <p class="text-[11px] text-slate-500">
              في عنصر <strong>API Request (POST)</strong> داخل SendPulse Flow Builder اربط الاستجابة <code dir="ltr">$.reply</code> بمتغير مثل <code dir="ltr">&#123;&#123;ai_reply&#125;&#125;</code> وأرسله في رسالة ماسنجر.
            </p>
          </div>
        </div>

        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-3">
          <h3 class="text-base font-black text-[#181A1F]">اختبار رد الذكاء الاصطناعي لماسنجر (SendPulse)</h3>
          <input
            v-model="spSimMsg"
            type="text"
            placeholder="مثال: بكم سعر الأكواب؟ أو أريد طلب منتج"
            class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-[#10B981] focus:outline-none"
          />
          <button
            type="button"
            :disabled="spSimulating"
            class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="simulateSendpulse"
          >
            {{ spSimulating ? 'جاري التوليد...' : 'اختبار رد البوت الآن' }}
          </button>
          <div v-if="spSimReply" class="rounded-xl bg-slate-50 p-3.5 text-xs leading-relaxed whitespace-pre-wrap text-[#181A1F]">
            {{ spSimReply }}
          </div>
        </div>
      </div>
    </div>

    <!-- TAB 2: Official Meta Messenger -->
    <div v-else class="grid grid-cols-1 gap-5 lg:grid-cols-2">
      <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-base font-black text-[#181A1F]">الربط الرسمي (تطبيق وتوكن العميل — 3 حقول فقط)</h3>
            <p class="text-xs font-medium text-slate-500">ربط صفحة فيسبوك مباشرة بتوكن دائم وتطبيق العميل.</p>
          </div>
          <a
            v-if="state.is_oauth_configured && state.oauth_url"
            :href="state.oauth_url"
            class="rounded-xl bg-[#10B981] px-3.5 py-2 text-xs font-black text-white hover:bg-[#059669]"
          >
            ربط بنقرة واحدة (OAuth)
          </a>
        </div>

        <div class="space-y-3">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">1️⃣ Facebook Page ID</label>
            <input v-model="credForm.messenger_page_id" type="text" dir="ltr" placeholder="مثال: 109876543210987" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">2️⃣ التوكن الدائم (Page / System User Token)</label>
            <input v-model="credForm.messenger_access_token" type="password" dir="ltr" placeholder="EAA..." class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">3️⃣ App Secret (لتوقيع الـ Webhook)</label>
            <input v-model="credForm.messenger_app_secret" type="password" dir="ltr" placeholder="مفتاح التطبيق السري من Basic Settings" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>

          <details class="rounded-xl border border-gray-200 px-3.5 py-2.5 text-xs">
            <summary class="cursor-pointer font-extrabold text-slate-600 select-none">خيارات إضافية اختيارية (اسم الصفحة / Verify Token)</summary>
            <div class="mt-3 space-y-2.5">
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم الصفحة (يُجلب تلقائياً عند الفحص)</label>
                <input v-model="credForm.messenger_page_name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">Verify Token مخصص</label>
                <input v-model="credForm.messenger_verify_token" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs" />
              </div>
            </div>
          </details>
        </div>

        <ChannelsMetaByoaGuideBox
          :webhook-url="state.webhook_url || ''"
          :verify-token="state.messenger_verify_token || ''"
          channel-label="ماسنجر فيسبوك"
          id-label="Facebook Page ID"
          webhook-fields-hint="messages, messaging_postbacks, feed"
        />

        <div class="flex flex-wrap gap-2">
          <button type="button" class="rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white hover:bg-[#059669]" @click="saveCredentials">
            حفظ وفحص الربط
          </button>
          <button v-if="state.connection_status === 'connected'" type="button" class="rounded-xl bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-600" @click="disconnect">
            فصل الصفحة
          </button>
          <button
            v-if="state.connection_status === 'connected'"
            type="button"
            :disabled="resubscribing"
            class="inline-flex items-center gap-1.5 rounded-xl bg-blue-50 px-4 py-2.5 text-xs font-bold text-blue-700 hover:bg-blue-100 disabled:opacity-60"
            @click="resubscribeWebhook"
          >
            <span>{{ resubscribing ? 'جاري التجديد...' : '🔁 تجديد اشتراك Webhook' }}</span>
          </button>
        </div>
      </div>

      <div class="space-y-5">
        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
          <h3 class="text-base font-black text-[#181A1F]">أتمتة تعليقات فيسبوك (Comment-to-DM)</h3>
          <label class="flex items-center justify-between rounded-xl border border-gray-200 p-3 cursor-pointer">
            <span class="text-xs font-extrabold text-[#181A1F]">إرسال الرد تلقائياً على الخاص عند التعليق</span>
            <input v-model="commentForm.comment_reply_enabled" type="checkbox" class="h-5 w-5 accent-[#10B981]" />
          </label>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">كلمات مفتاحية (اختياري)</label>
            <input v-model="commentForm.comment_keywords" type="text" placeholder="السعر، التفاصيل، حجز" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الرد العام أسفل التعليق</label>
            <input v-model="commentForm.comment_public_reply" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <button type="button" class="rounded-xl bg-[#1F2227] px-4 py-2 text-xs font-bold text-white" @click="saveComments">
            حفظ إعدادات التعليقات
          </button>
        </div>

        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-3">
          <h3 class="text-base font-black text-[#181A1F]">محاكاة رد ماسنجر</h3>
          <input v-model="simMsg" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          <button type="button" class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white" @click="simulate">
            اختبار الرد
          </button>
          <div v-if="simReply" class="rounded-xl bg-slate-50 p-3 text-xs whitespace-pre-wrap text-[#181A1F]">{{ simReply }}</div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { Copy, RefreshCw } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const route = useRoute()
const { request, extractErrorMessage } = useApi()
const toast = useToast()

const activeTab = ref<'sendpulse' | 'meta'>('sendpulse')
const loading = ref(true)
const resubscribing = ref(false)
const state = ref<any>({})
const credForm = ref({ messenger_page_id: '', messenger_page_name: '', messenger_access_token: '', messenger_verify_token: '', messenger_app_secret: '' })
const commentForm = ref({ comment_reply_enabled: false, comment_keywords: '', comment_public_reply: '' })
const simMsg = ref('ما هي المنتجات والأسعار المتوفرة لديكم؟')
const simReply = ref('')

// SendPulse Messenger state
const spState = ref<any>({})
const spIsSuperAdmin = ref(false)
const spSaving = ref(false)
const spSyncing = ref(false)
const spSimulating = ref(false)
const spSimMsg = ref('ما هي المنتجات والأسعار المتوفرة لديكم؟')
const spSimReply = ref('')
const spForm = ref({
  credential_mode: 'agency' as 'agency' | 'custom',
  client_id: '',
  client_secret: '',
  bot_id: '',
  enabled: true,
  auto_reply_dm: true,
})

const applyPayload = (res: any) => {
  state.value = res
  credForm.value = {
    messenger_page_id: res.messenger_page_id || '',
    messenger_page_name: res.messenger_page_name || '',
    messenger_access_token: res.messenger_access_token || '',
    messenger_verify_token: res.messenger_verify_token || '',
    messenger_app_secret: res.messenger_app_secret || '',
  }
  commentForm.value = {
    comment_reply_enabled: Boolean(res.comment_reply_enabled),
    comment_keywords: res.comment_keywords || '',
    comment_public_reply: res.comment_public_reply || '',
  }
}

const applySendpulsePayload = (res: any) => {
  const sp = res?.sendpulse || {}
  spState.value = sp
  if (typeof res?.is_super_admin === 'boolean') {
    spIsSuperAdmin.value = res.is_super_admin
  }
  spForm.value = {
    credential_mode: sp.credential_mode === 'custom' ? 'custom' : 'agency',
    client_id: sp.credential_mode === 'custom' ? (sp.client_id || '') : '',
    client_secret: '',
    bot_id: sp.bot_id || '',
    enabled: sp.connected ? true : Boolean(sp.enabled ?? true),
    auto_reply_dm: Boolean(sp.auto_reply_dm ?? true),
  }
}

const loadStatus = async () => {
  loading.value = true
  try {
    const [metaRes, spRes] = await Promise.allSettled([
      request('/company/channels/messenger'),
      request('/company/channels/messenger/sendpulse'),
    ])
    if (metaRes.status === 'fulfilled') {
      applyPayload(metaRes.value)
    }
    if (spRes.status === 'fulfilled') {
      applySendpulsePayload(spRes.value)
    }
    if (state.value?.connection_status === 'connected' && !spState.value?.connected) {
      activeTab.value = 'meta'
    } else {
      activeTab.value = 'sendpulse'
    }
  } catch (err: any) {
    toast.error('تعذر تحميل البيانات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const copyText = async (value: string) => {
  if (!value) return
  try {
    await navigator.clipboard.writeText(value)
    toast.success('تم النسخ بنجاح')
  } catch {
    toast.warning('تعذر النسخ التلقائي — يرجى النسخ يدوياً')
  }
}

const saveSendpulse = async () => {
  spSaving.value = true
  try {
    const res = await request<any>('/company/channels/messenger/sendpulse/credentials', {
      method: 'POST',
      body: spForm.value,
    })
    applySendpulsePayload(res)
    toast.success(res.message || 'تم حفظ إعدادات SendPulse بنجاح')
  } catch (err: any) {
    toast.error('فشل حفظ إعدادات SendPulse', extractErrorMessage(err))
  } finally {
    spSaving.value = false
  }
}

const syncSendpulseBots = async () => {
  spSyncing.value = true
  try {
    const res = await request<any>('/company/channels/messenger/sendpulse/sync-bots', { method: 'POST' })
    applySendpulsePayload(res)
    toast.success(res.message || 'تم تحديث قائمة البوتات')
  } catch (err: any) {
    toast.error('تعذر تحديث البوتات', extractErrorMessage(err))
  } finally {
    spSyncing.value = false
  }
}

const disconnectSendpulse = async () => {
  try {
    const res = await request<any>('/company/channels/messenger/sendpulse/disconnect', { method: 'POST' })
    applySendpulsePayload(res)
    toast.warning(res.message || 'تم فصل SendPulse')
  } catch (err: any) {
    toast.error('تعذر الفصل', extractErrorMessage(err))
  }
}

const simulateSendpulse = async () => {
  spSimulating.value = true
  try {
    const res = await request<any>('/company/channels/messenger/sendpulse/simulate', {
      method: 'POST',
      body: { message: spSimMsg.value },
    })
    spSimReply.value = res.reply || ''
  } catch (err: any) {
    toast.error('فشلت المحاكاة', extractErrorMessage(err))
  } finally {
    spSimulating.value = false
  }
}

const saveCredentials = async () => {
  try {
    const res = await request<any>('/company/channels/messenger/credentials', { method: 'POST', body: credForm.value })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('فشل التحقق', extractErrorMessage(err))
  }
}

const disconnect = async () => {
  try {
    const res = await request<any>('/company/channels/messenger/disconnect', { method: 'POST' })
    applyPayload(res)
    toast.warning(res.message)
  } catch (err: any) {
    toast.error('تعذر الفصل', extractErrorMessage(err))
  }
}

const resubscribeWebhook = async () => {
  resubscribing.value = true
  try {
    const res = await request<any>('/company/channels/messenger/resubscribe', { method: 'POST' })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('فشل تجديد الاشتراك', extractErrorMessage(err))
  } finally {
    resubscribing.value = false
  }
}

const saveComments = async () => {
  try {
    const res = await request<any>('/company/channels/messenger/comments', { method: 'PUT', body: commentForm.value })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  }
}

const simulate = async () => {
  try {
    const res = await request<any>('/company/channels/messenger/simulate', { method: 'POST', body: { message: simMsg.value } })
    simReply.value = res.reply || ''
  } catch (err: any) {
    toast.error('فشلت المحاكاة', extractErrorMessage(err))
  }
}

onMounted(async () => {
  if (!useAuth().hasChannel('messenger')) {
    toast.warning('قناة ماسنجر غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons', { replace: true })
    return
  }
  if (route.query.oauth === 'success') toast.success('تم ربط صفحة ماسنجر فيسبوك بنجاح!')
  if (route.query.oauth === 'error') toast.error('فشل الربط', String(route.query.message || ''))
  loadStatus()
})
</script>
