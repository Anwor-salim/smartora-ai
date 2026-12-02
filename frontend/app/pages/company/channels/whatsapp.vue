<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">ربط الواتساب</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">اختر طريقة ربط الواتساب (الباركود الفوري QR أو Meta Cloud API الرسمي).</p>
      </div>

      <UiStatusBadge
        :label="state.connection_status === 'connected' ? 'متصل ويعمل' : state.connection_status === 'scanning' ? 'بانتظار مسح QR' : 'غير متصل'"
        :tone="state.connection_status === 'connected' ? 'emerald' : state.connection_status === 'scanning' ? 'amber' : 'rose'"
        dot
      />
    </div>

    <div v-if="loading" class="rounded-2xl border border-gray-100 bg-white p-10 text-center text-sm font-bold text-slate-400">
      جاري فحص حالة الواتساب...
    </div>

    <template v-else>
      <!-- Provider Switch -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <button
          type="button"
          class="flex items-center justify-between rounded-2xl border p-5 text-start transition"
          :class="state.whatsapp_provider === 'waha'
            ? 'border-[#10B981] bg-emerald-50/40 shadow-xs'
            : 'border-gray-100 bg-white hover:border-gray-200'"
          @click="switchProvider('waha')"
        >
          <div>
            <p class="text-sm font-black text-[#181A1F]">ربط الباركود الفوري (WAHA QR)</p>
            <p class="mt-1 text-xs text-slate-500">امسح رمز QR من تطبيق واتساب مباشرة في ثوانٍ.</p>
          </div>
          <QrCode class="h-7 w-7 text-emerald-600" />
        </button>

        <button
          type="button"
          class="flex items-center justify-between rounded-2xl border p-5 text-start transition"
          :class="state.whatsapp_provider === 'meta_cloud'
            ? 'border-[#10B981] bg-emerald-50/40 shadow-xs'
            : 'border-gray-100 bg-white hover:border-gray-200'"
          @click="switchProvider('meta_cloud')"
        >
          <div>
            <p class="text-sm font-black text-[#181A1F]">Meta WhatsApp Cloud API الرسمي</p>
            <p class="mt-1 text-xs text-slate-500">ربط رسمي عبر مفاتيح Meta Developers.</p>
          </div>
          <ShieldCheck class="h-7 w-7 text-emerald-600" />
        </button>
      </div>

      <!-- WAHA QR Section -->
      <div v-if="state.whatsapp_provider === 'waha'" class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
          <h3 class="text-base font-black text-[#181A1F]">حالة جلسة الواتساب</h3>

          <div v-if="state.connection_status === 'connected'" class="rounded-2xl border border-emerald-100 bg-emerald-50/70 p-5 space-y-2">
            <p class="text-sm font-black text-emerald-800">الواتساب متصل وجاهز للرد الآلي!</p>
            <p class="text-xs text-emerald-700">الرقم المربوط: <strong dir="ltr">{{ state.whatsapp_number }}</strong></p>
            <p v-if="state.push_name" class="text-xs text-emerald-700">الاسم: {{ state.push_name }}</p>
            <p class="text-xs text-emerald-600">تاريخ الربط: {{ state.connected_at }}</p>
          </div>

          <div v-else class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-gray-200 bg-slate-50 p-6">
            <img v-if="state.qr_code_url" :src="state.qr_code_url" alt="WhatsApp QR" class="h-56 w-56 rounded-2xl border border-gray-200 bg-white p-2 shadow-sm" />
            <p v-else class="text-xs font-bold text-slate-400">اضغط على "تحديث رمز QR" لتوليد رمز الربط.</p>
          </div>

          <div class="flex flex-wrap gap-2">
            <button type="button" class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="checkConnection">
              فحص الاتصال
            </button>
            <button type="button" class="rounded-xl bg-[#1F2227] px-4 py-2 text-xs font-bold text-white hover:bg-[#2A2E35]" @click="generateQr">
              تحديث رمز QR
            </button>
            <button
              v-if="state.connection_status === 'connected'"
              type="button"
              class="rounded-xl bg-rose-50 px-4 py-2 text-xs font-extrabold text-rose-600 hover:bg-rose-100"
              @click="disconnect"
            >
              فصل الجلسة
            </button>
          </div>
        </div>

        <!-- Numbers + Test Send -->
        <div class="space-y-5">
          <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
            <h3 class="text-base font-black text-[#181A1F]">أرقام الواتساب والدعم</h3>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الواتساب</label>
                <UiPhoneInput v-model="numbersForm.whatsapp_number" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الاستقبال / الدعم</label>
                <UiPhoneInput v-model="numbersForm.support_phone" />
              </div>
            </div>
            <button type="button" class="rounded-xl bg-[#1F2227] px-4 py-2 text-xs font-bold text-white" @click="saveNumbers">
              حفظ الأرقام
            </button>
          </div>

          <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-3">
            <h3 class="text-base font-black text-[#181A1F]">إرسال رسالة اختبار</h3>
            <UiPhoneInput v-model="testForm.phone" />
            <textarea v-model="testForm.message" rows="2" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm"></textarea>
            <button type="button" class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white" @click="sendTest">
              إرسال رسالة تجريبية
            </button>
          </div>
        </div>
      </div>

      <!-- Meta Cloud API Section (Simple 3-Field Client App Setup) -->
      <div v-else class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-base font-black text-[#181A1F]">الربط الرسمي (تطبيق وتوكن العميل — 3 حقول فقط)</h3>
            <p class="text-xs font-medium text-slate-500">ربط رسمي مباشر من تطبيق العميل في Meta بدون سجل تجاري أو حظر.</p>
          </div>
          <span class="rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-black text-emerald-700">Done-For-You Ready</span>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">1️⃣ Phone Number ID</label>
            <input v-model="metaForm.meta_phone_number_id" type="text" dir="ltr" placeholder="مثال: 412345678901234" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">2️⃣ التوكن الدائم (System User Token)</label>
            <input v-model="metaForm.meta_access_token" type="password" dir="ltr" placeholder="EAA..." class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">3️⃣ App Secret (لتوقيع الـ Webhook)</label>
            <input v-model="metaForm.meta_app_secret" type="password" dir="ltr" placeholder="مفتاح التطبيق السري من Basic Settings" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
        </div>

        <details class="rounded-xl border border-gray-200 px-3.5 py-2.5 text-xs">
          <summary class="cursor-pointer font-extrabold text-slate-600 select-none">خيارات إضافية اختيارية (WABA ID / Verify Token مخصص)</summary>
          <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">WABA ID (اختياري)</label>
              <input v-model="metaForm.meta_waba_id" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">Verify Token مخصص (اختياري)</label>
              <input v-model="metaForm.meta_verify_token" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs" />
            </div>
          </div>
        </details>

        <ChannelsMetaByoaGuideBox
          :webhook-url="state.meta_webhook_url || ''"
          :verify-token="state.meta_verify_token || ''"
          channel-label="واتساب Meta Cloud"
          id-label="Phone Number ID"
          webhook-fields-hint="messages"
        />

        <div class="flex flex-wrap gap-2">
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669]" @click="saveMeta">
            حفظ وفحص الربط الرسمي
          </button>
          <button v-if="state.connection_status === 'connected'" type="button" class="rounded-xl bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-600" @click="disconnect">
            فصل الاتصال
          </button>
        </div>
      </div>

      <!-- Voice Notes Understanding & Live Tester -->
      <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="flex items-center gap-2.5">
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-[#10B981]">
              <Mic class="h-5 w-5" />
            </div>
            <div>
              <h3 class="text-base font-black text-[#181A1F]">فهم الرسائل الصوتية (اختبار مباشر)</h3>
              <p class="text-xs text-slate-500">تحويل بصمات الصوت الواردة من عملاء الواتساب إلى نص تلقائياً وتمريرها للذكاء الاصطناعي.</p>
            </div>
          </div>

          <UiStatusBadge
            v-if="!hasModule('voice_notes')"
            label="مقفلة 🔒"
            tone="slate"
            dot
          />
          <UiStatusBadge
            v-else
            :label="state.voice_engine_ready ? 'جاهز للتحليل الصوتي' : 'يلزم مفتاح Gemini أو OpenAI في الإعدادات'"
            :tone="state.voice_engine_ready ? 'emerald' : 'amber'"
            dot
          />
        </div>

        <div v-if="!hasModule('voice_notes')" class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 p-4 text-xs">
          <span class="font-bold text-slate-600">ميزة فهم الرسائل الصوتية غير مفعّلة لهذه المنشأة حالياً.</span>
          <NuxtLink to="/company/addons" class="rounded-xl bg-[#10B981] px-4 py-2 font-black text-white hover:bg-[#059669]">
            طلب تفعيل الميزة
          </NuxtLink>
        </div>

        <div v-else class="space-y-4">
          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">رفع ملف صوتي للاختبار (OGG / MP3 / M4A / WAV)</label>
              <input
                ref="voiceFileInput"
                type="file"
                accept="audio/*"
                class="w-full rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2 text-xs font-bold text-slate-700 file:ml-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-1.5 file:text-xs file:font-extrabold file:text-emerald-700"
                @change="onVoiceFileChange"
              />
            </div>

            <div class="flex flex-col justify-end">
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">أو سجل رسالة صوتية من الميكروفون</label>
              <div class="flex flex-wrap items-center gap-2">
                <button
                  v-if="!isRecording"
                  type="button"
                  class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100"
                  @click="startVoiceRecording"
                >
                  <Mic class="h-4 w-4" />
                  <span>بدء التسجيل الصوتي</span>
                </button>
                <button
                  v-else
                  type="button"
                  class="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-4 py-2 text-xs font-black text-white animate-pulse"
                  @click="stopVoiceRecording"
                >
                  <Square class="h-3.5 w-3.5 fill-current" />
                  <span>إيقاف التسجيل</span>
                </button>
                <span v-if="selectedVoiceName" class="truncate text-xs font-bold text-slate-600">{{ selectedVoiceName }}</span>
              </div>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <button
              type="button"
              :disabled="!selectedVoiceFile || testingVoice"
              class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white transition hover:bg-[#059669] disabled:opacity-50"
              @click="submitVoiceTest"
            >
              <Upload class="h-4 w-4" />
              <span>{{ testingVoice ? 'جاري التحليل والرد...' : 'تحليل الصوت واختبار رد البوت' }}</span>
            </button>
          </div>

          <div v-if="voiceTestResult" class="space-y-3 rounded-2xl border border-emerald-200 bg-emerald-50/40 p-4 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="font-black text-emerald-800">نتيجة التحليل الصوتي</span>
              <span v-if="voiceTestResult.engine" class="rounded-lg bg-white px-2 py-0.5 font-mono text-[11px] font-bold text-slate-600">
                {{ voiceTestResult.engine }} {{ voiceTestResult.model ? `(${voiceTestResult.model})` : '' }}
              </span>
            </div>
            <div>
              <p class="font-bold text-slate-500">النص المستخرج من الصوت:</p>
              <p class="mt-1 rounded-xl bg-white p-3 text-sm font-bold text-[#181A1F]">{{ voiceTestResult.transcribed_text }}</p>
            </div>
            <div v-if="voiceTestResult.ai_reply">
              <p class="font-bold text-slate-500">رد البوت الذكي على الرسالة:</p>
              <p class="mt-1 whitespace-pre-line rounded-xl bg-white p-3 text-sm text-slate-700">{{ voiceTestResult.ai_reply }}</p>
            </div>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { QrCode, ShieldCheck, Mic, Square, Upload } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { hasModule } = useAuth()
const toast = useToast()

const loading = ref(true)
const state = ref<any>({})
const numbersForm = ref({ whatsapp_number: '', support_phone: '' })
const metaForm = ref({ meta_phone_number_id: '', meta_waba_id: '', meta_access_token: '', meta_verify_token: '', meta_app_secret: '' })
const testForm = ref({ phone: '', message: 'مرحباً، هذه رسالة تجريبية من نظام سمارتورا!' })

const voiceFileInput = ref<HTMLInputElement | null>(null)
const selectedVoiceFile = ref<File | null>(null)
const selectedVoiceName = ref('')
const testingVoice = ref(false)
const voiceTestResult = ref<any>(null)
const isRecording = ref(false)
let mediaRecorder: MediaRecorder | null = null
let recordedChunks: Blob[] = []

const applyPayload = (res: any) => {
  state.value = res
  numbersForm.value = { whatsapp_number: res.whatsapp_number || '', support_phone: res.support_phone || '' }
  metaForm.value = {
    meta_phone_number_id: res.meta_phone_number_id || '',
    meta_waba_id: res.meta_waba_id || '',
    meta_access_token: res.meta_access_token || '',
    meta_verify_token: res.meta_verify_token || '',
    meta_app_secret: res.meta_app_secret || '',
  }
}

const loadStatus = async () => {
  loading.value = true
  try {
    applyPayload(await request('/company/channels/whatsapp'))
  } catch (err: any) {
    toast.error('تعذر تحميل حالة الواتساب', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const switchProvider = async (provider: string) => {
  try {
    const res = await request<any>('/company/channels/whatsapp/provider', { method: 'POST', body: { provider } })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر تغيير المزود', extractErrorMessage(err))
  }
}

const generateQr = async () => {
  try {
    const res = await request<any>('/company/channels/whatsapp/qr', { method: 'POST' })
    applyPayload(res)
    toast.info(res.message)
  } catch (err: any) {
    toast.error('تعذر تحديث QR', extractErrorMessage(err))
  }
}

const checkConnection = async () => {
  try {
    const res = await request<any>('/company/channels/whatsapp/check', { method: 'POST' })
    applyPayload(res)
    if (res.connection_status === 'connected') toast.success(res.message)
    else toast.warning(res.message)
  } catch (err: any) {
    toast.error('فشل الفحص', extractErrorMessage(err))
  }
}

const disconnect = async () => {
  if (!confirm('هل تريد فصل جلسة الواتساب الحالية؟')) return
  try {
    const res = await request<any>('/company/channels/whatsapp/disconnect', { method: 'POST' })
    applyPayload(res)
    toast.warning(res.message)
  } catch (err: any) {
    toast.error('تعذر الفصل', extractErrorMessage(err))
  }
}

const saveNumbers = async () => {
  try {
    const res = await request<any>('/company/channels/whatsapp/numbers', { method: 'PUT', body: numbersForm.value })
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  }
}

const saveMeta = async () => {
  try {
    const res = await request<any>('/company/channels/whatsapp/meta', { method: 'POST', body: metaForm.value })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر التحقق من Meta', extractErrorMessage(err))
  }
}

const sendTest = async () => {
  try {
    const res = await request<any>('/company/channels/whatsapp/test', { method: 'POST', body: testForm.value })
    toast.success(res.message)
  } catch (err: any) {
    toast.error('فشل الإرسال', extractErrorMessage(err))
  }
}

const onVoiceFileChange = (event: Event) => {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0] || null
  selectedVoiceFile.value = file
  selectedVoiceName.value = file ? file.name : ''
  voiceTestResult.value = null
}

const startVoiceRecording = async () => {
  if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === 'undefined') {
    toast.error('غير مدعوم', 'متصفحك لا يدعم تسجيل الصوت مباشرة، يمكنك رفع ملف صوتي جاهز.')
    return
  }
  try {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
    recordedChunks = []
    mediaRecorder = new MediaRecorder(stream)
    mediaRecorder.ondataavailable = (e) => {
      if (e.data && e.data.size > 0) recordedChunks.push(e.data)
    }
    mediaRecorder.onstop = () => {
      stream.getTracks().forEach(t => t.stop())
      const mime = mediaRecorder?.mimeType || 'audio/webm'
      const ext = mime.includes('ogg') ? 'ogg' : 'webm'
      const blob = new Blob(recordedChunks, { type: mime })
      const file = new File([blob], `voice-test.${ext}`, { type: mime })
      selectedVoiceFile.value = file
      selectedVoiceName.value = `${file.name} (${Math.max(1, Math.round(blob.size / 1024))} KB)`
      voiceTestResult.value = null
    }
    mediaRecorder.start()
    isRecording.value = true
  } catch {
    toast.error('تعذر الوصول للميكروفون', 'تأكد من منح صلاحية الميكروفون في المتصفح.')
  }
}

const stopVoiceRecording = () => {
  if (mediaRecorder && isRecording.value) {
    mediaRecorder.stop()
  }
  isRecording.value = false
}

const submitVoiceTest = async () => {
  if (!selectedVoiceFile.value) return
  testingVoice.value = true
  voiceTestResult.value = null
  try {
    const fd = new FormData()
    fd.append('audio', selectedVoiceFile.value)
    fd.append('run_ai', '1')
    const res = await request<any>('/company/channels/whatsapp/test-voice', {
      method: 'POST',
      body: fd,
    })
    voiceTestResult.value = res
    toast.success(res.message)
  } catch (err: any) {
    toast.error('فشل تحليل الصوت', extractErrorMessage(err))
  } finally {
    testingVoice.value = false
  }
}

onMounted(async () => {
  if (!useAuth().hasChannel('whatsapp')) {
    toast.warning('قناة واتساب غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons', { replace: true })
    return
  }
  loadStatus()
})
</script>
