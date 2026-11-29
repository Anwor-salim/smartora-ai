<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">التذكيرات التلقائية والمتابعة</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          أرسل تذكيرات مجدولة تلقائياً قبل المواعيد المؤكدة وتابع العملاء الذين توقفوا قبل إتمام الحجز أو الطلب.
        </p>
      </div>
      <button
        type="button"
        :disabled="running"
        class="inline-flex items-center gap-2 self-start rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60 sm:text-sm"
        @click="runNow"
      >
        <RefreshCw class="h-4 w-4" :class="running ? 'animate-spin' : ''" />
        <span>{{ running ? 'جاري الفحص...' : 'تشغيل الفحص والإرسال الآن' }}</span>
      </button>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-slate-400">مواعيد مؤكدة قادمة</p>
        <p class="mt-1 text-2xl font-black text-[#181A1F]">{{ stats.upcoming_count ?? 0 }}</p>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-emerald-600">تذكيرات 24 ساعة مُرسلة</p>
        <p class="mt-1 text-2xl font-black text-[#10B981]">{{ stats.sent_24h_count ?? 0 }}</p>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-sky-600">تذكيرات ساعتين مُرسلة</p>
        <p class="mt-1 text-2xl font-black text-sky-600">{{ stats.sent_2h_count ?? 0 }}</p>
      </div>
    </div>

    <!-- Settings Card -->
    <div v-if="loading" class="h-56 animate-pulse rounded-2xl border border-gray-100 bg-white"></div>
    <div v-else class="rounded-2xl border border-gray-100 bg-white p-6 space-y-5">
      <h2 class="text-base font-black text-[#181A1F]">إعدادات الجدولة التلقائية</h2>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition hover:border-[#10B981]">
          <input v-model="settings.reminders_24h_enabled" type="checkbox" class="mt-1 h-4 w-4 accent-[#10B981]" />
          <div>
            <p class="text-sm font-black text-[#181A1F]">تذكير قبل 24 ساعة</p>
            <p class="mt-1 text-xs text-slate-500">يرسل رسالة تذكير تلقائية للعميل قبل يوم من الموعد المؤكد.</p>
          </div>
        </label>

        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition hover:border-[#10B981]">
          <input v-model="settings.reminders_2h_enabled" type="checkbox" class="mt-1 h-4 w-4 accent-[#10B981]" />
          <div>
            <p class="text-sm font-black text-[#181A1F]">تذكير قبل ساعتين</p>
            <p class="mt-1 text-xs text-slate-500">تذكير سريع قبل الموعد بساعتين لتقليل نسبة التغيب.</p>
          </div>
        </label>

        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition hover:border-[#10B981]">
          <input v-model="settings.abandoned_followup_enabled" type="checkbox" class="mt-1 h-4 w-4 accent-[#10B981]" />
          <div>
            <p class="text-sm font-black text-[#181A1F]">متابعة الطلبات المتوقفة</p>
            <p class="mt-1 text-xs text-slate-500">رسالة متابعة لطيفة بعد ساعة لمن بدأ حجزاً أو طلباً ولم يكمله.</p>
          </div>
        </label>
      </div>

      <div>
        <label class="mb-1.5 block text-xs font-extrabold text-slate-700">قالب رسالة التذكير المخصص (اختياري)</label>
        <textarea
          v-model="settings.reminder_template"
          rows="3"
          class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm focus:border-[#10B981] focus:outline-none"
          placeholder="اتركه فارغاً لاستخدام القالب الافتراضي. المتغيرات المتاحة: {name}، {company}، {date}، {time}، {code}"
        ></textarea>
        <p class="mt-1 text-[11px] text-slate-400">
          المتغيرات المتاحة: <code class="rounded bg-slate-100 px-1.5 py-0.5">{name}</code>
          <code class="rounded bg-slate-100 px-1.5 py-0.5">{company}</code>
          <code class="rounded bg-slate-100 px-1.5 py-0.5">{date}</code>
          <code class="rounded bg-slate-100 px-1.5 py-0.5">{time}</code>
          <code class="rounded bg-slate-100 px-1.5 py-0.5">{code}</code>
        </p>
      </div>

      <div class="flex justify-end">
        <button
          type="button"
          :disabled="saving"
          class="rounded-xl bg-[#1F2227] px-5 py-2.5 text-xs font-black text-white transition hover:bg-[#2A2E35] disabled:opacity-60"
          @click="saveSettings"
        >
          {{ saving ? 'جاري الحفظ...' : 'حفظ الإعدادات' }}
        </button>
      </div>
    </div>

    <!-- Upcoming Schedule Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="text-sm font-black text-[#181A1F]">المواعيد المؤكدة القادمة وحالة التذكير</h3>
      </div>
      <div v-if="!upcoming.length" class="p-10 text-center text-sm font-bold text-slate-400">
        لا توجد مواعيد مؤكدة قادمة حالياً.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[740px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3 text-start">رقم الحجز</th>
              <th class="px-4 py-3 text-start">العميل</th>
              <th class="px-4 py-3 text-start">الموعد</th>
              <th class="px-4 py-3 text-start">تذكير 24 ساعة</th>
              <th class="px-4 py-3 text-start">تذكير ساعتين</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="a in upcoming" :key="a.id">
              <td class="px-4 py-3 font-extrabold text-[#181A1F]">{{ a.booking_code }}</td>
              <td class="px-4 py-3">
                <p class="font-bold text-[#181A1F]">{{ a.customer_name || 'عميل' }}</p>
                <p class="text-xs text-slate-400" dir="ltr">{{ a.customer_phone }}</p>
              </td>
              <td class="px-4 py-3 whitespace-nowrap">
                <span class="font-bold text-[#181A1F]">{{ a.appointment_date }}</span>
                <span v-if="a.appointment_time" class="mr-2 text-xs text-slate-500">{{ a.appointment_time }}</span>
              </td>
              <td class="px-4 py-3">
                <UiStatusBadge
                  :label="a.reminder_24h_sent_at ? `أُرسل (${a.reminder_24h_sent_at})` : 'بانتظار الموعد'"
                  :tone="a.reminder_24h_sent_at ? 'emerald' : 'slate'"
                />
              </td>
              <td class="px-4 py-3">
                <UiStatusBadge
                  :label="a.reminder_2h_sent_at ? `أُرسل (${a.reminder_2h_sent_at})` : 'بانتظار الموعد'"
                  :tone="a.reminder_2h_sent_at ? 'sky' : 'slate'"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { RefreshCw } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { hasModule } = useAuth()
const toast = useToast()

const loading = ref(true)
const saving = ref(false)
const running = ref(false)
const stats = ref<any>({})
const upcoming = ref<any[]>([])
const settings = ref({
  reminders_24h_enabled: true,
  reminders_2h_enabled: true,
  abandoned_followup_enabled: false,
  reminder_template: '',
})

const loadReminders = async () => {
  loading.value = true
  try {
    const res = await request<any>('/company/reminders')
    settings.value = {
      reminders_24h_enabled: Boolean(res.settings?.reminders_24h_enabled ?? true),
      reminders_2h_enabled: Boolean(res.settings?.reminders_2h_enabled ?? true),
      abandoned_followup_enabled: Boolean(res.settings?.abandoned_followup_enabled ?? false),
      reminder_template: res.settings?.reminder_template || '',
    }
    stats.value = res.stats || {}
    upcoming.value = res.upcoming || []
  } catch (err: any) {
    toast.error('تعذر تحميل التذكيرات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const saveSettings = async () => {
  saving.value = true
  try {
    const res = await request<any>('/company/reminders/settings', {
      method: 'PUT',
      body: settings.value,
    })
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر حفظ الإعدادات', extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

const runNow = async () => {
  running.value = true
  try {
    const res = await request<any>('/company/reminders/run-now', { method: 'POST' })
    toast.success(res.message)
    await loadReminders()
  } catch (err: any) {
    toast.error('تعذر التشغيل', extractErrorMessage(err))
  } finally {
    running.value = false
  }
}

onMounted(async () => {
  if (!hasModule('reminders')) {
    toast.warning('ميزة التذكيرات غير مفعّلة', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons')
    return
  }
  await loadReminders()
})
</script>
