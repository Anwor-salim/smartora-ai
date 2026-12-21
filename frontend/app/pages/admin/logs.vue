<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">سجل أخطاء النظام (Laravel Logs)</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          متابعة فورية لأخطاء الخادم، استدعاءات Gemini AI، قنوات الواتساب والتواصل، والتفاصيل الفنية الكاملة من ملفات السجل.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2.5 text-xs font-bold transition"
          :class="autoRefresh
            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
            : 'border-gray-200 bg-white text-slate-700 hover:bg-slate-50'"
          @click="toggleAutoRefresh"
        >
          <span
            class="h-2 w-2 rounded-full"
            :class="autoRefresh ? 'animate-pulse bg-emerald-500' : 'bg-slate-300'"
          ></span>
          <span>{{ autoRefresh ? 'تحديث تلقائي (10ث)' : 'تحديث تلقائي' }}</span>
        </button>

        <button
          type="button"
          :disabled="loading"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
          @click="loadLogs"
        >
          <RefreshCw class="h-4 w-4" :class="loading ? 'animate-spin' : ''" />
          <span>تحديث</span>
        </button>

        <button
          v-if="currentFile.exists && currentFile.size_bytes > 0"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-rose-50 px-3.5 py-2.5 text-xs font-black text-rose-600 transition hover:bg-rose-100"
          @click="clearModalOpen = true"
        >
          <Trash2 class="h-4 w-4" />
          <span>تفريغ السجل</span>
        </button>
      </div>
    </div>

    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
      <button
        type="button"
        class="rounded-2xl border bg-white p-4 text-start transition hover:shadow-xs"
        :class="level === 'all' ? 'border-[#10B981] ring-2 ring-emerald-500/15' : 'border-gray-100'"
        @click="setLevel('all')"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold text-slate-500">إجمالي السجلات</span>
          <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
            <Terminal class="h-4 w-4" />
          </span>
        </div>
        <p class="mt-2 text-2xl font-black text-[#181A1F]">{{ counts.all }}</p>
        <p class="mt-0.5 text-[11px] text-slate-400">{{ currentFile.name }} · {{ currentFile.size_formatted }}</p>
      </button>

      <button
        type="button"
        class="rounded-2xl border bg-white p-4 text-start transition hover:shadow-xs"
        :class="level === 'errors' ? 'border-rose-500 ring-2 ring-rose-500/15' : 'border-gray-100'"
        @click="setLevel('errors')"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold text-slate-500">الأخطاء الحرجة</span>
          <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
            <XCircle class="h-4 w-4" />
          </span>
        </div>
        <p class="mt-2 text-2xl font-black" :class="counts.errors > 0 ? 'text-rose-600' : 'text-[#181A1F]'">
          {{ counts.errors }}
        </p>
        <p class="mt-0.5 text-[11px] text-slate-400">ERROR / CRITICAL / ALERT</p>
      </button>

      <button
        type="button"
        class="rounded-2xl border bg-white p-4 text-start transition hover:shadow-xs"
        :class="level === 'warning' ? 'border-amber-500 ring-2 ring-amber-500/15' : 'border-gray-100'"
        @click="setLevel('warning')"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold text-slate-500">التحذيرات</span>
          <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
            <AlertTriangle class="h-4 w-4" />
          </span>
        </div>
        <p class="mt-2 text-2xl font-black" :class="counts.warning > 0 ? 'text-amber-600' : 'text-[#181A1F]'">
          {{ counts.warning }}
        </p>
        <p class="mt-0.5 text-[11px] text-slate-400">WARNING (مثل فشل Gemini / Webhook)</p>
      </button>

      <button
        type="button"
        class="rounded-2xl border bg-white p-4 text-start transition hover:shadow-xs"
        :class="level === 'info' ? 'border-sky-500 ring-2 ring-sky-500/15' : 'border-gray-100'"
        @click="setLevel('info')"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold text-slate-500">معلومات وأحداث</span>
          <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-50 text-sky-600">
            <Info class="h-4 w-4" />
          </span>
        </div>
        <p class="mt-2 text-2xl font-black text-[#181A1F]">{{ counts.info }}</p>
        <p class="mt-0.5 text-[11px] text-slate-400">INFO / NOTICE</p>
      </button>
    </div>

    <!-- Filters & Search Toolbar -->
    <div class="rounded-2xl border border-gray-100 bg-white p-4 space-y-4">
      <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <!-- Search -->
        <div class="relative flex-1">
          <Search class="pointer-events-none absolute top-1/2 right-3.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="search"
            type="text"
            placeholder="ابحث في السجلات (مثلاً: Gemini، 429، 403، WhatsApp، SQLSTATE، Exception...)"
            class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium text-[#181A1F] placeholder:text-slate-400 focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @input="onSearchInput"
          />
        </div>

        <!-- File & Limit Controls -->
        <div class="flex flex-wrap items-center gap-2">
          <select
            v-if="files.length > 0"
            v-model="selectedFile"
            class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
            @change="loadLogs"
          >
            <option v-for="f in files" :key="f.name" :value="f.name">
              {{ f.name }} ({{ f.size_formatted }})
            </option>
          </select>

          <select
            v-model.number="limit"
            class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
            @change="loadLogs"
          >
            <option :value="50">آخر 50 سجل</option>
            <option :value="100">آخر 100 سجل</option>
            <option :value="250">آخر 250 سجل</option>
            <option :value="500">آخر 500 سجل</option>
          </select>
        </div>
      </div>

      <!-- Level Filter Tabs -->
      <div class="flex items-center gap-5 overflow-x-auto border-t border-gray-100 pt-3 text-xs font-bold sm:text-sm">
        <button
          v-for="tab in levelTabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-2 transition"
          :class="level === tab.key
            ? 'border-[#10B981] text-[#181A1F]'
            : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="setLevel(tab.key)"
        >
          <span>{{ tab.label }}</span>
          <span
            class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
            :class="tabBadgeClass(tab.key)"
          >
            {{ counts[tab.key] ?? 0 }}
          </span>
        </button>
      </div>
    </div>

    <!-- Truncated Tail Notice -->
    <div
      v-if="currentFile.truncated"
      class="flex items-center gap-2.5 rounded-2xl border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs font-bold text-amber-800"
    >
      <AlertTriangle class="h-4 w-4 shrink-0 text-amber-600" />
      <span>
        حجم ملف السجل ({{ currentFile.size_formatted }}) كبير، لذلك يتم عرض أحدث 2 MB من السجل لضمان سرعة التصفح. يمكنك تفريغ السجل في أي وقت.
      </span>
    </div>

    <!-- Log Entries List -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 bg-slate-50/60 px-5 py-3 text-xs">
        <span class="font-bold text-slate-600">
          عرض {{ entries.length }} من أصل {{ totalMatched }} نتيجة مطابقة
        </span>
        <span v-if="currentFile.modified_at" class="font-mono text-[11px] text-slate-400" dir="ltr">
          Last updated: {{ currentFile.modified_at }}
        </span>
      </div>

      <div v-if="loading && !entries.length" class="p-12 text-center text-sm font-bold text-slate-400">
        جاري قراءة سجل النظام...
      </div>

      <div v-else-if="!entries.length" class="p-12 text-center">
        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600">
          <CheckCircle2 class="h-6 w-6" />
        </div>
        <p class="text-sm font-extrabold text-[#181A1F]">لا توجد سجلات مطابقة</p>
        <p class="mt-1 text-xs text-slate-400">
          {{ currentFile.exists ? 'لا توجد أخطاء أو إدخالات تطابق الفلتر الحالي.' : 'لم يتم إنشاء ملف laravel.log بعد.' }}
        </p>
      </div>

      <div v-else class="divide-y divide-gray-100">
        <div
          v-for="entry in entries"
          :key="entry.id"
          class="p-4 transition hover:bg-slate-50/60"
          :class="entry.is_error ? 'bg-rose-50/15' : ''"
        >
          <div class="flex flex-col gap-2.5 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 flex-1 space-y-1.5">
              <!-- Meta Row -->
              <div class="flex flex-wrap items-center gap-2">
                <span
                  class="inline-flex items-center rounded-lg px-2 py-0.5 text-[11px] font-black uppercase tracking-wide"
                  :class="levelBadgeClass(entry.level)"
                >
                  {{ entry.level }}
                </span>

                <span class="font-mono text-xs font-semibold text-slate-500" dir="ltr">
                  {{ entry.timestamp }}
                </span>

                <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-bold text-slate-500">
                  {{ entry.environment }}
                </span>
              </div>

              <!-- Message -->
              <p
                class="break-words text-xs font-bold leading-relaxed text-[#181A1F] sm:text-[13px]"
                dir="auto"
              >
                {{ entry.message }}
              </p>
            </div>

            <!-- Entry Actions -->
            <div class="flex shrink-0 items-center gap-1.5 self-end sm:self-start">
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-[11px] font-bold text-slate-600 transition hover:bg-slate-50"
                title="نسخ تفاصيل الخطأ"
                @click="copyEntry(entry)"
              >
                <Check v-if="copiedId === entry.id" class="h-3.5 w-3.5 text-emerald-600" />
                <Copy v-else class="h-3.5 w-3.5" />
                <span>{{ copiedId === entry.id ? 'تم النسخ' : 'نسخ' }}</span>
              </button>

              <button
                v-if="entry.has_context"
                type="button"
                class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-[11px] font-extrabold transition"
                :class="expandedIds[entry.id]
                  ? 'bg-[#1F2227] text-white'
                  : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'"
                @click="toggleExpand(entry.id)"
              >
                <span>{{ expandedIds[entry.id] ? 'إخفاء التتبع' : 'Stack Trace' }}</span>
                <ChevronUp v-if="expandedIds[entry.id]" class="h-3.5 w-3.5" />
                <ChevronDown v-else class="h-3.5 w-3.5" />
              </button>
            </div>
          </div>

          <!-- Expandable Stack Trace / Context -->
          <div
            v-if="entry.has_context && expandedIds[entry.id]"
            class="mt-3 overflow-x-auto rounded-xl bg-[#181A1F] p-4 text-left"
            dir="ltr"
          >
            <pre class="max-h-96 overflow-y-auto whitespace-pre-wrap break-all font-mono text-[11px] leading-relaxed text-slate-200">{{ entry.context }}</pre>
          </div>
        </div>
      </div>
    </div>

    <!-- Confirm Clear Log Modal -->
    <UiModalDialog :open="clearModalOpen" title="تأكيد تفريغ ملف السجل" @close="clearModalOpen = false">
      <div class="space-y-4">
        <p class="text-sm leading-relaxed text-slate-600">
          هل أنت متأكد من رغبتك في تفريغ محتوى ملف السجل
          <span class="font-mono font-extrabold text-[#181A1F]" dir="ltr">{{ currentFile.name }}</span>؟
          سيتم مسح جميع السطور الحالية نهائياً ولن يؤثر ذلك على عمل النظام أو الإشعارات المحفوظة.
        </p>

        <div class="flex justify-end gap-2 pt-2">
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="clearModalOpen = false"
          >
            إلغاء
          </button>
          <button
            type="button"
            :disabled="clearing"
            class="rounded-xl bg-rose-600 px-5 py-2 text-xs font-black text-white transition hover:bg-rose-700 disabled:opacity-60"
            @click="confirmClearLogs"
          >
            {{ clearing ? 'جاري التفريغ...' : 'نعم، تفريغ السجل' }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import {
  Terminal,
  RefreshCw,
  Trash2,
  Search,
  XCircle,
  AlertTriangle,
  Info,
  CheckCircle2,
  Copy,
  Check,
  ChevronDown,
  ChevronUp,
} from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const loading = ref(true)
const clearing = ref(false)
const clearModalOpen = ref(false)
const autoRefresh = ref(false)

const level = ref('all')
const search = ref('')
const limit = ref(100)
const selectedFile = ref('')

const files = ref<any[]>([])
const currentFile = ref<any>({
  name: 'laravel.log',
  exists: false,
  size_bytes: 0,
  size_formatted: '0 B',
  modified_at: null,
  truncated: false,
})
const counts = ref<any>({ all: 0, errors: 0, warning: 0, info: 0, debug: 0 })
const totalMatched = ref(0)
const entries = ref<any[]>([])
const expandedIds = ref<Record<string, boolean>>({})
const copiedId = ref<string | null>(null)

const errorLogsBadge = useState<number>('admin_error_logs_badge', () => 0)

let searchDebounce: ReturnType<typeof setTimeout> | null = null
let refreshTimer: ReturnType<typeof setInterval> | null = null

const levelTabs = [
  { key: 'all', label: 'الكل' },
  { key: 'errors', label: 'الأخطاء فقط' },
  { key: 'warning', label: 'تحذيرات' },
  { key: 'info', label: 'معلومات' },
  { key: 'debug', label: 'تصحيح (Debug)' },
]

const tabBadgeClass = (key: string) => {
  if (key === 'errors' && (counts.value.errors ?? 0) > 0) {
    return 'bg-rose-100 text-rose-700'
  }
  if (key === 'warning' && (counts.value.warning ?? 0) > 0) {
    return 'bg-amber-100 text-amber-700'
  }
  return level.value === key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'
}

const levelBadgeClass = (lvl: string) => {
  switch (lvl) {
    case 'emergency':
    case 'alert':
    case 'critical':
    case 'error':
      return 'bg-rose-100 text-rose-700'
    case 'warning':
      return 'bg-amber-100 text-amber-700'
    case 'info':
    case 'notice':
      return 'bg-sky-100 text-sky-700'
    default:
      return 'bg-slate-100 text-slate-600'
  }
}

const loadLogs = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    params.set('level', level.value)
    params.set('limit', String(limit.value))
    if (search.value.trim()) {
      params.set('search', search.value.trim())
    }
    if (selectedFile.value) {
      params.set('file', selectedFile.value)
    }

    const res = await request<any>(`/admin/logs?${params.toString()}`)
    files.value = res.files || []
    currentFile.value = res.current_file || currentFile.value
    if (!selectedFile.value && currentFile.value?.name) {
      selectedFile.value = currentFile.value.name
    }
    counts.value = res.counts || { all: 0, errors: 0, warning: 0, info: 0, debug: 0 }
    totalMatched.value = res.total_matched ?? 0
    entries.value = res.entries || []
    errorLogsBadge.value = counts.value.errors ?? 0
  } catch (err: any) {
    toast.error('تعذر قراءة سجل الأخطاء', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const setLevel = (next: string) => {
  level.value = next
  loadLogs()
}

const onSearchInput = () => {
  if (searchDebounce) clearTimeout(searchDebounce)
  searchDebounce = setTimeout(() => {
    loadLogs()
  }, 300)
}

const toggleExpand = (id: string) => {
  expandedIds.value[id] = !expandedIds.value[id]
}

const copyEntry = async (entry: any) => {
  const fullText = [
    `[${entry.timestamp}] ${entry.environment}.${String(entry.level).toUpperCase()}: ${entry.message}`,
    entry.context ? entry.context : '',
  ]
    .filter(Boolean)
    .join('\n')

  try {
    await navigator.clipboard.writeText(fullText)
    copiedId.value = entry.id
    toast.success('تم نسخ تفاصيل السجل')
    setTimeout(() => {
      if (copiedId.value === entry.id) copiedId.value = null
    }, 1800)
  } catch {
    toast.error('تعذر النسخ إلى الحافظة')
  }
}

const confirmClearLogs = async () => {
  clearing.value = true
  try {
    const query = selectedFile.value ? `?file=${encodeURIComponent(selectedFile.value)}` : ''
    const res = await request<any>(`/admin/logs${query}`, { method: 'DELETE' })
    toast.success(res.message || 'تم تفريغ السجل بنجاح')
    clearModalOpen.value = false
    expandedIds.value = {}
    await loadLogs()
  } catch (err: any) {
    toast.error('تعذر تفريغ السجل', extractErrorMessage(err))
  } finally {
    clearing.value = false
  }
}

const toggleAutoRefresh = () => {
  autoRefresh.value = !autoRefresh.value
  if (refreshTimer) {
    clearInterval(refreshTimer)
    refreshTimer = null
  }
  if (autoRefresh.value) {
    refreshTimer = setInterval(() => {
      if (!loading.value) {
        loadLogs()
      }
    }, 10000)
  }
}

onMounted(loadLogs)

onBeforeUnmount(() => {
  if (searchDebounce) clearTimeout(searchDebounce)
  if (refreshTimer) clearInterval(refreshTimer)
})
</script>
