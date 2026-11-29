<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">تقييم رضا العملاء و Google Maps</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          أرسل تقييم 1-5 تلقائياً بعد إتمام الخدمة؛ التقييم الإيجابي يُوجَّه لـ Google Maps والسلبي ينبه الإدارة فوراً.
        </p>
      </div>
      <button
        type="button"
        class="inline-flex items-center gap-2 self-start rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
        @click="sendModalOpen = true"
      >
        <Send class="h-4 w-4" />
        <span>إرسال طلب تقييم يدوياً</span>
      </button>
    </div>

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-slate-400">متوسط التقييم العام</p>
        <p class="mt-1 text-2xl font-black text-[#10B981]">{{ counts.avg_rating ?? 0 }} <span class="text-sm text-slate-400">/ 5</span></p>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-slate-400">إجمالي الطلبات</p>
        <p class="mt-1 text-2xl font-black text-[#181A1F]">{{ counts.all ?? 0 }}</p>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-emerald-600">تم توجيههم لـ Google Maps</p>
        <p class="mt-1 text-2xl font-black text-emerald-600">{{ counts.google_sent ?? 0 }}</p>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-rose-600">تنبيهات التقييم المنخفض</p>
        <p class="mt-1 text-2xl font-black text-rose-600">{{ counts.alerted ?? 0 }}</p>
      </div>
    </div>

    <!-- Settings Card -->
    <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
      <h2 class="text-base font-black text-[#181A1F]">إعدادات التقييم التلقائي وتوجيه Google Maps</h2>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="md:col-span-2">
          <label class="flex cursor-pointer items-center gap-2.5 text-sm font-extrabold text-slate-700">
            <input v-model="settings.feedback_auto_send_on_complete" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
            <span>إرسال رسالة طلب التقييم تلقائياً عند إكمال الموعد أو تسليم الطلب أو حل الشكوى</span>
          </label>
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">رابط التقييم على خرائط قوقل (Google Maps Review URL)</label>
          <input
            v-model="settings.feedback_google_review_url"
            type="url"
            dir="ltr"
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
            placeholder="https://g.page/r/..."
          />
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">الحد الأدنى للنجوم لإرسال رابط Google Maps</label>
          <select
            v-model.number="settings.feedback_min_rating_for_google"
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none"
          >
            <option :value="4">4 نجوم فأعلى (موصى به)</option>
            <option :value="5">5 نجوم فقط</option>
            <option :value="3">3 نجوم فأعلى</option>
          </select>
        </div>

        <div class="md:col-span-2">
          <label class="mb-1 block text-xs font-extrabold text-slate-700">رسالة طلب التقييم المخصصة (اختياري)</label>
          <textarea
            v-model="settings.feedback_prompt_template"
            rows="2"
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
            placeholder="اتركه فارغاً للنص الافتراضي. المتغيرات: {name}، {company}، {code}"
          ></textarea>
        </div>
      </div>

      <div class="flex justify-end">
        <button
          type="button"
          :disabled="savingSettings"
          class="rounded-xl bg-[#1F2227] px-5 py-2.5 text-xs font-black text-white transition hover:bg-[#2A2E35] disabled:opacity-60"
          @click="saveSettings"
        >
          {{ savingSettings ? 'جاري الحفظ...' : 'حفظ إعدادات التقييم' }}
        </button>
      </div>
    </div>

    <!-- Filter Tabs & Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div class="flex items-center gap-6 overflow-x-auto border-b border-gray-100 px-5 pt-3 text-xs font-bold sm:text-sm">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="statusFilter === tab.key ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="statusFilter = tab.key; loadFeedback()"
        >
          <span>{{ tab.label }}</span>
          <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-extrabold text-slate-600">
            {{ counts[tab.key] ?? 0 }}
          </span>
        </button>
      </div>

      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل التقييمات...</div>
      <div v-else-if="!feedbacks.length" class="p-12 text-center text-sm font-bold text-slate-400">
        لا توجد تقييمات مسجلة حالياً.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[780px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3 text-start">العميل</th>
              <th class="px-4 py-3 text-start">المرجع</th>
              <th class="px-4 py-3 text-start">التقييم</th>
              <th class="px-4 py-3 text-start">التعليق</th>
              <th class="px-4 py-3 text-start">الحالة</th>
              <th class="px-4 py-3 text-end">حذف</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="f in feedbacks" :key="f.id">
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ f.customer_name }}</p>
                <p class="text-xs text-slate-400" dir="ltr">{{ f.customer_phone }}</p>
              </td>
              <td class="px-4 py-3.5 text-xs font-bold text-slate-600">
                {{ f.reference_code || f.reference_type }}
              </td>
              <td class="px-4 py-3.5 whitespace-nowrap">
                <span v-if="f.rating" class="inline-flex items-center gap-1 font-black text-[#181A1F]">
                  <Star class="h-4 w-4 fill-emerald-500 text-emerald-500" />
                  <span>{{ f.rating }} / 5</span>
                </span>
                <span v-else class="text-xs text-slate-400">بانتظار الرد</span>
              </td>
              <td class="px-4 py-3.5 max-w-xs">
                <p class="truncate text-xs text-slate-600">{{ f.comment || '—' }}</p>
                <span v-if="f.google_review_sent" class="mt-0.5 inline-block rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-extrabold text-emerald-700">
                  تم إرسال رابط Google Maps ✓
                </span>
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge
                  :label="f.status_label"
                  :tone="f.status === 'submitted' ? 'emerald' : (f.status === 'alerted' ? 'rose' : 'amber')"
                  dot
                />
              </td>
              <td class="px-4 py-3.5 text-end">
                <button
                  type="button"
                  class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                  @click="removeFeedback(f)"
                >
                  <Trash2 class="h-4 w-4" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Send Manual Feedback Modal -->
    <UiModalDialog :open="sendModalOpen" title="إرسال طلب تقييم لعميل" @close="sendModalOpen = false">
      <div class="space-y-4">
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم هاتف / معرّف العميل *</label>
          <input v-model="manualForm.customer_phone" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" placeholder="967771234567" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم العميل (اختياري)</label>
          <input v-model="manualForm.customer_name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">القناة</label>
          <select v-model="manualForm.channel" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none">
            <option value="whatsapp">واتساب</option>
            <option value="instagram">انستقرام</option>
            <option value="messenger">ماسنجر</option>
          </select>
        </div>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="sendModalOpen = false">إلغاء</button>
          <button
            type="button"
            :disabled="sendingManual"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="sendManualRequest"
          >
            {{ sendingManual ? 'جاري الإرسال...' : 'إرسال طلب التقييم' }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { Send, Star, Trash2 } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { hasModule } = useAuth()
const toast = useToast()

const loading = ref(true)
const savingSettings = ref(false)
const sendingManual = ref(false)
const sendModalOpen = ref(false)
const statusFilter = ref('all')
const feedbacks = ref<any[]>([])
const counts = ref<any>({ all: 0, pending: 0, submitted: 0, alerted: 0, google_sent: 0, avg_rating: 0 })

const settings = ref({
  feedback_auto_send_on_complete: true,
  feedback_min_rating_for_google: 4,
  feedback_google_review_url: '',
  feedback_prompt_template: '',
})

const manualForm = ref({
  customer_phone: '',
  customer_name: '',
  channel: 'whatsapp',
})

const tabs = [
  { key: 'all', label: 'الكل' },
  { key: 'alerted', label: 'تنبيهات منخفضة' },
  { key: 'submitted', label: 'تقييمات مكتملة' },
  { key: 'pending', label: 'بانتظار الرد' },
]

const loadFeedback = async () => {
  loading.value = true
  try {
    const res = await request<any>(`/company/feedback?status=${statusFilter.value}`)
    feedbacks.value = res.feedbacks || []
    counts.value = res.counts || {}
    if (res.settings) {
      settings.value = {
        feedback_auto_send_on_complete: Boolean(res.settings.feedback_auto_send_on_complete ?? true),
        feedback_min_rating_for_google: Number(res.settings.feedback_min_rating_for_google ?? 4),
        feedback_google_review_url: res.settings.feedback_google_review_url || '',
        feedback_prompt_template: res.settings.feedback_prompt_template || '',
      }
    }
  } catch (err: any) {
    toast.error('تعذر تحميل التقييمات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const saveSettings = async () => {
  savingSettings.value = true
  try {
    const res = await request<any>('/company/feedback/settings', {
      method: 'PUT',
      body: settings.value,
    })
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  } finally {
    savingSettings.value = false
  }
}

const sendManualRequest = async () => {
  if (!manualForm.value.customer_phone.trim()) {
    toast.warning('تنبيه', 'يرجى إدخال رقم هاتف العميل')
    return
  }
  sendingManual.value = true
  try {
    const res = await request<any>('/company/feedback/request', {
      method: 'POST',
      body: manualForm.value,
    })
    toast.success(res.message)
    sendModalOpen.value = false
    manualForm.value = { customer_phone: '', customer_name: '', channel: 'whatsapp' }
    await loadFeedback()
  } catch (err: any) {
    toast.error('تعذر الإرسال', extractErrorMessage(err))
  } finally {
    sendingManual.value = false
  }
}

const removeFeedback = async (f: any) => {
  if (!confirm('هل تريد حذف هذا السجل؟')) return
  try {
    const res = await request<any>(`/company/feedback/${f.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadFeedback()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(async () => {
  if (!hasModule('feedback')) {
    toast.warning('ميزة تقييم رضا العملاء غير مفعّلة', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons')
    return
  }
  await loadFeedback()
})
</script>
