<template>
  <div class="space-y-6">
    <!-- Top Page Header -->
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">لوحة تحكم السوبر أدمن</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          نظرة شاملة على المنشآت المشتركة، حالات الاشتراك، نشاط القنوات، التنبيهات الفورية، وحركة المحادثات والحجوزات.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <NuxtLink
          to="/admin/companies"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
        >
          <Building2 class="h-4 w-4" />
          <span>إدارة المنشآت</span>
        </NuxtLink>

        <NuxtLink
          to="/admin/health"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 sm:text-sm"
        >
          <Activity class="h-4 w-4 text-emerald-600" />
          <span>صحة النظام</span>
        </NuxtLink>

        <NuxtLink
          to="/admin/logs"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 sm:text-sm"
        >
          <Terminal class="h-4 w-4 text-rose-500" />
          <span>سجل الأخطاء</span>
          <span
            v-if="data?.kpis?.log_errors_count"
            class="rounded-full bg-rose-500 px-1.5 py-0.5 text-[10px] font-black text-white"
          >
            {{ data.kpis.log_errors_count }}
          </span>
        </NuxtLink>

        <NuxtLink
          to="/admin/notifications"
          class="inline-flex items-center gap-2 rounded-xl bg-[#1F2227] px-4 py-2.5 text-xs font-bold text-white transition hover:bg-[#2A2E35] sm:text-sm"
        >
          <Bell class="h-4 w-4" />
          <span>التنبيهات</span>
          <span
            v-if="data?.kpis?.unread_notifications"
            class="rounded-full bg-[#10B981] px-1.5 py-0.5 text-[10px] font-black text-white"
          >
            {{ data.kpis.unread_notifications }}
          </span>
        </NuxtLink>

        <select
          v-model="range"
          class="rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none sm:text-sm"
          @change="loadDashboard"
        >
          <option value="all">كل الأوقات (الافتراضي)</option>
          <option value="today">اليوم</option>
          <option value="7d">آخر 7 أيام</option>
          <option value="30d">آخر 30 يوماً</option>
        </select>
      </div>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading && !data" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="n in 7" :key="n" class="h-28 animate-pulse rounded-2xl border border-gray-100 bg-white"></div>
    </div>

    <template v-else-if="data">
      <!-- Row 1: 3 Primary KPI Cards -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <UiKpiCard
          label="إجمالي المنشآت والشركات"
          :value="data.kpis.total_companies"
          unit="منشأة"
          tone="emerald"
          to="/admin/companies"
          :dots="[
            { label: `${data.kpis.active_companies} نشطة`, color: '#10B981' },
            { label: `${data.kpis.pending_companies} بانتظار التفعيل`, color: '#0EA5E9' },
            { label: `${data.kpis.suspended_companies + data.kpis.expired_companies} متوقفة/منتهية`, color: '#F43F5E' }
          ]"
        >
          <template #icon><Building2 class="h-6 w-6" /></template>
        </UiKpiCard>

        <UiKpiCard
          label="إجمالي محادثات النظام"
          :value="data.kpis.total_conversations"
          unit="محادثة"
          tone="sky"
          to="/admin/conversations"
          :dots="[
            { label: `${data.kpis.today_conversations} محادثة اليوم`, color: '#0EA5E9' }
          ]"
        >
          <template #icon><MessageSquare class="h-6 w-6" /></template>
        </UiKpiCard>

        <UiKpiCard
          label="إجمالي الحجوزات"
          :value="data.kpis.total_appointments"
          unit="حجز"
          tone="indigo"
          :dots="[
            { label: `${data.kpis.approved_appointments} مؤكد`, color: '#10B981' },
            { label: `${data.kpis.pending_appointments} قيد المراجعة`, color: '#F59E0B' }
          ]"
        >
          <template #icon><CalendarCheck class="h-6 w-6" /></template>
        </UiKpiCard>
      </div>

      <!-- Row 2: 4 Secondary KPI Cards -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <UiKpiCard
          label="قنوات واتساب المتصلة"
          :value="data.kpis.connected_whatsapp"
          unit="منشأة"
          tone="teal"
          to="/admin/companies"
          :subtext="`من أصل ${data.kpis.total_companies} منشأة`"
        >
          <template #icon><Wifi class="h-5 w-5" /></template>
        </UiKpiCard>

        <UiKpiCard
          label="قنوات التواصل الاجتماعي"
          :value="data.kpis.connected_instagram + data.kpis.connected_messenger"
          unit="ربط"
          tone="sky"
          to="/admin/companies"
          :dots="[
            { label: `${data.kpis.connected_instagram} انستقرام`, color: '#EC4899' },
            { label: `${data.kpis.connected_messenger} ماسنجر`, color: '#0EA5E9' }
          ]"
        >
          <template #icon><Share2 class="h-5 w-5" /></template>
        </UiKpiCard>

        <UiKpiCard
          label="المستخدمون والمدراء"
          :value="data.kpis.total_users"
          unit="حساب"
          tone="slate"
          to="/admin/users"
          :dots="[
            { label: `${data.kpis.super_admins} سوبر أدمن`, color: '#6366F1' },
            { label: `${data.kpis.company_admins} مدير منشأة`, color: '#10B981' }
          ]"
        >
          <template #icon><Users class="h-5 w-5" /></template>
        </UiKpiCard>

        <UiKpiCard
          label="تنبيهات غير مقروءة"
          :value="data.kpis.unread_notifications"
          unit="تنبيه"
          :tone="data.kpis.unread_notifications > 0 ? 'rose' : 'emerald'"
          to="/admin/notifications"
          :subtext="data.kpis.pending_companies > 0 ? `${data.kpis.pending_companies} طلبات تسجيل بانتظار المراجعة` : 'جميع التنبيهات متابعة'"
        >
          <template #icon><Bell class="h-5 w-5" /></template>
        </UiKpiCard>
      </div>

      <!-- Row 3: Charts (matching company dashboard) -->
      <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <!-- Top Companies Horizontal Bars -->
        <div class="rounded-2xl border border-gray-100 bg-white p-6">
          <div class="mb-6 flex items-center justify-between">
            <div>
              <span class="inline-flex items-center gap-1.5 text-[11px] font-extrabold text-emerald-600">
                <span class="h-1.5 w-1.5 rounded-full bg-[#10B981]"></span>
                أكثر المنشآت تفاعلاً
              </span>
              <h3 class="mt-0.5 text-base font-black text-[#181A1F]">أعلى 5 منشآت بعدد المحادثات</h3>
            </div>
            <NuxtLink to="/admin/companies" class="text-xs font-bold text-slate-500 hover:text-[#181A1F]">
              عرض الكل ←
            </NuxtLink>
          </div>

          <div v-if="!data.charts.top_companies.length" class="py-10 text-center text-xs text-slate-400">
            لا توجد منشآت مسجلة بعد.
          </div>
          <UiHorizontalBarChart v-else :items="data.charts.top_companies" />
        </div>

        <!-- Donut Chart with Subscription / Channel Tabs -->
        <div class="rounded-2xl border border-gray-100 bg-white p-6">
          <div class="mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-3">
            <div>
              <span class="inline-flex items-center gap-1.5 text-[11px] font-extrabold text-emerald-600">
                <span class="h-1.5 w-1.5 rounded-full bg-[#10B981]"></span>
                التقرير الشامل
              </span>
              <h3 class="mt-0.5 text-base font-black text-[#181A1F]">تحليل الاشتراكات والقنوات</h3>
            </div>

            <div class="flex items-center gap-4 text-xs font-bold">
              <button
                type="button"
                class="border-b-2 pb-1.5 transition"
                :class="donutTab === 'subscriptions'
                  ? 'border-[#10B981] text-[#181A1F]'
                  : 'border-transparent text-slate-400 hover:text-slate-700'"
                @click="donutTab = 'subscriptions'"
              >
                حالة الاشتراكات
              </button>
              <button
                type="button"
                class="border-b-2 pb-1.5 transition"
                :class="donutTab === 'channels'
                  ? 'border-[#10B981] text-[#181A1F]'
                  : 'border-transparent text-slate-400 hover:text-slate-700'"
                @click="donutTab = 'channels'"
              >
                قنوات المحادثات
              </button>
            </div>
          </div>

          <UiDonutChart
            v-if="donutTab === 'subscriptions'"
            :items="data.charts.subscription_breakdown"
            :total="data.kpis.total_companies"
            center-label="إجمالي المنشآت"
            unit-label="منشأة"
          />
          <UiDonutChart
            v-else
            :items="data.charts.channel_breakdown"
            :total="data.kpis.total_conversations"
            center-label="إجمالي المحادثات"
            unit-label="محادثة"
          />
        </div>
      </div>

      <!-- Row 4: Recent Companies & Recent Notifications -->
      <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <!-- Recent Companies -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5">
          <div class="mb-4 flex items-center justify-between">
            <h3 class="text-sm font-black text-[#181A1F]">أحدث المنشآت المسجلة</h3>
            <NuxtLink to="/admin/companies" class="text-xs font-bold text-emerald-600 hover:underline">
              إدارة المنشآت
            </NuxtLink>
          </div>
          <div v-if="!data.recent_companies.length" class="py-8 text-center text-xs text-slate-400">
            لا توجد منشآت مسجلة حتى الآن.
          </div>
          <div v-else class="divide-y divide-gray-100">
            <div v-for="comp in data.recent_companies" :key="comp.id" class="flex items-center justify-between gap-3 py-3">
              <div class="min-w-0">
                <p class="truncate text-sm font-bold text-[#181A1F]">{{ comp.name }}</p>
                <p class="truncate text-xs text-slate-500">
                  {{ comp.admin_user?.email || comp.email || 'بدون بريد' }} · {{ comp.conversations_count }} محادثة
                </p>
              </div>
              <div class="flex shrink-0 items-center gap-2">
                <UiStatusBadge :label="companyStatusLabel(comp.effective_status)" :tone="companyStatusTone(comp.effective_status)" dot />
                <button
                  v-if="comp.effective_status === 'pending'"
                  type="button"
                  class="rounded-lg bg-[#10B981] px-2.5 py-1 text-[11px] font-black text-white transition hover:bg-[#059669]"
                  @click="quickApprove(comp)"
                >
                  تفعيل
                </button>
                <button
                  v-else
                  type="button"
                  class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-700 transition hover:bg-slate-200"
                  @click="openPortal(comp)"
                >
                  دخول
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Recent Notifications -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5">
          <div class="mb-4 flex items-center justify-between">
            <h3 class="text-sm font-black text-[#181A1F]">أحدث التنبيهات الفورية</h3>
            <NuxtLink to="/admin/notifications" class="text-xs font-bold text-emerald-600 hover:underline">
              كافة التنبيهات
            </NuxtLink>
          </div>
          <div v-if="!data.recent_notifications.length" class="py-8 text-center text-xs text-slate-400">
            لا توجد تنبيهات حالياً.
          </div>
          <div v-else class="divide-y divide-gray-100">
            <div v-for="n in data.recent_notifications" :key="n.id" class="flex items-start justify-between gap-3 py-3">
              <div class="min-w-0">
                <div class="flex items-center gap-2">
                  <span v-if="!n.is_read" class="h-2 w-2 shrink-0 rounded-full bg-[#10B981]"></span>
                  <p class="truncate text-sm font-bold text-[#181A1F]">{{ n.title }}</p>
                  <span
                    v-if="n.is_system_log"
                    class="shrink-0 rounded-md bg-rose-50 px-1.5 py-0.5 text-[10px] font-extrabold uppercase text-rose-600"
                  >
                    {{ n.data?.level || 'log' }}
                  </span>
                </div>
                <p class="mt-0.5 line-clamp-1 text-xs text-slate-500">{{ n.message }}</p>
                <p class="mt-1 text-[11px] text-slate-400">
                  {{ n.company_name || 'النظام العام' }} · {{ n.created_at_human }}
                </p>
              </div>
              <button
                v-if="!n.is_read"
                type="button"
                class="shrink-0 rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-extrabold text-emerald-700 transition hover:bg-emerald-100"
                @click="markRead(n.id)"
              >
                كمقروء
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Row 5: Recent Laravel System Log Errors -->
      <div class="rounded-2xl border border-gray-100 bg-white p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2.5">
            <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
              <Terminal class="h-4.5 w-4.5" />
            </div>
            <div>
              <h3 class="text-sm font-black text-[#181A1F]">أحدث أخطاء النظام (Laravel Logs)</h3>
              <p class="text-[11px] font-medium text-slate-500">
                {{ data.kpis.log_errors_count || 0 }} خطأ حرج · {{ data.kpis.log_warnings_count || 0 }} تحذير في السجل الحالي
              </p>
            </div>
          </div>

          <NuxtLink
            to="/admin/logs"
            class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-extrabold text-slate-700 transition hover:bg-slate-200"
          >
            <span>فتح سجل الأخطاء الكامل</span>
          </NuxtLink>
        </div>

        <div v-if="!data.recent_log_errors?.length" class="rounded-xl border border-emerald-100 bg-emerald-50/50 py-6 text-center text-xs font-bold text-emerald-700">
          لا توجد أخطاء مسجلة في ملف Laravel Log حالياً.
        </div>
        <div v-else class="divide-y divide-gray-100">
          <div
            v-for="err in data.recent_log_errors"
            :key="err.id"
            class="flex flex-col gap-1.5 py-3 sm:flex-row sm:items-center sm:justify-between"
          >
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-md bg-rose-50 px-2 py-0.5 text-[10px] font-black uppercase text-rose-700">
                  {{ err.level }}
                </span>
                <span class="font-mono text-[11px] text-slate-400" dir="ltr">{{ err.timestamp }}</span>
              </div>
              <p class="mt-1 truncate text-xs font-bold text-[#181A1F]" dir="auto">{{ err.message }}</p>
            </div>
            <NuxtLink
              to="/admin/logs"
              class="shrink-0 text-xs font-bold text-emerald-600 hover:underline"
            >
              التفاصيل ←
            </NuxtLink>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { Building2, Bell, MessageSquare, CalendarCheck, Wifi, Share2, Users, Terminal, Activity } from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const { switchCompany } = useAuth()
const toast = useToast()

const range = ref('all')
const donutTab = ref<'subscriptions' | 'channels'>('subscriptions')
const loading = ref(true)
const data = ref<any>(null)

const pendingCompaniesBadge = useState<number>('admin_pending_companies_badge', () => 0)
const unreadNotificationsBadge = useState<number>('admin_unread_notifications_badge', () => 0)
const errorLogsBadge = useState<number>('admin_error_logs_badge', () => 0)

const loadDashboard = async () => {
  loading.value = true
  try {
    const res = await request<any>(`/admin/dashboard?range=${range.value}`)
    data.value = res
    pendingCompaniesBadge.value = res?.kpis?.pending_companies ?? 0
    unreadNotificationsBadge.value = res?.kpis?.unread_notifications ?? 0
    errorLogsBadge.value = res?.kpis?.log_errors_count ?? 0
  } catch (err: any) {
    toast.error('تعذر تحميل الإحصائيات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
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

const quickApprove = async (comp: any) => {
  try {
    await request(`/admin/companies/${comp.id}/approve`, {
      method: 'POST',
      body: { approved_plan: comp.subscription_plan || 'free_trial' },
    })
    toast.success(`تم اعتماد وتفعيل منشأة ${comp.name}`)
    await loadDashboard()
  } catch (err: any) {
    toast.error('تعذر التفعيل', extractErrorMessage(err))
  }
}

const openPortal = async (comp: any) => {
  try {
    await switchCompany(comp.id)
    toast.success(`تم التبديل إلى بوابة ${comp.name}`)
    await navigateTo('/company')
  } catch (err: any) {
    toast.error('تعذر فتح البوابة', extractErrorMessage(err))
  }
}

const markRead = async (id: number) => {
  try {
    await request(`/admin/notifications/${id}/read`, { method: 'POST' })
    await loadDashboard()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

onMounted(loadDashboard)
</script>
