<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">دليل المميزات والوحدات</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          استعراض شامل لجميع الوحدات الذكية وقنوات التواصل وقوالب المجالات المتاحة في المنصة، ونسبة تفعيلها لدى المنشآت.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <NuxtLink
          to="/admin/feature-requests"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50"
        >
          <Sparkles class="h-4 w-4 text-amber-500" />
          <span>طلبات التفعيل</span>
          <span
            v-if="summary.pending_requests > 0"
            class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-black text-amber-700"
          >
            {{ summary.pending_requests }}
          </span>
        </NuxtLink>

        <NuxtLink
          to="/admin/companies"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669]"
        >
          <Building2 class="h-4 w-4" />
          <span>إدارة المنشآت</span>
        </NuxtLink>
      </div>
    </div>

    <!-- KPI Summary Cards -->
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
      <div class="rounded-2xl border border-gray-100 bg-white p-4 sm:p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold text-slate-500">الوحدات الذكية</span>
          <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
            <Boxes class="h-4.5 w-4.5" />
          </div>
        </div>
        <p class="mt-2 text-2xl font-black text-[#181A1F]">{{ summary.total_modules }}</p>
        <p class="mt-0.5 text-[11px] text-slate-400">وحدات الأتمتة والتشغيل</p>
      </div>

      <div class="rounded-2xl border border-gray-100 bg-white p-4 sm:p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold text-slate-500">قنوات التواصل</span>
          <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-50 text-sky-600">
            <MessageCircle class="h-4.5 w-4.5" />
          </div>
        </div>
        <p class="mt-2 text-2xl font-black text-[#181A1F]">{{ summary.total_channels }}</p>
        <p class="mt-0.5 text-[11px] text-slate-400">واتساب، إنستقرام، ماسنجر</p>
      </div>

      <div class="rounded-2xl border border-gray-100 bg-white p-4 sm:p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold text-slate-500">قوالب المجالات</span>
          <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
            <Layers class="h-4.5 w-4.5" />
          </div>
        </div>
        <p class="mt-2 text-2xl font-black text-[#181A1F]">{{ summary.total_industries }}</p>
        <p class="mt-0.5 text-[11px] text-slate-400">تخصيص تلقائي حسب النشاط</p>
      </div>

      <div class="rounded-2xl border border-gray-100 bg-white p-4 sm:p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold text-slate-500">المنشآت المسجّلة</span>
          <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 text-slate-700">
            <Building2 class="h-4.5 w-4.5" />
          </div>
        </div>
        <div class="mt-2 flex items-center gap-2">
          <p class="text-2xl font-black text-[#181A1F]">{{ summary.total_companies }}</p>
          <span
            v-if="summary.pending_requests > 0"
            class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-extrabold text-amber-700"
          >
            {{ summary.pending_requests }} طلب معلّق
          </span>
        </div>
        <p class="mt-0.5 text-[11px] text-slate-400">إجمالي المنشآت بالمنصة</p>
      </div>
    </div>

    <!-- Section Filter Tabs -->
    <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-bold sm:text-sm">
        <button
          v-for="tab in sectionTabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeSection === tab.key
            ? 'border-[#10B981] text-[#181A1F]'
            : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeSection = tab.key"
        >
          <span>{{ tab.label }}</span>
          <span
            class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
            :class="activeSection === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
          >
            {{ tab.count }}
          </span>
        </button>
      </div>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading" class="grid grid-cols-1 gap-4 md:grid-cols-2">
      <div v-for="n in 4" :key="n" class="h-40 animate-pulse rounded-2xl border border-gray-100 bg-white"></div>
    </div>

    <template v-else>
      <!-- Modules Section -->
      <section v-if="activeSection === 'all' || activeSection === 'modules'" class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-black text-[#181A1F] sm:text-base">الوحدات الذكية والأتمتة</h2>
          <span class="text-xs font-bold text-slate-400">{{ catalog.modules.length }} وحدات</span>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div
            v-for="mod in catalog.modules"
            :key="mod.key"
            class="flex flex-col justify-between gap-4 rounded-2xl border border-gray-100 bg-white p-5 transition hover:border-emerald-200"
          >
            <div class="flex items-start justify-between gap-3">
              <div class="flex items-start gap-3">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                  <component :is="moduleIcon(mod.key)" class="h-5 w-5" />
                </div>
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-base font-black text-[#181A1F]">{{ mod.label }}</h3>
                    <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-bold text-slate-500" dir="ltr">
                      {{ mod.key }}
                    </span>
                  </div>
                  <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ mod.desc }}</p>
                </div>
              </div>

              <span
                v-if="mod.pending_requests_count > 0"
                class="shrink-0 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-extrabold text-amber-700"
              >
                {{ mod.pending_requests_count }} طلب معلّق
              </span>
            </div>

            <div class="space-y-2 border-t border-gray-100 pt-3">
              <div class="flex items-center justify-between text-xs">
                <span class="font-bold text-slate-500">
                  مفعّلة لدى <strong class="text-[#181A1F]">{{ mod.enabled_companies_count }}</strong> من {{ summary.total_companies }} منشأة
                </span>
                <span class="font-extrabold text-emerald-600">{{ adoptionPercent(mod.enabled_companies_count) }}%</span>
              </div>
              <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                <div
                  class="h-full rounded-full bg-[#10B981] transition-all duration-300"
                  :style="{ width: `${adoptionPercent(mod.enabled_companies_count)}%` }"
                ></div>
              </div>
              <div class="flex justify-end pt-1">
                <button
                  type="button"
                  class="rounded-xl bg-slate-100 px-3.5 py-2 text-xs font-extrabold text-slate-700 transition hover:bg-emerald-50 hover:text-emerald-700"
                  @click="openInspect('module', mod.label, mod.key, mod.enabled_companies || [])"
                >
                  عرض المنشآت المفعّلة ({{ mod.enabled_companies_count }})
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Channels Section -->
      <section v-if="activeSection === 'all' || activeSection === 'channels'" class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-black text-[#181A1F] sm:text-base">قنوات التواصل المتاحة</h2>
          <span class="text-xs font-bold text-slate-400">{{ catalog.channels.length }} قنوات</span>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
          <div
            v-for="ch in catalog.channels"
            :key="ch.key"
            class="flex flex-col justify-between gap-4 rounded-2xl border border-gray-100 bg-white p-5 transition hover:border-sky-200"
          >
            <div class="space-y-3">
              <div class="flex items-start justify-between gap-2">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-sky-50 text-sky-600">
                  <component :is="channelIcon(ch.key)" class="h-5 w-5" />
                </div>
                <span
                  v-if="ch.pending_requests_count > 0"
                  class="rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-extrabold text-amber-700"
                >
                  {{ ch.pending_requests_count }} طلب معلّق
                </span>
              </div>

              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <h3 class="text-base font-black text-[#181A1F]">{{ ch.label }}</h3>
                  <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-bold text-slate-500" dir="ltr">
                    {{ ch.key }}
                  </span>
                </div>
                <p class="mt-1.5 text-xs leading-relaxed text-slate-500">{{ ch.desc }}</p>
              </div>
            </div>

            <div class="space-y-2 border-t border-gray-100 pt-3">
              <div class="flex items-center justify-between text-xs">
                <span class="font-bold text-slate-500">
                  مفعّلة لدى <strong class="text-[#181A1F]">{{ ch.enabled_companies_count }}</strong> من {{ summary.total_companies }}
                </span>
                <span class="font-extrabold text-sky-600">{{ adoptionPercent(ch.enabled_companies_count) }}%</span>
              </div>
              <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                <div
                  class="h-full rounded-full bg-sky-500 transition-all duration-300"
                  :style="{ width: `${adoptionPercent(ch.enabled_companies_count)}%` }"
                ></div>
              </div>
              <div class="flex justify-end pt-1">
                <button
                  type="button"
                  class="rounded-xl bg-slate-100 px-3.5 py-2 text-xs font-extrabold text-slate-700 transition hover:bg-sky-50 hover:text-sky-700"
                  @click="openInspect('channel', ch.label, ch.key, ch.enabled_companies || [])"
                >
                  عرض المنشآت المفعّلة ({{ ch.enabled_companies_count }})
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Industries Section -->
      <section v-if="activeSection === 'all' || activeSection === 'industries'" class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-black text-[#181A1F] sm:text-base">قوالب المجالات والقطاعات</h2>
          <span class="text-xs font-bold text-slate-400">{{ catalog.industries.length }} مجالات</span>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
          <div
            v-for="ind in catalog.industries"
            :key="ind.key"
            class="flex flex-col justify-between gap-4 rounded-2xl border border-gray-100 bg-white p-5 transition hover:border-indigo-200"
          >
            <div class="space-y-3">
              <div class="flex items-start justify-between gap-2">
                <div>
                  <h3 class="text-base font-black text-[#181A1F]">{{ ind.label }}</h3>
                  <span class="mt-1 inline-block rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-bold text-slate-500" dir="ltr">
                    {{ ind.key }}
                  </span>
                </div>
                <UiStatusBadge
                  :label="`${ind.companies_count} منشأة`"
                  :tone="ind.companies_count > 0 ? 'indigo' : 'slate'"
                />
              </div>

              <div class="space-y-1.5">
                <p class="text-[11px] font-extrabold text-slate-500">القنوات الافتراضية:</p>
                <div class="flex flex-wrap gap-1.5">
                  <span
                    v-for="cKey in (ind.channels || [])"
                    :key="cKey"
                    class="rounded-lg bg-sky-50 px-2 py-0.5 text-[11px] font-bold text-sky-700"
                  >
                    {{ channelLabel(cKey) }}
                  </span>
                </div>
              </div>

              <div class="space-y-1.5">
                <p class="text-[11px] font-extrabold text-slate-500">الوحدات الافتراضية:</p>
                <div class="flex flex-wrap gap-1.5">
                  <span
                    v-for="mKey in (ind.modules || [])"
                    :key="mKey"
                    class="rounded-lg bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-700"
                  >
                    {{ moduleLabel(mKey) }}
                  </span>
                  <span
                    v-if="!(ind.modules || []).length"
                    class="rounded-lg bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-500"
                  >
                    تخصيص يدوي
                  </span>
                </div>
              </div>
            </div>

            <div class="flex justify-end border-t border-gray-100 pt-3">
              <button
                v-if="ind.companies_count > 0"
                type="button"
                class="rounded-xl bg-slate-100 px-3.5 py-2 text-xs font-extrabold text-slate-700 transition hover:bg-indigo-50 hover:text-indigo-700"
                @click="openInspect('industry', ind.label, ind.key, ind.companies || [])"
              >
                عرض المنشآت ({{ ind.companies_count }})
              </button>
              <span v-else class="text-xs font-medium text-slate-400">لا توجد منشآت بهذا المجال حالياً</span>
            </div>
          </div>
        </div>
      </section>
    </template>

    <!-- Inspect Companies Modal -->
    <UiModalDialog
      :open="Boolean(inspectTarget)"
      :title="inspectTarget ? `${inspectTarget.title} (${inspectTarget.companies.length})` : ''"
      :subtitle="inspectTarget ? `المعرّف: ${inspectTarget.key}` : ''"
      @close="inspectTarget = null"
    >
      <div v-if="inspectTarget" class="space-y-4">
        <div v-if="!inspectTarget.companies.length" class="rounded-2xl bg-slate-50 p-6 text-center text-sm font-bold text-slate-400">
          لا توجد منشآت مفعّلة لهذه الميزة حالياً.
        </div>

        <div v-else class="divide-y divide-gray-100 rounded-2xl border border-gray-100">
          <div
            v-for="comp in inspectTarget.companies"
            :key="comp.id"
            class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
          >
            <div class="flex items-center gap-2.5">
              <Building2 class="h-4 w-4 text-slate-400" />
              <span class="font-bold text-[#181A1F]">{{ comp.name }}</span>
            </div>
            <UiStatusBadge
              :label="companyStatusLabel(comp.status)"
              :tone="companyStatusTone(comp.status)"
              dot
            />
          </div>
        </div>

        <div class="flex items-center justify-between border-t border-gray-100 pt-3">
          <NuxtLink
            to="/admin/companies"
            class="text-xs font-extrabold text-[#10B981] hover:underline"
            @click="inspectTarget = null"
          >
            إدارة الصلاحيات من صفحة المنشآت ←
          </NuxtLink>
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="inspectTarget = null"
          >
            إغلاق
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import {
  Boxes,
  BellRing,
  Building2,
  CalendarCheck,
  Instagram,
  Layers,
  MessageCircle,
  Mic,
  Package,
  Send,
  ShoppingBag,
  Sparkles,
  Star,
  Ticket,
  UserCheck,
} from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const loading = ref(true)
const activeSection = ref<'all' | 'modules' | 'channels' | 'industries'>('all')
const catalog = ref<{ channels: any[]; modules: any[]; industries: any[] }>({
  channels: [],
  modules: [],
  industries: [],
})
const summary = ref({
  total_companies: 0,
  total_channels: 0,
  total_modules: 0,
  total_industries: 0,
  pending_requests: 0,
})
const inspectTarget = ref<{
  kind: 'module' | 'channel' | 'industry'
  title: string
  key: string
  companies: any[]
} | null>(null)

const sectionTabs = computed(() => [
  {
    key: 'all' as const,
    label: 'الكل',
    count: catalog.value.modules.length + catalog.value.channels.length + catalog.value.industries.length,
  },
  { key: 'modules' as const, label: 'الوحدات الذكية', count: catalog.value.modules.length },
  { key: 'channels' as const, label: 'قنوات التواصل', count: catalog.value.channels.length },
  { key: 'industries' as const, label: 'قوالب المجالات', count: catalog.value.industries.length },
])

const moduleIcon = (key: string) => ({
  appointments: CalendarCheck,
  orders: ShoppingBag,
  complaints: Ticket,
  leads: UserCheck,
  catalog: Package,
  reminders: BellRing,
  feedback: Star,
  voice_notes: Mic,
}[key] || Boxes)

const channelIcon = (key: string) => ({
  whatsapp: MessageCircle,
  instagram: Instagram,
  messenger: Send,
}[key] || MessageCircle)

const channelLabel = (key: string) =>
  catalog.value.channels.find(c => c.key === key)?.label || key

const moduleLabel = (key: string) =>
  catalog.value.modules.find(m => m.key === key)?.label || key

const adoptionPercent = (count: number) => {
  const total = summary.value.total_companies
  if (!total) return 0
  return Math.min(100, Math.round((count / total) * 100))
}

const companyStatusLabel = (s: string) => ({
  active: 'نشط',
  pending: 'بانتظار التفعيل',
  suspended: 'متوقف',
  expired: 'منتهي',
}[s] || s)

const companyStatusTone = (s: string): any => ({
  active: 'emerald',
  pending: 'amber',
  suspended: 'rose',
  expired: 'slate',
}[s] || 'slate')

const openInspect = (kind: 'module' | 'channel' | 'industry', title: string, key: string, companies: any[]) => {
  inspectTarget.value = { kind, title, key, companies }
}

const loadCatalog = async () => {
  loading.value = true
  try {
    const res = await request<any>('/admin/feature-catalog')
    catalog.value = {
      channels: res.channels || [],
      modules: res.modules || [],
      industries: res.industries || [],
    }
    summary.value = res.summary || {
      total_companies: 0,
      total_channels: catalog.value.channels.length,
      total_modules: catalog.value.modules.length,
      total_industries: catalog.value.industries.length,
      pending_requests: 0,
    }
  } catch (err: any) {
    toast.error('تعذر تحميل دليل المميزات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

onMounted(loadCatalog)
</script>
