<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">سجل المحادثات العام</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">مراقبة كافة محادثات العملاء عبر جميع المنشآت وقنوات التواصل.</p>
      </div>
    </div>

    <!-- Filter & Channel Tabs Card -->
    <div class="rounded-2xl border border-gray-100 bg-white">
      <div class="flex flex-col gap-3 border-b border-gray-100 p-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="relative flex-1 max-w-md">
          <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="filters.search"
            type="text"
            placeholder="بحث باسم العميل، الرقم، أو نص الرسالة..."
            class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @input="debouncedLoad"
          />
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="filters.company_id"
            class="rounded-xl border border-gray-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
            @change="loadConversations"
          >
            <option value="">جميع المنشآت</option>
            <option v-for="comp in companiesFilter" :key="comp.id" :value="comp.id">{{ comp.name }}</option>
          </select>

          <select
            v-model="filters.ai_paused"
            class="rounded-xl border border-gray-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
            @change="loadConversations"
          >
            <option value="">حالة البوت: الكل</option>
            <option value="0">نشط ويعمل</option>
            <option value="1">متوقف للتدخل البشري</option>
          </select>
        </div>
      </div>

      <!-- Channel Count Tabs -->
      <div class="flex items-center gap-6 overflow-x-auto px-5 pt-3 text-xs font-bold sm:text-sm">
        <button
          v-for="tab in channelTabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="filters.channel === tab.key
            ? 'border-[#10B981] text-[#181A1F]'
            : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="filters.channel = tab.key; loadConversations()"
        >
          <span>{{ tab.label }}</span>
          <span
            class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
            :class="filters.channel === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
          >
            {{ counts[tab.key] ?? 0 }}
          </span>
        </button>
      </div>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل المحادثات...</div>
      <div v-else-if="!items.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد محادثات مطابقة للبحث.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[920px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3.5 text-start">القناة</th>
              <th class="px-4 py-3.5 text-start">المنشأة</th>
              <th class="px-4 py-3.5 text-start">العميل</th>
              <th class="px-4 py-3.5 text-start">آخر رسالة</th>
              <th class="px-4 py-3.5 text-start">الحالة</th>
              <th class="px-4 py-3.5 text-center">الرسائل</th>
              <th class="px-4 py-3.5 text-start">آخر تفاعل</th>
              <th class="px-4 py-3.5 text-end">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="c in items" :key="c.id" class="transition hover:bg-slate-50/50">
              <td class="px-4 py-3.5">
                <UiStatusBadge :label="channelLabel(c.channel)" :tone="channelTone(c.channel)" />
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge :label="c.company_name" tone="indigo" />
              </td>
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ c.customer_name }}</p>
                <p class="font-mono text-xs text-slate-400" dir="ltr">{{ c.customer_identifier }}</p>
              </td>
              <td class="px-4 py-3.5 max-w-[230px]">
                <p class="truncate text-xs text-slate-600">{{ c.last_message || '—' }}</p>
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge
                  :label="c.ai_paused ? 'متوقف للتدخل' : 'نشط'"
                  :tone="c.ai_paused ? 'rose' : 'emerald'"
                  dot
                />
              </td>
              <td class="px-4 py-3.5 text-center">
                <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-extrabold text-slate-700">{{ c.messages_count }}</span>
              </td>
              <td class="px-4 py-3.5 text-xs text-slate-500">
                {{ c.last_interaction_human || '—' }}
              </td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-end gap-1.5">
                  <NuxtLink
                    :to="`/admin/conversations/${c.id}`"
                    class="inline-flex items-center gap-1 rounded-lg bg-[#1F2227] px-2.5 py-1.5 text-xs font-bold text-white hover:bg-[#2A2E35]"
                  >
                    <Eye class="h-3.5 w-3.5" />
                    <span>عرض</span>
                  </NuxtLink>
                  <button
                    type="button"
                    class="rounded-lg px-2.5 py-1.5 text-xs font-extrabold"
                    :class="c.ai_paused ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'bg-amber-50 text-amber-700 hover:bg-amber-100'"
                    @click="togglePause(c)"
                  >
                    {{ c.ai_paused ? 'تفعيل' : 'إيقاف' }}
                  </button>
                  <button
                    type="button"
                    class="rounded-lg bg-slate-100 p-1.5 text-slate-600 hover:bg-slate-200"
                    title="تصفير السياق"
                    @click="resetContext(c)"
                  >
                    <RotateCcw class="h-4 w-4" />
                  </button>
                  <button
                    type="button"
                    class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                    title="حذف المحادثة"
                    @click="deleteConv(c)"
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
</template>

<script setup lang="ts">
import { Search, Eye, RotateCcw, Trash2 } from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const loading = ref(true)
const items = ref<any[]>([])
const companiesFilter = ref<any[]>([])
const counts = ref<any>({ all: 0, whatsapp: 0, instagram: 0, messenger: 0, paused: 0 })
const filters = ref({ search: '', channel: 'all', ai_paused: '', company_id: '' })

const channelTabs = [
  { key: 'all', label: 'الكل' },
  { key: 'whatsapp', label: 'واتساب' },
  { key: 'instagram', label: 'انستقرام' },
  { key: 'messenger', label: 'ماسنجر' },
  { key: 'paused', label: 'المتوقفة يدوياً' },
]

const channelLabel = (ch: string) => ({ instagram: 'انستقرام', messenger: 'ماسنجر', whatsapp: 'واتساب' }[ch] || ch)
const channelTone = (ch: string): any => ({ instagram: 'rose', messenger: 'sky', whatsapp: 'emerald' }[ch] || 'slate')

let searchTimer: any = null
const debouncedLoad = () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(loadConversations, 350)
}

const loadConversations = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (filters.value.channel !== 'all') params.set('channel', filters.value.channel)
    if (filters.value.company_id) params.set('company_id', String(filters.value.company_id))
    if (filters.value.ai_paused !== '') params.set('ai_paused', filters.value.ai_paused)
    if (filters.value.search.trim()) params.set('search', filters.value.search.trim())

    const res = await request<any>(`/admin/conversations?${params.toString()}`)
    items.value = res.conversations || []
    counts.value = res.counts || {}
    companiesFilter.value = res.companies_filter || []
  } catch (err: any) {
    toast.error('تعذر تحميل المحادثات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const togglePause = async (c: any) => {
  try {
    const res = await request<any>(`/admin/conversations/${c.id}/toggle-pause`, { method: 'POST' })
    toast.success(res.message)
    await loadConversations()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const resetContext = async (c: any) => {
  try {
    const res = await request<any>(`/admin/conversations/${c.id}/reset-context`, { method: 'POST' })
    toast.success(res.message)
    await loadConversations()
  } catch (err: any) {
    toast.error('تعذر التصفير', extractErrorMessage(err))
  }
}

const deleteConv = async (c: any) => {
  try {
    const res = await request<any>(`/admin/conversations/${c.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadConversations()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(loadConversations)
</script>
