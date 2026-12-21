<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">متجر إنستقرام والرد الآلي</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          إدارة الربط الرسمي، النشر والجدولة مع ربط المنتجات، أتمتة التعليقات والستوري، وتحليلات المبيعات.
        </p>
      </div>
      <UiStatusBadge
        :label="state.connection_status === 'connected' ? 'متصل (Meta)' : (spState.connected ? 'متصل (SendPulse)' : 'غير متصل')"
        :tone="(state.connection_status === 'connected' || spState.connected) ? 'emerald' : 'rose'"
        dot
      />
    </div>

    <!-- Top Switcher Tabs -->
    <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-bold sm:text-sm">
        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'sendpulse' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'sendpulse'; loadSendpulse()"
        >
          <Zap class="h-4 w-4 text-emerald-600" />
          <span>ربط SendPulse (خاص إنستقرام — بديل Meta)</span>
          <span
            v-if="spState.connected"
            class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-black text-emerald-700"
          >
            متصل
          </span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'connect' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'connect'"
        >
          <Instagram class="h-4 w-4" />
          <span>الربط الرسمي عبر Meta (للمستقبل)</span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'posts' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'posts'; loadPosts()"
        >
          <CalendarPlus class="h-4 w-4" />
          <span>نشر وجدولة المنشورات والستوري</span>
          <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-black text-emerald-700">{{ posts.length }}</span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'analytics' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'analytics'; loadAnalytics()"
        >
          <BarChart3 class="h-4 w-4" />
          <span>تحليلات المبيعات لكل منشور</span>
        </button>
      </div>
    </div>

    <div v-if="loading" class="rounded-2xl border border-gray-100 bg-white p-10 text-center text-sm font-bold text-slate-400">
      جاري تحميل إعدادات انستقرام...
    </div>

    <!-- ==================== TAB 0: SENDPULSE INSTAGRAM DM BRIDGE ==================== -->
    <div v-else-if="activeTab === 'sendpulse'" class="grid grid-cols-1 gap-5 lg:grid-cols-2">
      <!-- Left: Credentials & Bot Mapping -->
      <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-base font-black text-[#181A1F]">ربط SendPulse لخاص وتعليقات إنستقرام</h3>
            <p class="mt-0.5 text-xs text-slate-500">
              اربط حتى 10+ متاجر بحساب SendPulse واحد واستقبل رسائل الخاص والتعليقات داخل محرك الذكاء الاصطناعي ولوحة الطلبات.
            </p>
          </div>
          <span
            class="rounded-full px-3 py-1 text-[11px] font-black"
            :class="spState.connected ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
          >
            {{ spState.connected ? 'متصل ومفعّل' : 'غير مفعّل' }}
          </span>
        </div>

        <!-- Credential Mode Switcher -->
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
          <button
            type="button"
            class="rounded-xl border p-3 text-right transition"
            :class="spForm.credential_mode === 'agency' ? 'border-[#10B981] bg-emerald-50/70' : 'border-gray-200 bg-white hover:border-gray-300'"
            @click="spForm.credential_mode = 'agency'"
          >
            <p class="text-xs font-black text-[#181A1F]">حساب الوكالة الموحّد (مُوصى به)</p>
            <p class="mt-0.5 text-[11px] text-slate-500">حساب SendPulse واحد يخدم جميع المتاجر عبر رقم البوت فقط</p>
          </button>

          <button
            type="button"
            class="rounded-xl border p-3 text-right transition"
            :class="spForm.credential_mode === 'custom' ? 'border-[#10B981] bg-emerald-50/70' : 'border-gray-200 bg-white hover:border-gray-300'"
            @click="spForm.credential_mode = 'custom'"
          >
            <p class="text-xs font-black text-[#181A1F]">حساب SendPulse خاص بالمتجر</p>
            <p class="mt-0.5 text-[11px] text-slate-500">مفاتيح Client ID وSecret مستقلة لهذا المتجر فقط</p>
          </button>
        </div>

        <!-- Agency Mode Info / Super Admin Inputs -->
        <div v-if="spForm.credential_mode === 'agency'" class="space-y-3 rounded-xl border border-slate-100 bg-slate-50/80 p-3.5">
          <div class="flex items-center justify-between text-xs">
            <span class="font-extrabold text-slate-700">حالة مفاتيح حساب الوكالة الموحّد:</span>
            <span
              class="rounded-md px-2 py-0.5 text-[10px] font-black"
              :class="spState.agency_configured ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
            >
              {{ spState.agency_configured ? `مضبوطة (${spState.agency_client_id_masked})` : 'غير مضبوطة بعد' }}
            </span>
          </div>

          <template v-if="spIsSuperAdmin">
            <p class="text-[11px] text-slate-500">
              بصفتك السوبر أدمن، أدخل مفاتيح حسابك في SendPulse مرة واحدة (من <strong>Account Settings → API</strong>) لتصبح متاحة لكل المتاجر:
            </p>
            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
              <div>
                <label class="mb-1 block text-[11px] font-extrabold text-slate-700">SendPulse Client ID (ID)</label>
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

        <!-- Bot Picker (multi-store mapping) -->
        <div class="space-y-2 border-t border-gray-100 pt-3">
          <div class="flex items-center justify-between">
            <label class="text-xs font-extrabold text-slate-700">بوت إنستقرام المرتبط بهذا المتجر (Bot ID)</label>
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
            <option value="">-- اختر حساب إنستقرام لهذا المتجر --</option>
            <option v-for="b in spState.bots" :key="b.id" :value="b.id">
              {{ b.name }} {{ b.username ? `(@${b.username})` : '' }} — {{ b.id }}
            </option>
          </select>

          <input
            v-model="spForm.bot_id"
            type="text"
            dir="ltr"
            placeholder="أو الصق Bot ID مباشرة من SendPulse (مثال: 64a1b2c3...)"
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-mono focus:border-[#10B981] focus:outline-none"
          />
        </div>

        <!-- Toggles -->
        <div class="space-y-2">
          <label class="flex cursor-pointer items-center justify-between rounded-xl border border-gray-200 px-3.5 py-2.5 text-xs font-extrabold text-[#181A1F]">
            <span>تفعيل استقبال والرد على خاص إنستقرام عبر SendPulse</span>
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
          آخر رسالة واردة من SendPulse: {{ spState.last_message_at }}
        </p>
      </div>

      <!-- Right: Webhook URLs, Setup Guide & Simulator -->
      <div class="space-y-5">
        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
          <h3 class="text-base font-black text-[#181A1F]">روابط Webhook للربط داخل SendPulse</h3>

          <div class="space-y-2">
            <label class="block text-xs font-extrabold text-slate-700">
              1️⃣ رابط Global Webhook الموحّد (للرسائل الخاصة DM — يخدم كل متاجرك الـ 10 معاً)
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
              في SendPulse: <strong>Chatbots → Settings → Webhooks</strong> ← أضف هذا الرابط لحدث <code>incoming_message</code>.
            </p>
          </div>

          <div class="space-y-2 border-t border-gray-100 pt-3">
            <label class="block text-xs font-extrabold text-slate-700">
              2️⃣ رابط Flow API Request (لتعليق ← خاص Comment-to-DM لهذا المتجر)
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
  "username": "{{username}}",
  "name": "{{first_name}}",
  "comment_text": "{{last_message}}"
}</pre>
            <p class="text-[11px] leading-relaxed text-slate-500">
              في SendPulse Flow Builder (لحدث <strong>Comment on your post</strong>): أضف كتلة <strong>API Request (POST)</strong> بهذا الرابط والـ JSON أعلاه، واربط الحقل الراجع <code>$.reply</code> بمتغير <code>ai_reply</code> ثم أرسله في رسالة الخاص للعميل.
            </p>
          </div>

          <div class="rounded-xl border border-emerald-100 bg-emerald-50/50 p-3.5 text-xs space-y-1.5 text-slate-700">
            <p class="font-black text-emerald-900">خطوات إضافة متجر عميل جديد (بدون كلمة مرور):</p>
            <ol class="list-decimal space-y-1 pr-4 text-[11px] leading-relaxed">
              <li>يفعّل العميل في إنستقرام: <strong>السماح بالوصول إلى الرسائل</strong>، ويضيفك كمسؤول على صفحة الفيسبوك المربوطة.</li>
              <li>تضيف إنستقرام العميل في حسابك الموحّد على <strong>SendPulse</strong>.</li>
              <li>تختار <strong>Bot ID</strong> من القائمة هنا وتضغط <strong>حفظ وتفعيل</strong> — وخلاص يشتغل الذكاء الاصطناعي ولوحة الطلبات فوراً!</li>
            </ol>
          </div>
        </div>

        <!-- SendPulse Live Simulator -->
        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-3">
          <h3 class="text-sm font-black text-[#181A1F]">اختبار محاكاة رسالة واردة من SendPulse</h3>
          <div class="flex gap-2">
            <input
              v-model="spSimMsg"
              type="text"
              placeholder="مثال: بكم سعر كوب السيراميك؟ أو أريد طلب..."
              class="flex-1 rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
              @keyup.enter="runSendpulseSim"
            />
            <button
              type="button"
              :disabled="spSimBusy || !spSimMsg.trim()"
              class="rounded-xl bg-[#1F2227] px-4 py-2 text-xs font-black text-white hover:bg-[#2A2E35] disabled:opacity-50"
              @click="runSendpulseSim"
            >
              {{ spSimBusy ? '...' : 'اختبار' }}
            </button>
          </div>
          <div v-if="spSimReply" class="rounded-xl border border-emerald-100 bg-emerald-50/40 p-3 text-xs leading-relaxed whitespace-pre-wrap text-[#181A1F]">
            {{ spSimReply }}
          </div>
        </div>
      </div>
    </div>

    <!-- ==================== TAB 1: CONNECTION & COMMENTS ==================== -->
    <div v-else-if="activeTab === 'connect'" class="grid grid-cols-1 gap-5 lg:grid-cols-2">
      <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-base font-black text-[#181A1F]">الربط الرسمي (تطبيق وتوكن العميل — 3 حقول فقط)</h3>
            <p class="text-xs font-medium text-slate-500">ربط رسمي مباشر من تطبيق العميل في Meta بدون سجل تجاري أو App Review.</p>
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
            <label class="mb-1 block text-xs font-extrabold text-slate-700">1️⃣ Instagram Account ID</label>
            <input v-model="credForm.instagram_account_id" type="text" dir="ltr" placeholder="مثال: 17841400999888" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">2️⃣ التوكن الدائم (System User / IG Permanent Token)</label>
            <input v-model="credForm.instagram_access_token" type="password" dir="ltr" placeholder="EAA... أو IGAA..." class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">3️⃣ App Secret (لتوقيع الـ Webhook)</label>
            <input v-model="credForm.instagram_app_secret" type="password" dir="ltr" placeholder="مفتاح التطبيق السري من Basic Settings" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>

          <details class="rounded-xl border border-gray-200 px-3.5 py-2.5 text-xs">
            <summary class="cursor-pointer font-extrabold text-slate-600 select-none">خيارات إضافية اختيارية (اسم المستخدم / Verify Token)</summary>
            <div class="mt-3 space-y-2.5">
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم المستخدم (@username — يُجلب تلقائياً عند الفحص)</label>
                <input v-model="credForm.instagram_username" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">Verify Token مخصص</label>
                <input v-model="credForm.instagram_verify_token" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs" />
              </div>
            </div>
          </details>
        </div>

        <ChannelsMetaByoaGuideBox
          :webhook-url="state.webhook_url || ''"
          :verify-token="state.instagram_verify_token || ''"
          channel-label="إنستقرام"
          id-label="Instagram Account ID"
          webhook-fields-hint="messages, comments, story_insights"
        />

        <div class="flex flex-wrap gap-2">
          <button type="button" class="rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white hover:bg-[#059669]" @click="saveCredentials">
            حفظ وفحص الربط
          </button>
          <button v-if="state.connection_status === 'connected'" type="button" class="rounded-xl bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-600" @click="disconnect">
            فصل الحساب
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
          <h3 class="text-base font-black text-[#181A1F]">أتمتة التعليقات (Comment-to-DM الذكي)</h3>
          <label class="flex items-center justify-between rounded-xl border border-gray-200 p-3 cursor-pointer">
            <span class="text-xs font-extrabold text-[#181A1F]">تفعيل الرد التلقائي على التعليقات في الخاص</span>
            <input v-model="commentForm.comment_reply_enabled" type="checkbox" class="h-5 w-5 accent-[#10B981]" />
          </label>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">كلمات مفتاحية للتشغيل (اختياري)</label>
            <input v-model="commentForm.comment_keywords" type="text" placeholder="السعر، بكم، التفاصيل، طلب" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">صيغ الرد العام أسفل التعليق (اكتب كل صيغة في سطر للتنويع الآمن)</label>
            <textarea
              v-model="commentForm.comment_public_reply"
              rows="3"
              placeholder="تم إرسال السعر والتفاصيل على الخاص 📩&#10;راجع رسائلك الخاصة، تم الرد بجميع التفاصيل 💌"
              class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs"
            ></textarea>
          </div>
          <button type="button" class="rounded-xl bg-[#1F2227] px-4 py-2 text-xs font-bold text-white" @click="saveComments">
            حفظ إعدادات التعليقات
          </button>
        </div>

        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-3">
          <h3 class="text-base font-black text-[#181A1F]">محاكاة رد انستقرام</h3>
          <input v-model="simMsg" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          <button type="button" class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white" @click="simulate">
            اختبار الرد
          </button>
          <div v-if="simReply" class="rounded-xl bg-slate-50 p-3 text-xs whitespace-pre-wrap text-[#181A1F]">{{ simReply }}</div>
        </div>
      </div>
    </div>

    <!-- ==================== TAB 2: PUBLISHING, STORIES & MODERATION ==================== -->
    <div v-else-if="activeTab === 'posts'" class="space-y-5">
      <!-- Quota & Actions Toolbar -->
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-100 bg-white p-4 sm:p-5">
        <div class="flex flex-wrap items-center gap-3">
          <div class="rounded-xl bg-emerald-50 px-3.5 py-2 text-xs">
            <span class="font-bold text-slate-600">الاستهلاك اليومي المسموح (Meta API): </span>
            <span class="font-black text-emerald-700">{{ postsMeta.published_last_24h }} / {{ postsMeta.daily_limit }} منشور</span>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button
            type="button"
            :disabled="syncing"
            class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2 text-xs font-extrabold text-emerald-800 hover:bg-emerald-100 disabled:opacity-60"
            @click="syncPosts"
          >
            <RefreshCw class="h-4 w-4 text-emerald-700" :class="{ 'animate-spin': syncing }" />
            <span>{{ syncing ? 'جاري المزامنة...' : 'مزامنة المنشورات والستوري والأرقام' }}</span>
          </button>
          <button
            type="button"
            :disabled="importing"
            class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-xs font-extrabold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
            @click="importPosts"
          >
            <DownloadCloud class="h-4 w-4 text-emerald-600" />
            <span>{{ importing ? 'جاري الاستيراد...' : 'استيراد سريع' }}</span>
          </button>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white hover:bg-[#059669]"
            @click="openNewPostModal"
          >
            <Plus class="h-4 w-4" />
            <span>منشور / ستوري جديد</span>
          </button>
        </div>
      </div>

      <!-- KPI Summary Strip -->
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <div class="rounded-2xl border border-gray-100 bg-white p-3.5">
          <p class="text-[11px] font-bold text-slate-400">إجمالي المنشورات</p>
          <p class="mt-1 text-xl font-black text-[#181A1F]">{{ postsSummary.total_posts ?? posts.length }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-3.5">
          <p class="text-[11px] font-bold text-slate-400">الستوري (القصص)</p>
          <p class="mt-1 text-xl font-black text-sky-700">{{ postsSummary.stories_count ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-3.5">
          <p class="text-[11px] font-bold text-slate-400">❤️ الإعجابات</p>
          <p class="mt-1 text-xl font-black text-rose-600">{{ postsSummary.total_likes ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-3.5">
          <p class="text-[11px] font-bold text-slate-400">💬 التعليقات</p>
          <p class="mt-1 text-xl font-black text-[#181A1F]">{{ postsSummary.total_comments ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-3.5">
          <p class="text-[11px] font-bold text-slate-400">👁️ المشاهدات</p>
          <p class="mt-1 text-xl font-black text-slate-800">{{ postsSummary.total_views ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-3.5">
          <p class="text-[11px] font-bold text-slate-400">🛒 الطلبات المحققة</p>
          <p class="mt-1 text-xl font-black text-[#10B981]">{{ postsSummary.total_orders ?? 0 }}</p>
        </div>
      </div>

      <!-- Filters & Search -->
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-100 bg-white px-4 py-3">
        <div class="flex flex-wrap items-center gap-1.5">
          <button
            v-for="f in ([
              { key: 'all', label: 'الكل' },
              { key: 'feed', label: 'بوست' },
              { key: 'carousel', label: 'ألبوم' },
              { key: 'story', label: 'ستوري' },
              { key: 'scheduled', label: 'مجدول' },
              { key: 'draft', label: 'مسودة' },
            ] as const)"
            :key="f.key"
            type="button"
            class="rounded-xl px-3 py-1.5 text-xs font-extrabold transition"
            :class="postFilter === f.key ? 'bg-[#181A1F] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
            @click="postFilter = f.key"
          >
            {{ f.label }}
          </button>
        </div>
        <input
          v-model="postSearch"
          type="text"
          placeholder="بحث في الوصف أو الملاحظات أو اسم المنتج..."
          class="w-full sm:w-72 rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-bold focus:border-[#10B981] focus:outline-none"
        />
      </div>

      <!-- Posts & Stories Table -->
      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div v-if="!filteredPosts.length" class="p-10 text-center text-sm font-bold text-slate-400">
          {{ posts.length ? 'لا توجد عناصر مطابقة للفلتر الحالي.' : 'لا توجد منشورات بعد. أضف منشوراً من منتجات الكتالوج أو اضغط على زر المزامنة أعلاه.' }}
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full min-w-[960px] text-start text-sm">
            <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
              <tr>
                <th class="px-4 py-3.5 text-start">المنشور / النوع والملاحظات</th>
                <th class="px-4 py-3.5 text-start">المنتج المرتبط</th>
                <th class="px-4 py-3.5 text-start">الإعجابات والمشاهدات والطلبات</th>
                <th class="px-4 py-3.5 text-start">الحالة</th>
                <th class="px-4 py-3.5 text-end">التحكم والإجراءات</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="p in filteredPosts" :key="p.id" class="transition hover:bg-slate-50/50">
                <td class="px-4 py-3.5">
                  <div class="flex items-start gap-3">
                    <img
                      v-if="p.media_urls?.[0]"
                      :src="p.media_urls[0]"
                      alt=""
                      class="h-12 w-12 shrink-0 rounded-xl border border-gray-200 object-cover"
                    />
                    <div class="min-w-0 max-w-xs space-y-1">
                      <div class="flex flex-wrap items-center gap-1.5">
                        <span class="rounded bg-slate-100 px-2 py-0.5 text-[10px] font-black text-slate-600">
                          {{ p.post_type === 'carousel' ? 'ألبوم صور' : (p.post_type === 'story' ? 'ستوري' : 'بوست') }}
                        </span>
                        <span
                          v-if="p.post_type === 'story' && p.status === 'published'"
                          class="rounded px-2 py-0.5 text-[10px] font-black"
                          :class="p.is_story_expired ? 'bg-slate-100 text-slate-500' : 'bg-emerald-50 text-emerald-700'"
                        >
                          {{ p.is_story_expired ? 'مؤرشف (منتهي 24 س)' : 'ستوري نشطة الآن' }}
                        </span>
                        <span
                          v-if="p.comments_enabled === false && p.post_type !== 'story'"
                          class="rounded bg-rose-50 px-2 py-0.5 text-[10px] font-black text-rose-700"
                        >
                          التعليقات مغلقة
                        </span>
                      </div>
                      <p class="truncate text-xs font-bold text-[#181A1F]">{{ p.caption || (p.post_type === 'story' ? 'قصة إنستقرام' : 'بدون وصف نصي') }}</p>
                      <p v-if="p.admin_notes" class="flex items-center gap-1 truncate rounded-lg bg-emerald-50/60 px-2 py-0.5 text-[11px] font-bold text-emerald-800">
                        <StickyNote class="h-3 w-3 shrink-0" />
                        <span class="truncate">{{ p.admin_notes }}</span>
                      </p>
                      <p v-if="p.scheduled_at && p.status === 'scheduled'" class="text-[11px] font-bold text-sky-700">مجدول: {{ p.scheduled_at }}</p>
                      <p v-if="p.error_message" class="truncate text-[11px] text-rose-600">{{ p.error_message }}</p>
                    </div>
                  </div>
                </td>

                <td class="px-4 py-3.5">
                  <select
                    :value="p.catalog_item_id || ''"
                    class="w-44 rounded-xl border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-700"
                    @change="linkProduct(p, ($event.target as HTMLSelectElement).value)"
                  >
                    <option value="">— غير مرتبط بمنتج —</option>
                    <option v-for="c in catalogItems" :key="c.id" :value="c.id">
                      {{ c.name }} ({{ c.price }} {{ c.currency }})
                    </option>
                  </select>
                </td>

                <td class="px-4 py-3.5 text-xs">
                  <div class="flex max-w-[260px] flex-wrap gap-1.5 font-bold">
                    <span class="rounded bg-rose-50 px-2 py-0.5 text-rose-700" title="الإعجابات">❤️ {{ p.likes_count ?? 0 }}</span>
                    <span class="rounded bg-slate-100 px-2 py-0.5 text-slate-700" title="التعليقات">💬 {{ p.comments_count ?? 0 }}</span>
                    <span class="rounded bg-indigo-50 px-2 py-0.5 text-indigo-700" title="المشاهدات">👁️ {{ p.views_count ?? 0 }}</span>
                    <span class="rounded bg-sky-50 px-2 py-0.5 text-sky-700" title="رسائل الخاص">📩 {{ p.dm_inquiries_count ?? 0 }}</span>
                    <span class="rounded bg-emerald-50 px-2 py-0.5 text-emerald-700" title="الطلبات">🛒 {{ p.orders_count ?? 0 }}</span>
                  </div>
                </td>

                <td class="px-4 py-3.5">
                  <UiStatusBadge
                    :label="p.status_label || p.status"
                    :tone="p.status === 'published' ? 'emerald' : (p.status === 'failed' ? 'rose' : 'slate')"
                    dot
                  />
                </td>

                <td class="px-4 py-3.5">
                  <div class="flex flex-wrap items-center justify-end gap-1.5">
                    <a
                      v-if="p.permalink"
                      :href="p.permalink"
                      target="_blank"
                      class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-50"
                    >
                      عرض
                    </a>
                    <button
                      v-if="p.status !== 'published'"
                      type="button"
                      class="rounded-lg bg-[#10B981] px-2.5 py-1 text-xs font-black text-white hover:bg-[#059669]"
                      @click="publishNow(p)"
                    >
                      نشر الآن
                    </button>
                    <button
                      v-if="p.instagram_media_id && p.post_type !== 'story'"
                      type="button"
                      class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-50"
                      title="عرض وإدارة التعليقات"
                      @click="openCommentsModal(p)"
                    >
                      <MessageSquare class="h-3.5 w-3.5 text-emerald-600" />
                      <span>التعليقات</span>
                    </button>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-50"
                      title="تعديل وملاحظات"
                      @click="openEditModal(p)"
                    >
                      <Pencil class="h-3.5 w-3.5 text-slate-600" />
                      <span>تعديل</span>
                    </button>
                    <button
                      v-if="p.status === 'published'"
                      type="button"
                      class="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-800 hover:bg-emerald-100"
                      title="استنساخ ونشر بوصف محدث"
                      @click="openRepublishModal(p)"
                    >
                      <Copy class="h-3.5 w-3.5" />
                      <span>إعادة نشر</span>
                    </button>
                    <button
                      type="button"
                      class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                      title="حذف"
                      @click="openDeleteModal(p)"
                    >
                      <Trash2 class="h-4 w-4" />
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ==================== TAB 3: POST-TO-ORDER & ENGAGEMENT ANALYTICS ==================== -->
    <div v-else class="space-y-5">
      <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">إجمالي الطلبات من إنستقرام</p>
          <p class="mt-1 text-2xl font-black text-[#10B981]">{{ analytics.summary?.total_orders ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">إجمالي المبيعات التقديرية</p>
          <p class="mt-1 text-2xl font-black text-[#181A1F]">{{ analytics.summary?.total_revenue ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">التعليقات والاستفسارات</p>
          <p class="mt-1 text-2xl font-black text-sky-700">
            {{ (analytics.summary?.total_comments ?? 0) + (analytics.summary?.total_dm_inquiries ?? 0) }}
          </p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">معدل التحويل لطلب</p>
          <p class="mt-1 text-2xl font-black text-[#181A1F]">{{ analytics.summary?.conversion_rate ?? 0 }}%</p>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">❤️ إجمالي الإعجابات</p>
          <p class="mt-1 text-2xl font-black text-rose-600">{{ analytics.summary?.total_likes ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">👁️ إجمالي المشاهدات</p>
          <p class="mt-1 text-2xl font-black text-[#181A1F]">{{ analytics.summary?.total_views ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">👥 الوصول (Reach)</p>
          <p class="mt-1 text-2xl font-black text-slate-700">{{ analytics.summary?.total_reach ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">🔖 الحفظ والمشاركات</p>
          <p class="mt-1 text-2xl font-black text-emerald-700">
            {{ (analytics.summary?.total_saved ?? 0) + (analytics.summary?.total_shares ?? 0) }}
          </p>
        </div>
      </div>

      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div class="border-b border-gray-100 px-5 py-4">
          <h3 class="text-sm font-black text-[#181A1F]">أداء المنشورات والستوري وتحويلها إلى مبيعات</h3>
        </div>
        <div v-if="!analytics.top_posts?.length" class="p-10 text-center text-sm font-bold text-slate-400">
          لا توجد بيانات تحليلات بعد.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full min-w-[820px] text-start text-sm">
            <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
              <tr>
                <th class="px-4 py-3 text-start">المنتج / المنشور</th>
                <th class="px-4 py-3 text-center">❤️ إعجابات</th>
                <th class="px-4 py-3 text-center">👁️ مشاهدات</th>
                <th class="px-4 py-3 text-center">تعليقات</th>
                <th class="px-4 py-3 text-center">الخاص</th>
                <th class="px-4 py-3 text-center">الطلبات</th>
                <th class="px-4 py-3 text-center">الإيرادات</th>
                <th class="px-4 py-3 text-center">التحويل</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="tp in analytics.top_posts" :key="tp.id">
                <td class="px-4 py-3">
                  <div class="flex items-center gap-1.5">
                    <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-black text-slate-600">
                      {{ tp.post_type === 'story' ? 'ستوري' : (tp.post_type === 'carousel' ? 'ألبوم' : 'بوست') }}
                    </span>
                    <p class="font-black text-[#181A1F]">{{ tp.catalog_item?.name || 'منشور عام' }}</p>
                  </div>
                  <p class="max-w-xs truncate text-xs text-slate-500">{{ tp.caption || tp.post_type }}</p>
                </td>
                <td class="px-4 py-3 text-center font-bold text-rose-600">{{ tp.likes_count ?? 0 }}</td>
                <td class="px-4 py-3 text-center font-bold text-slate-700">{{ tp.views_count ?? 0 }}</td>
                <td class="px-4 py-3 text-center font-bold">{{ tp.comments_count }}</td>
                <td class="px-4 py-3 text-center font-bold text-sky-700">{{ tp.dm_inquiries_count }}</td>
                <td class="px-4 py-3 text-center font-black text-emerald-700">{{ tp.orders_count }}</td>
                <td class="px-4 py-3 text-center font-black">{{ tp.orders_revenue }}</td>
                <td class="px-4 py-3 text-center font-bold">{{ tp.conversion_rate }}%</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- New Post / Story Modal -->
    <UiModalDialog
      :open="postModalOpen"
      title="نشر أو جدولة منتج على إنستقرام"
      @close="postModalOpen = false"
    >
      <div class="space-y-4">
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">ربط بمنتج من الكتالوج</label>
          <select v-model="newPost.catalog_item_id" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" @change="onSelectCatalogForPost">
            <option value="">— بدون ربط بمنتج —</option>
            <option v-for="c in catalogItems" :key="c.id" :value="c.id">{{ c.name }} ({{ c.price }} {{ c.currency }})</option>
          </select>
        </div>

        <div class="grid grid-cols-3 gap-2">
          <button
            v-for="pt in ([{ key: 'feed', label: 'بوست صورة' }, { key: 'carousel', label: 'ألبوم صور' }, { key: 'story', label: 'ستوري' }] as const)"
            :key="pt.key"
            type="button"
            class="rounded-xl border px-3 py-2 text-xs font-black"
            :class="newPost.post_type === pt.key ? 'border-[#10B981] bg-emerald-50 text-emerald-800' : 'border-gray-200 text-slate-600'"
            @click="newPost.post_type = pt.key"
          >
            {{ pt.label }}
          </button>
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">روابط الصور HTTPS (رابط في كل سطر)</label>
          <textarea v-model="newPost.media_text" rows="2" dir="ltr" placeholder="https://..." class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs"></textarea>
        </div>

        <div v-if="newPost.post_type !== 'story'">
          <label class="mb-1 block text-xs font-extrabold text-slate-700">الكابشن (يولّد تلقائياً من المنتج إذا تُرك فارغاً)</label>
          <textarea v-model="newPost.caption" rows="3" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs"></textarea>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">التنفيذ</label>
            <select v-model="newPost.action" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
              <option value="publish_now">نشر الآن</option>
              <option value="schedule">جدولة لوقت لاحق</option>
              <option value="draft">حفظ كمسودة</option>
            </select>
          </div>
          <div v-if="newPost.action === 'schedule'">
            <label class="mb-1 block text-xs font-extrabold text-slate-700">تاريخ ووقت النشر</label>
            <input v-model="newPost.scheduled_at" type="datetime-local" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="postModalOpen = false">إلغاء</button>
          <button
            type="button"
            :disabled="savingPost"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="createPost"
          >
            {{ savingPost ? 'جاري التنفيذ...' : 'حفظ / نشر' }}
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Edit Post / Admin Notes Modal -->
    <UiModalDialog
      :open="editModalOpen"
      title="تعديل المنشور والملاحظات وإعدادات التعليقات"
      @close="editModalOpen = false"
    >
      <div v-if="editingPost" class="space-y-4">
        <div
          v-if="editingPost.status === 'published'"
          class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs font-bold text-slate-700"
        >
          ملاحظة Meta: لا يمكن تعديل نص أو صور المنشور بعد نشره على إنستقرام؛ يمكنك هنا تعديل الملاحظات الإدارية أو ربط المنتج أو إغلاق/فتح التعليقات، كما يمكنك استخدام خيار <span class="font-black text-emerald-700">«إعادة نشر»</span> لنشر نسخة جديدة بنص محدث.
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">ملاحظة إدارية داخلية (لا تظهر للمتابعين)</label>
          <textarea
            v-model="editForm.admin_notes"
            rows="2"
            placeholder="مثال: حملة الصيف، خصم 15% لأول 50 عميل..."
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
          ></textarea>
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">المنتج المرتبط في الكتالوج</label>
          <select v-model="editForm.catalog_item_id" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
            <option value="">— غير مرتبط بمنتج —</option>
            <option v-for="c in catalogItems" :key="c.id" :value="c.id">{{ c.name }} ({{ c.price }} {{ c.currency }})</option>
          </select>
        </div>

        <template v-if="editingPost.status !== 'published'">
          <div class="grid grid-cols-3 gap-2">
            <button
              v-for="pt in ([{ key: 'feed', label: 'بوست صورة' }, { key: 'carousel', label: 'ألبوم صور' }, { key: 'story', label: 'ستوري' }] as const)"
              :key="pt.key"
              type="button"
              class="rounded-xl border px-3 py-2 text-xs font-black"
              :class="editForm.post_type === pt.key ? 'border-[#10B981] bg-emerald-50 text-emerald-800' : 'border-gray-200 text-slate-600'"
              @click="editForm.post_type = pt.key"
            >
              {{ pt.label }}
            </button>
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الكابشن</label>
            <textarea v-model="editForm.caption" rows="3" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs"></textarea>
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">روابط الصور HTTPS (سطر لكل رابط)</label>
            <textarea v-model="editForm.media_text" rows="2" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs"></textarea>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">الحالة</label>
              <select v-model="editForm.status" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
                <option value="draft">مسودة</option>
                <option value="scheduled">مجدول</option>
              </select>
            </div>
            <div v-if="editForm.status === 'scheduled'">
              <label class="mb-1 block text-xs font-extrabold text-slate-700">موعد النشر</label>
              <input v-model="editForm.scheduled_at" type="datetime-local" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
            </div>
          </div>
        </template>

        <div v-if="editingPost.post_type !== 'story'" class="flex items-center justify-between rounded-xl border border-gray-200 px-3.5 py-2.5">
          <div>
            <p class="text-xs font-black text-[#181A1F]">تفعيل التعليقات على المنشور</p>
            <p class="text-[11px] font-bold text-slate-500">يتم المزامنة مباشرة مع حساب إنستقرام عند التغيير</p>
          </div>
          <input v-model="editForm.comments_enabled" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="editModalOpen = false">إلغاء</button>
          <button
            type="button"
            :disabled="savingEdit"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="saveEdit"
          >
            {{ savingEdit ? 'جاري الحفظ...' : 'حفظ التعديلات' }}
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Clone & Republish Modal -->
    <UiModalDialog
      :open="republishModalOpen"
      title="استنساخ المنشور وإعادة نشره بوصف محدث"
      @close="republishModalOpen = false"
    >
      <div class="space-y-4">
        <div class="rounded-xl bg-emerald-50/70 px-3.5 py-2.5 text-xs font-bold text-emerald-900">
          سيتم إنشاء منشور جديد بنفس الوسائط مع التعديلات التي تكتبها هنا (مع الاحتفاظ بالمنشور القديم وإحصاءاته).
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">المنتج المرتبط</label>
          <select v-model="republishForm.catalog_item_id" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
            <option value="">— غير مرتبط بمنتج —</option>
            <option v-for="c in catalogItems" :key="c.id" :value="c.id">{{ c.name }} ({{ c.price }} {{ c.currency }})</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">الكابشن المحدث</label>
          <textarea v-model="republishForm.caption" rows="4" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs"></textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">ملاحظة إدارية (اختياري)</label>
          <input v-model="republishForm.admin_notes" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">التنفيذ</label>
            <select v-model="republishForm.action" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
              <option value="publish_now">نشر الآن</option>
              <option value="schedule">جدولة لوقت لاحق</option>
              <option value="draft">حفظ كمسودة</option>
            </select>
          </div>
          <div v-if="republishForm.action === 'schedule'">
            <label class="mb-1 block text-xs font-extrabold text-slate-700">موعد النشر</label>
            <input v-model="republishForm.scheduled_at" type="datetime-local" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
          </div>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="republishModalOpen = false">إلغاء</button>
          <button
            type="button"
            :disabled="savingRepublish"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="submitRepublish"
          >
            {{ savingRepublish ? 'جاري التنفيذ...' : 'تأكيد وإعادة النشر' }}
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Live Comments Moderation Modal -->
    <UiModalDialog
      :open="commentsModalOpen"
      title="إدارة التعليقات على المنشور"
      @close="commentsModalOpen = false"
    >
      <div class="space-y-4">
        <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs">
          <p class="truncate font-bold text-slate-700">{{ commentsPost?.caption || 'منشور إنستقرام' }}</p>
          <button
            type="button"
            class="shrink-0 rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-[11px] font-extrabold text-slate-700 hover:bg-slate-100"
            @click="commentsPost && loadPostComments(commentsPost)"
          >
            تحديث التعليقات
          </button>
        </div>

        <div v-if="loadingComments" class="py-8 text-center text-xs font-bold text-slate-400">
          جاري جلب التعليقات الحية من إنستقرام...
        </div>
        <div v-else-if="!postComments.length" class="py-8 text-center text-xs font-bold text-slate-400">
          لا توجد تعليقات على هذا المنشور بعد.
        </div>
        <div v-else class="max-h-96 space-y-3 overflow-y-auto pe-1">
          <div
            v-for="c in postComments"
            :key="c.id"
            class="rounded-2xl border p-3.5 transition"
            :class="c.hidden ? 'border-slate-200 bg-slate-50/70 opacity-85' : 'border-gray-100 bg-white'"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <span class="text-xs font-black text-[#181A1F]">@{{ c.username || 'مستخدم' }}</span>
                <span v-if="c.hidden" class="rounded bg-slate-200 px-2 py-0.5 text-[10px] font-black text-slate-700">مخفي</span>
              </div>
              <div class="flex items-center gap-1.5">
                <button
                  type="button"
                  :disabled="commentBusyId === c.id"
                  class="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100 disabled:opacity-50"
                  @click="toggleHideCommentItem(c)"
                >
                  <component :is="c.hidden ? Eye : EyeOff" class="h-3 w-3" />
                  <span>{{ c.hidden ? 'إظهار' : 'إخفاء' }}</span>
                </button>
                <button
                  type="button"
                  :disabled="commentBusyId === c.id"
                  class="inline-flex items-center gap-1 rounded-lg bg-rose-50 px-2 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-100 disabled:opacity-50"
                  @click="deleteCommentItem(c)"
                >
                  <Trash2 class="h-3 w-3" />
                  <span>حذف</span>
                </button>
              </div>
            </div>

            <p class="mt-2 text-xs font-bold text-slate-800 whitespace-pre-wrap">{{ c.text }}</p>

            <div v-if="c.replies?.data?.length" class="mt-2.5 space-y-1.5 border-s-2 border-emerald-200 ps-3">
              <div v-for="rep in c.replies.data" :key="rep.id" class="text-[11px] text-slate-600">
                <span class="font-black text-emerald-700">@{{ rep.username || 'المتجر' }}: </span>
                <span>{{ rep.text }}</span>
              </div>
            </div>

            <div class="mt-3 flex items-center gap-2">
              <input
                v-model="commentReplyDrafts[c.id]"
                type="text"
                placeholder="اكتب رداً عاماً على التعليق..."
                class="flex-1 rounded-xl border border-gray-200 px-3 py-1.5 text-xs focus:border-[#10B981] focus:outline-none"
                @keyup.enter="replyToCommentItem(c)"
              />
              <button
                type="button"
                :disabled="commentBusyId === c.id || !(commentReplyDrafts[c.id] || '').trim()"
                class="inline-flex items-center gap-1 rounded-xl bg-[#10B981] px-3 py-1.5 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-50"
                @click="replyToCommentItem(c)"
              >
                <Send class="h-3 w-3" />
                <span>رد</span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </UiModalDialog>

    <!-- Delete Confirmation Modal -->
    <UiModalDialog
      :open="deleteModalOpen"
      title="تأكيد حذف السجل / المنشور"
      @close="deleteModalOpen = false"
    >
      <div v-if="deletingPost" class="space-y-4">
        <p class="text-xs font-bold text-slate-700">
          هل تريد حذف هذا السجل؟
          <span class="block mt-1 text-slate-500 truncate">{{ deletingPost.caption || deletingPost.post_type }}</span>
        </p>

        <label
          v-if="deletingPost.instagram_media_id"
          class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50/70 p-3 text-xs font-bold text-rose-900 cursor-pointer"
        >
          <input v-model="deleteFromInstagram" type="checkbox" class="mt-0.5 h-4 w-4 accent-rose-600" />
          <div>
            <span>حذف المنشور أيضاً من حساب إنستقرام الرسمي (Meta API)</span>
            <span class="block mt-0.5 text-[11px] font-medium text-rose-700">
              يتطلب ربط الحساب بصفحة فيسبوك وصلاحية instagram_manage_contents (الستوري قد لا تقبل الحذف عبر API).
            </span>
          </div>
        </label>

        <div v-if="deleteMetaFailedError" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-bold text-rose-700">
          {{ deleteMetaFailedError }}
        </div>

        <div class="flex flex-wrap justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="deleteModalOpen = false">إلغاء</button>
          <button
            v-if="deleteMetaFailedError"
            type="button"
            :disabled="deletingBusy"
            class="rounded-xl bg-[#181A1F] px-4 py-2 text-xs font-black text-white disabled:opacity-60"
            @click="confirmDeletePost(true)"
          >
            حذف السجل محلياً فقط
          </button>
          <button
            v-else
            type="button"
            :disabled="deletingBusy"
            class="rounded-xl bg-rose-600 px-5 py-2 text-xs font-black text-white hover:bg-rose-700 disabled:opacity-60"
            @click="confirmDeletePost(false)"
          >
            {{ deletingBusy ? 'جاري الحذف...' : 'تأكيد الحذف' }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { BarChart3, CalendarPlus, Copy, DownloadCloud, Eye, EyeOff, Instagram, MessageSquare, Pencil, Plus, RefreshCw, Send, StickyNote, Trash2, Zap } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const route = useRoute()
const { request, extractErrorMessage } = useApi()
const toast = useToast()

const activeTab = ref<'sendpulse' | 'connect' | 'posts' | 'analytics'>('sendpulse')
const loading = ref(true)
const resubscribing = ref(false)
const state = ref<any>({})
const spIsSuperAdmin = ref(false)
const spSaving = ref(false)
const spSyncing = ref(false)
const spSimBusy = ref(false)
const spSimMsg = ref('بكم سعر كوب السيراميك؟')
const spSimReply = ref('')
const spState = ref<any>({
  enabled: false,
  connected: false,
  credential_mode: 'agency',
  agency_configured: false,
  agency_client_id_masked: null,
  has_credentials: false,
  client_id: '',
  client_secret_masked: null,
  bot_id: '',
  bot_name: '',
  bots: [],
  auto_reply_dm: true,
  global_webhook_url: '',
  store_webhook_url: '',
  flow_webhook_url: '',
})
const spForm = reactive({
  credential_mode: 'agency' as 'agency' | 'custom',
  client_id: '',
  client_secret: '',
  bot_id: '',
  enabled: true,
  auto_reply_dm: true,
})
const credForm = ref({ instagram_account_id: '', instagram_username: '', instagram_access_token: '', instagram_verify_token: '', instagram_app_secret: '' })
const commentForm = ref({ comment_reply_enabled: false, comment_keywords: '', comment_public_reply: '' })
const simMsg = ref('بكم هذا المنتج؟')
const simReply = ref('')

const posts = ref<any[]>([])
const postsSummary = ref<any>({})
const postFilter = ref<'all' | 'feed' | 'carousel' | 'story' | 'scheduled' | 'draft'>('all')
const postSearch = ref('')
const catalogItems = ref<any[]>([])
const postsMeta = ref({ published_last_24h: 0, daily_limit: 50 })
const importing = ref(false)
const syncing = ref(false)
const postModalOpen = ref(false)
const savingPost = ref(false)
const newPost = ref({
  catalog_item_id: '',
  post_type: 'feed' as 'feed' | 'carousel' | 'story',
  caption: '',
  media_text: '',
  action: 'publish_now' as 'publish_now' | 'schedule' | 'draft',
  scheduled_at: '',
})

const editModalOpen = ref(false)
const savingEdit = ref(false)
const editingPost = ref<any>(null)
const editForm = ref({
  catalog_item_id: '' as string | number,
  post_type: 'feed' as 'feed' | 'carousel' | 'story',
  caption: '',
  media_text: '',
  admin_notes: '',
  comments_enabled: true,
  status: 'draft' as 'draft' | 'scheduled',
  scheduled_at: '',
})

const republishModalOpen = ref(false)
const savingRepublish = ref(false)
const republishSource = ref<any>(null)
const republishForm = ref({
  catalog_item_id: '' as string | number,
  post_type: 'feed' as 'feed' | 'carousel' | 'story',
  caption: '',
  admin_notes: '',
  action: 'publish_now' as 'publish_now' | 'schedule' | 'draft',
  scheduled_at: '',
})

const commentsModalOpen = ref(false)
const loadingComments = ref(false)
const commentsPost = ref<any>(null)
const postComments = ref<any[]>([])
const commentReplyDrafts = ref<Record<string, string>>({})
const commentBusyId = ref<string | null>(null)

const deleteModalOpen = ref(false)
const deletingPost = ref<any>(null)
const deleteFromInstagram = ref(false)
const deleteMetaFailedError = ref('')
const deletingBusy = ref(false)

const filteredPosts = computed(() => {
  const q = postSearch.value.trim().toLowerCase()
  return posts.value.filter((p: any) => {
    if (postFilter.value === 'feed' || postFilter.value === 'carousel' || postFilter.value === 'story') {
      if (p.post_type !== postFilter.value) return false
    } else if (postFilter.value === 'scheduled' || postFilter.value === 'draft') {
      if (p.status !== postFilter.value) return false
    }
    if (!q) return true
    const hay = `${p.caption || ''} ${p.admin_notes || ''} ${p.catalog_item?.name || ''}`.toLowerCase()
    return hay.includes(q)
  })
})

const analytics = ref<any>({ summary: {}, top_posts: [] })

const applyPayload = (res: any) => {
  state.value = res
  credForm.value = {
    instagram_account_id: res.instagram_account_id || '',
    instagram_username: res.instagram_username || '',
    instagram_access_token: res.instagram_access_token || '',
    instagram_verify_token: res.instagram_verify_token || '',
    instagram_app_secret: res.instagram_app_secret || '',
  }
  commentForm.value = {
    comment_reply_enabled: Boolean(res.comment_reply_enabled),
    comment_keywords: res.comment_keywords || '',
    comment_public_reply: res.comment_public_reply || '',
  }
}

const loadStatus = async () => {
  loading.value = true
  try {
    applyPayload(await request('/company/channels/instagram'))
  } catch (err: any) {
    toast.error('تعذر تحميل البيانات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const loadPosts = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/posts')
    posts.value = res.posts || []
    postsSummary.value = res.summary || {}
    catalogItems.value = res.catalog_items || []
    postsMeta.value = {
      published_last_24h: Number(res.published_last_24h || 0),
      daily_limit: Number(res.daily_limit || 50),
    }
  } catch (err: any) {
    toast.error('تعذر تحميل المنشورات', extractErrorMessage(err))
  }
}

const loadAnalytics = async () => {
  try {
    analytics.value = await request<any>('/company/channels/instagram/analytics')
  } catch (err: any) {
    toast.error('تعذر تحميل التحليلات', extractErrorMessage(err))
  }
}

const saveCredentials = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/credentials', { method: 'POST', body: credForm.value })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('فشل التحقق', extractErrorMessage(err))
  }
}

const disconnect = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/disconnect', { method: 'POST' })
    applyPayload(res)
    toast.warning(res.message)
  } catch (err: any) {
    toast.error('تعذر الفصل', extractErrorMessage(err))
  }
}

const resubscribeWebhook = async () => {
  resubscribing.value = true
  try {
    const res = await request<any>('/company/channels/instagram/resubscribe', { method: 'POST' })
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
    const res = await request<any>('/company/channels/instagram/comments', { method: 'PUT', body: commentForm.value })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  }
}

const simulate = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/simulate', { method: 'POST', body: { message: simMsg.value } })
    simReply.value = res.reply || ''
  } catch (err: any) {
    toast.error('فشلت المحاكاة', extractErrorMessage(err))
  }
}

const openNewPostModal = () => {
  newPost.value = { catalog_item_id: '', post_type: 'feed', caption: '', media_text: '', action: 'publish_now', scheduled_at: '' }
  postModalOpen.value = true
}

const onSelectCatalogForPost = () => {
  const item = catalogItems.value.find(c => String(c.id) === String(newPost.value.catalog_item_id))
  if (!item) return
  const urls = [item.image_url, ...(Array.isArray(item.gallery_urls) ? item.gallery_urls : [])]
    .map((u: any) => String(u || '').trim())
    .filter((u: string, i: number, a: string[]) => u !== '' && a.indexOf(u) === i)
  newPost.value.media_text = urls.join('\n')
  if (urls.length >= 2) newPost.value.post_type = 'carousel'
}

const createPost = async () => {
  savingPost.value = true
  try {
    const res = await request<any>('/company/channels/instagram/posts', {
      method: 'POST',
      body: {
        catalog_item_id: newPost.value.catalog_item_id ? Number(newPost.value.catalog_item_id) : null,
        post_type: newPost.value.post_type,
        caption: newPost.value.caption,
        media_urls: newPost.value.media_text.split(/\r?\n/).map(s => s.trim()).filter(Boolean),
        action: newPost.value.action,
        scheduled_at: newPost.value.action === 'schedule' ? newPost.value.scheduled_at : null,
      },
    })
    toast.success(res.message)
    postModalOpen.value = false
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذر التنفيذ', extractErrorMessage(err))
  } finally {
    savingPost.value = false
  }
}

const publishNow = async (p: any) => {
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${p.id}/publish`, { method: 'POST' })
    toast.success(res.message)
    await loadPosts()
  } catch (err: any) {
    toast.error('فشل النشر', extractErrorMessage(err))
  }
}

const linkProduct = async (p: any, itemId: string) => {
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${p.id}/link-product`, {
      method: 'PUT',
      body: { catalog_item_id: itemId ? Number(itemId) : null },
    })
    toast.success(res.message)
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذر الربط', extractErrorMessage(err))
  }
}

const importPosts = async () => {
  importing.value = true
  try {
    const res = await request<any>('/company/channels/instagram/posts/import', { method: 'POST' })
    toast.success(res.message)
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذر الاستيراد', extractErrorMessage(err))
  } finally {
    importing.value = false
  }
}

const syncPosts = async () => {
  syncing.value = true
  try {
    const res = await request<any>('/company/channels/instagram/posts/sync', { method: 'POST' })
    toast.success(res.message)
    if (Array.isArray(res.warnings) && res.warnings.length) {
      toast.warning('ملاحظة من Meta API', res.warnings[0])
    }
    await Promise.all([loadPosts(), loadAnalytics()])
  } catch (err: any) {
    toast.error('تعذرت المزامنة', extractErrorMessage(err))
  } finally {
    syncing.value = false
  }
}

const openEditModal = (p: any) => {
  editingPost.value = p
  editForm.value = {
    catalog_item_id: p.catalog_item_id || '',
    post_type: (p.post_type || 'feed') as 'feed' | 'carousel' | 'story',
    caption: p.caption || '',
    media_text: Array.isArray(p.media_urls) ? p.media_urls.join('\n') : '',
    admin_notes: p.admin_notes || '',
    comments_enabled: p.comments_enabled !== false,
    status: p.status === 'scheduled' ? 'scheduled' : 'draft',
    scheduled_at: p.scheduled_at ? String(p.scheduled_at).replace(' ', 'T').slice(0, 16) : '',
  }
  editModalOpen.value = true
}

const saveEdit = async () => {
  if (!editingPost.value) return
  savingEdit.value = true
  try {
    const body: any = {
      admin_notes: editForm.value.admin_notes,
      catalog_item_id: editForm.value.catalog_item_id ? Number(editForm.value.catalog_item_id) : null,
    }
    if (editingPost.value.post_type !== 'story') {
      body.comments_enabled = editForm.value.comments_enabled
    }
    if (editingPost.value.status !== 'published') {
      body.post_type = editForm.value.post_type
      body.caption = editForm.value.caption
      body.media_urls = editForm.value.media_text.split(/\r?\n/).map(s => s.trim()).filter(Boolean)
      body.status = editForm.value.status
      body.scheduled_at = editForm.value.status === 'scheduled' ? editForm.value.scheduled_at : null
    }
    const res = await request<any>(`/company/channels/instagram/posts/${editingPost.value.id}`, {
      method: 'PUT',
      body,
    })
    toast.success(res.message)
    editModalOpen.value = false
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذر حفظ التعديلات', extractErrorMessage(err))
  } finally {
    savingEdit.value = false
  }
}

const openRepublishModal = (p: any) => {
  republishSource.value = p
  republishForm.value = {
    catalog_item_id: p.catalog_item_id || '',
    post_type: (p.post_type || 'feed') as 'feed' | 'carousel' | 'story',
    caption: p.caption || '',
    admin_notes: p.admin_notes || '',
    action: 'publish_now',
    scheduled_at: '',
  }
  republishModalOpen.value = true
}

const submitRepublish = async () => {
  if (!republishSource.value) return
  savingRepublish.value = true
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${republishSource.value.id}/republish`, {
      method: 'POST',
      body: {
        catalog_item_id: republishForm.value.catalog_item_id ? Number(republishForm.value.catalog_item_id) : null,
        post_type: republishForm.value.post_type,
        caption: republishForm.value.caption,
        admin_notes: republishForm.value.admin_notes,
        action: republishForm.value.action,
        scheduled_at: republishForm.value.action === 'schedule' ? republishForm.value.scheduled_at : null,
      },
    })
    toast.success(res.message)
    republishModalOpen.value = false
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذرت إعادة النشر', extractErrorMessage(err))
  } finally {
    savingRepublish.value = false
  }
}

const loadPostComments = async (p: any) => {
  loadingComments.value = true
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${p.id}/comments`)
    postComments.value = res.comments || []
  } catch (err: any) {
    toast.error('تعذر جلب التعليقات', extractErrorMessage(err))
  } finally {
    loadingComments.value = false
  }
}

const openCommentsModal = async (p: any) => {
  commentsPost.value = p
  postComments.value = []
  commentReplyDrafts.value = {}
  commentsModalOpen.value = true
  await loadPostComments(p)
}

const replyToCommentItem = async (c: any) => {
  if (!commentsPost.value) return
  const replyText = (commentReplyDrafts.value[c.id] || '').trim()
  if (!replyText) return
  commentBusyId.value = c.id
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${commentsPost.value.id}/comments/${c.id}/reply`, {
      method: 'POST',
      body: { reply: replyText },
    })
    toast.success(res.message)
    commentReplyDrafts.value[c.id] = ''
    await Promise.all([loadPostComments(commentsPost.value), loadPosts()])
  } catch (err: any) {
    toast.error('تعذر إرسال الرد', extractErrorMessage(err))
  } finally {
    commentBusyId.value = null
  }
}

const toggleHideCommentItem = async (c: any) => {
  if (!commentsPost.value) return
  commentBusyId.value = c.id
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${commentsPost.value.id}/comments/${c.id}/toggle-hide`, {
      method: 'POST',
      body: { hide: !c.hidden },
    })
    toast.success(res.message)
    c.hidden = Boolean(res.hidden)
  } catch (err: any) {
    toast.error('تعذر تحديث التعليق', extractErrorMessage(err))
  } finally {
    commentBusyId.value = null
  }
}

const deleteCommentItem = async (c: any) => {
  if (!commentsPost.value) return
  commentBusyId.value = c.id
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${commentsPost.value.id}/comments/${c.id}`, {
      method: 'DELETE',
    })
    toast.success(res.message)
    postComments.value = postComments.value.filter(x => x.id !== c.id)
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذر حذف التعليق', extractErrorMessage(err))
  } finally {
    commentBusyId.value = null
  }
}

const openDeleteModal = (p: any) => {
  deletingPost.value = p
  deleteFromInstagram.value = false
  deleteMetaFailedError.value = ''
  deleteModalOpen.value = true
}

const confirmDeletePost = async (forceLocal = false) => {
  if (!deletingPost.value) return
  deletingBusy.value = true
  deleteMetaFailedError.value = ''
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${deletingPost.value.id}`, {
      method: 'DELETE',
      body: {
        delete_from_instagram: forceLocal ? false : deleteFromInstagram.value,
        force_local: forceLocal,
      },
    })
    toast.success(res.message)
    deleteModalOpen.value = false
    await Promise.all([loadPosts(), loadAnalytics()])
  } catch (err: any) {
    const msg = extractErrorMessage(err)
    if (deleteFromInstagram.value && !forceLocal) {
      deleteMetaFailedError.value = msg
    } else {
      toast.error('تعذر الحذف', msg)
    }
  } finally {
    deletingBusy.value = false
  }
}

const loadSendpulse = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/sendpulse')
    spState.value = res.sendpulse || spState.value
    spIsSuperAdmin.value = Boolean(res.is_super_admin)
    spForm.credential_mode = (spState.value.credential_mode === 'custom' ? 'custom' : 'agency')
    spForm.client_id = spForm.credential_mode === 'custom' ? (spState.value.client_id || '') : ''
    spForm.client_secret = ''
    spForm.bot_id = spState.value.bot_id || ''
    spForm.enabled = Boolean(spState.value.enabled)
    spForm.auto_reply_dm = Boolean(spState.value.auto_reply_dm ?? true)
  } catch {
    // Non-blocking fallback
  }
}

const saveSendpulse = async () => {
  spSaving.value = true
  try {
    const res = await request<any>('/company/channels/instagram/sendpulse/credentials', {
      method: 'POST',
      body: {
        credential_mode: spForm.credential_mode,
        client_id: spForm.client_id.trim() || null,
        client_secret: spForm.client_secret.trim() || null,
        bot_id: spForm.bot_id.trim() || null,
        enabled: spForm.enabled,
        auto_reply_dm: spForm.auto_reply_dm,
      },
    })
    toast.success(res.message)
    if (res.sendpulse) {
      spState.value = res.sendpulse
      spForm.bot_id = res.sendpulse.bot_id || ''
      spForm.client_secret = ''
    }
  } catch (err: any) {
    toast.error('تعذر حفظ إعدادات SendPulse', extractErrorMessage(err))
  } finally {
    spSaving.value = false
  }
}

const syncSendpulseBots = async () => {
  spSyncing.value = true
  try {
    const res = await request<any>('/company/channels/instagram/sendpulse/sync-bots', { method: 'POST' })
    toast.success(res.message)
    if (res.sendpulse) spState.value = res.sendpulse
  } catch (err: any) {
    toast.error('تعذرت مزامنة البوتات', extractErrorMessage(err))
  } finally {
    spSyncing.value = false
  }
}

const disconnectSendpulse = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/sendpulse/disconnect', { method: 'POST' })
    toast.success(res.message)
    if (res.sendpulse) {
      spState.value = res.sendpulse
      spForm.enabled = false
      spForm.bot_id = ''
    }
  } catch (err: any) {
    toast.error('تعذر فصل SendPulse', extractErrorMessage(err))
  }
}

const runSendpulseSim = async () => {
  spSimBusy.value = true
  try {
    const res = await request<any>('/company/channels/instagram/sendpulse/simulate', {
      method: 'POST',
      body: { message: spSimMsg.value },
    })
    spSimReply.value = res.reply || ''
  } catch (err: any) {
    toast.error('تعذرت المحاكاة', extractErrorMessage(err))
  } finally {
    spSimBusy.value = false
  }
}

const copyText = async (val: string) => {
  if (!val) return
  try {
    await navigator.clipboard.writeText(val)
    toast.success('تم النسخ إلى الحافظة')
  } catch {
    toast.warning('تعذر النسخ التلقائي — انسخه يدوياً')
  }
}

onMounted(async () => {
  if (!useAuth().hasChannel('instagram')) {
    toast.warning('قناة إنستقرام غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons', { replace: true })
    return
  }
  if (route.query.oauth === 'success') toast.success('تم ربط حساب انستقرام بنجاح!')
  if (route.query.oauth === 'error') toast.error('فشل الربط', String(route.query.message || ''))
  await Promise.all([loadStatus(), loadSendpulse()])
  if (state.value.connection_status === 'connected' && !spState.value.connected) {
    activeTab.value = 'connect'
  }
  await loadPosts()
})
</script>
