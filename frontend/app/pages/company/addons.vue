<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">الإضافات والمميزات</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          استعرض القنوات والوحدات الذكية المفعّلة لمنشأتك، واطلب تفعيل أي ميزة إضافية من الإدارة بضغطة زر.
        </p>
      </div>
      <UiStatusBadge
        v-if="industryLabel"
        :label="`المجال: ${industryLabel}`"
        tone="emerald"
        dot
      />
    </div>

    <div v-if="loading" class="grid grid-cols-1 gap-4 md:grid-cols-2">
      <div v-for="n in 4" :key="n" class="h-32 animate-pulse rounded-2xl border border-gray-100 bg-white"></div>
    </div>

    <template v-else-if="payload">
      <!-- Modules Grid -->
      <div class="space-y-3">
        <h2 class="text-sm font-black text-[#181A1F]">الوحدات الذكية والأتمتة</h2>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div
            v-for="mod in payload.catalog.modules"
            :key="mod.key"
            class="flex flex-col justify-between gap-4 rounded-2xl border bg-white p-5 transition"
            :class="isEnabled('module', mod.key) ? 'border-emerald-200' : 'border-gray-100'"
          >
            <div class="flex items-start justify-between gap-3">
              <div>
                <h3 class="text-base font-black text-[#181A1F]">{{ mod.label }}</h3>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ mod.desc }}</p>
              </div>
              <UiStatusBadge
                :label="isEnabled('module', mod.key) ? 'مُفعّلة' : (isPending('module', mod.key) ? 'قيد المراجعة' : 'مقفلة 🔒')"
                :tone="isEnabled('module', mod.key) ? 'emerald' : (isPending('module', mod.key) ? 'amber' : 'slate')"
                dot
              />
            </div>

            <div class="flex items-center justify-end">
              <NuxtLink
                v-if="isEnabled('module', mod.key)"
                :to="moduleRoute(mod.key)"
                class="rounded-xl bg-emerald-50 px-3.5 py-2 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100"
              >
                فتح الصفحة ←
              </NuxtLink>
              <button
                v-else-if="!isPending('module', mod.key)"
                type="button"
                class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white transition hover:bg-[#059669]"
                @click="openRequestModal('module', mod)"
              >
                طلب تفعيل الميزة
              </button>
              <span v-else class="text-xs font-bold text-amber-600">بانتظار موافقة السوبر أدمن...</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Channels Grid -->
      <div class="space-y-3">
        <h2 class="text-sm font-black text-[#181A1F]">قنوات التواصل المتاحة</h2>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
          <div
            v-for="ch in payload.catalog.channels"
            :key="ch.key"
            class="flex flex-col justify-between gap-4 rounded-2xl border bg-white p-5 transition"
            :class="isEnabled('channel', ch.key) ? 'border-emerald-200' : 'border-gray-100'"
          >
            <div>
              <div class="flex items-center justify-between gap-2">
                <h3 class="text-base font-black text-[#181A1F]">{{ ch.label }}</h3>
                <UiStatusBadge
                  :label="isEnabled('channel', ch.key) ? 'مُفعّلة' : (isPending('channel', ch.key) ? 'قيد المراجعة' : 'مقفلة 🔒')"
                  :tone="isEnabled('channel', ch.key) ? 'emerald' : (isPending('channel', ch.key) ? 'amber' : 'slate')"
                />
              </div>
              <p class="mt-1.5 text-xs text-slate-500">{{ ch.desc }}</p>
            </div>

            <div class="flex items-center justify-end">
              <NuxtLink
                v-if="isEnabled('channel', ch.key)"
                :to="`/company/channels/${ch.key}`"
                class="rounded-xl bg-emerald-50 px-3.5 py-2 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100"
              >
                إعدادات القناة ←
              </NuxtLink>
              <button
                v-else-if="!isPending('channel', ch.key)"
                type="button"
                class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white transition hover:bg-[#059669]"
                @click="openRequestModal('channel', ch)"
              >
                طلب التفعيل
              </button>
              <span v-else class="text-xs font-bold text-amber-600">قيد المراجعة</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Previous Requests History -->
      <div v-if="payload.requests.length" class="rounded-2xl border border-gray-100 bg-white p-5">
        <h3 class="mb-3 text-sm font-black text-[#181A1F]">سجل طلباتك السابقة</h3>
        <div class="divide-y divide-gray-100">
          <div v-for="r in payload.requests" :key="r.id" class="flex flex-wrap items-center justify-between gap-3 py-3 text-xs">
            <div>
              <p class="font-extrabold text-[#181A1F]">{{ featureLabel(r.feature_type, r.feature_key) }}</p>
              <p v-if="r.note || r.admin_note" class="mt-0.5 text-slate-500">{{ r.admin_note || r.note }}</p>
            </div>
            <div class="flex items-center gap-2">
              <span class="text-slate-400">{{ r.created_at_formatted }}</span>
              <UiStatusBadge
                :label="r.status === 'approved' ? 'مُفعّل' : (r.status === 'rejected' ? 'مرفوض' : 'قيد الانتظار')"
                :tone="r.status === 'approved' ? 'emerald' : (r.status === 'rejected' ? 'rose' : 'amber')"
              />
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- Request Modal -->
    <UiModalDialog
      :open="Boolean(reqTarget)"
      :title="`طلب تفعيل: ${reqTarget?.item?.label || ''}`"
      @close="reqTarget = null"
    >
      <div class="space-y-4">
        <p class="text-sm text-slate-600">
          سيصل طلبك مباشرةً إلى إدارة المنصة لتفعيل <strong>{{ reqTarget?.item?.label }}</strong> لحساب منشأتك.
        </p>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">ملاحظة للإدارة (اختياري)</label>
          <textarea
            v-model="reqNote"
            rows="3"
            placeholder="مثال: نحتاج تفعيل هذه الخاصية ابتداءً من هذا الأسبوع..."
            class="w-full rounded-xl border border-gray-200 p-3 text-sm focus:border-[#10B981] focus:outline-none"
          ></textarea>
        </div>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="reqTarget = null">إلغاء</button>
          <button type="button" :disabled="submitting" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitRequest">
            {{ submitting ? 'جاري الإرسال...' : 'إرسال الطلب الآن' }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { fetchMe } = useAuth()
const toast = useToast()

const loading = ref(true)
const submitting = ref(false)
const payload = ref<any>(null)
const reqTarget = ref<{ type: 'channel' | 'module'; item: any } | null>(null)
const reqNote = ref('')

const industryLabel = computed(() => {
  const key = payload.value?.industry_type
  return payload.value?.catalog?.industries?.find((i: any) => i.key === key)?.label || ''
})

const isEnabled = (type: 'channel' | 'module', key: string) => {
  if (!payload.value) return false
  return type === 'channel'
    ? (payload.value.enabled_channels || []).includes(key)
    : (payload.value.enabled_modules || []).includes(key)
}

const isPending = (type: 'channel' | 'module', key: string) =>
  (payload.value?.requests || []).some((r: any) => r.feature_type === type && r.feature_key === key && r.status === 'pending')

const featureLabel = (type: string, key: string) => {
  const list = type === 'channel' ? payload.value?.catalog?.channels : payload.value?.catalog?.modules
  return list?.find((x: any) => x.key === key)?.label || key
}

const moduleRoute = (key: string) => ({
  appointments: '/company/appointments',
  orders: '/company/orders',
  complaints: '/company/complaints',
  leads: '/company/leads',
  catalog: '/company/catalog',
  reminders: '/company/reminders',
  feedback: '/company/feedback',
  voice_notes: '/company/channels/whatsapp',
}[key] || '/company')

const loadFeatures = async () => {
  loading.value = true
  try {
    payload.value = await request<any>('/company/features')
    await fetchMe(true)
  } catch (err: any) {
    toast.error('تعذر تحميل الإضافات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const openRequestModal = (type: 'channel' | 'module', item: any) => {
  reqTarget.value = { type, item }
  reqNote.value = ''
}

const submitRequest = async () => {
  if (!reqTarget.value) return
  submitting.value = true
  try {
    const res = await request<any>('/company/features/request', {
      method: 'POST',
      body: {
        feature_type: reqTarget.value.type,
        feature_key: reqTarget.value.item.key,
        note: reqNote.value,
      },
    })
    toast.success(res.message)
    reqTarget.value = null
    await loadFeatures()
  } catch (err: any) {
    toast.error('تعذر الإرسال', extractErrorMessage(err))
  } finally {
    submitting.value = false
  }
}

onMounted(loadFeatures)
</script>
