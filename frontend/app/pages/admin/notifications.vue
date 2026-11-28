<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">التنبيهات الفورية</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">إشعارات النظام حول التسجيلات الجديدة، الاشتراكات، وطلبات الدعم البشري.</p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          v-if="counts.unread > 0"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50"
          @click="markAllRead"
        >
          <CheckCheck class="h-4 w-4 text-emerald-600" />
          <span>تحديد الكل كمقروء</span>
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669]"
          @click="createOpen = true"
        >
          <Plus class="h-4 w-4" />
          <span>تنبيه جديد</span>
        </button>
      </div>
    </div>

    <!-- Filter Tabs -->
    <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-bold sm:text-sm">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="filter === tab.key
            ? 'border-[#10B981] text-[#181A1F]'
            : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="filter = tab.key; loadNotifications()"
        >
          <span>{{ tab.label }}</span>
          <span
            class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
            :class="filter === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
          >
            {{ counts[tab.key] ?? 0 }}
          </span>
        </button>
      </div>
    </div>

    <!-- Notifications List -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل التنبيهات...</div>
      <div v-else-if="!notifications.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد تنبيهات في هذا القسم.</div>
      <div v-else class="divide-y divide-gray-100">
        <div
          v-for="n in notifications"
          :key="n.id"
          class="flex flex-col gap-3 p-4 transition hover:bg-slate-50/50 sm:flex-row sm:items-center sm:justify-between"
          :class="!n.is_read ? 'bg-emerald-50/20' : ''"
        >
          <div class="flex items-start gap-3 min-w-0">
            <div
              class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
              :class="iconBg(n.type)"
            >
              <CheckCircle2 v-if="n.type === 'success'" class="h-5 w-5" />
              <AlertTriangle v-else-if="n.type === 'warning'" class="h-5 w-5" />
              <XCircle v-else-if="n.type === 'danger'" class="h-5 w-5" />
              <Info v-else class="h-5 w-5" />
            </div>

            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <span v-if="!n.is_read" class="h-2 w-2 rounded-full bg-[#10B981]"></span>
                <p class="text-sm font-extrabold text-[#181A1F]">{{ n.title }}</p>
                <UiStatusBadge v-if="n.company_name" :label="n.company_name" tone="slate" />
              </div>
              <p class="mt-1 text-xs text-slate-600">{{ n.message }}</p>
              <p class="mt-1 text-[11px] text-slate-400">{{ n.created_at_formatted }} ({{ n.created_at_human }})</p>
            </div>
          </div>

          <div class="flex shrink-0 items-center gap-2 self-end sm:self-center">
            <button
              v-if="!n.is_read"
              type="button"
              class="rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-extrabold text-emerald-700 transition hover:bg-emerald-100"
              @click="markRead(n.id)"
            >
              تحديد كمقروء
            </button>
            <button
              type="button"
              class="rounded-lg bg-rose-50 p-1.5 text-rose-600 transition hover:bg-rose-100"
              title="حذف"
              @click="removeNotification(n.id)"
            >
              <Trash2 class="h-4 w-4" />
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Create Notification Modal -->
    <UiModalDialog :open="createOpen" title="إنشاء تنبيه نظام جديد" @close="createOpen = false">
      <div class="space-y-4">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">المنشأة (اختياري)</label>
            <select v-model="form.company_id" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option :value="null">النظام العام</option>
              <option v-for="c in companiesList" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">نوع الإشعار</label>
            <select v-model="form.type" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option value="info">معلومات</option>
              <option value="success">نجاح</option>
              <option value="warning">تحذير</option>
              <option value="danger">تنبيه حرج</option>
            </select>
          </div>
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">عنوان التنبيه *</label>
          <input v-model="form.title" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">نص التنبيه *</label>
          <textarea v-model="form.message" rows="3" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="createOpen = false">إلغاء</button>
          <button type="button" :disabled="saving" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="createNotification">
            {{ saving ? 'جاري الإرسال...' : 'حفظ التنبيه' }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { CheckCheck, Plus, CheckCircle2, AlertTriangle, XCircle, Info, Trash2 } from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const loading = ref(true)
const saving = ref(false)
const filter = ref('all')
const notifications = ref<any[]>([])
const companiesList = ref<any[]>([])
const counts = ref<any>({ all: 0, unread: 0, read: 0 })
const unreadBadge = useState<number>('admin_unread_notifications_badge', () => 0)

const createOpen = ref(false)
const form = ref<any>({ company_id: null, title: '', message: '', type: 'info' })

const tabs = [
  { key: 'all', label: 'الكل' },
  { key: 'unread', label: 'غير مقروء' },
  { key: 'read', label: 'مقروء' },
]

const iconBg = (type: string) => {
  switch (type) {
    case 'success':
      return 'bg-emerald-50 text-emerald-600'
    case 'warning':
      return 'bg-amber-50 text-amber-600'
    case 'danger':
      return 'bg-rose-50 text-rose-600'
    default:
      return 'bg-sky-50 text-sky-600'
  }
}

const loadNotifications = async () => {
  loading.value = true
  try {
    const res = await request<any>(`/admin/notifications?filter=${filter.value}`)
    notifications.value = res.notifications || []
    counts.value = res.counts || { all: 0, unread: 0, read: 0 }
    companiesList.value = res.companies || []
    unreadBadge.value = counts.value.unread ?? 0
  } catch (err: any) {
    toast.error('تعذر تحميل التنبيهات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const markRead = async (id: number) => {
  try {
    await request(`/admin/notifications/${id}/read`, { method: 'POST' })
    await loadNotifications()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const markAllRead = async () => {
  try {
    const res = await request<any>('/admin/notifications/read-all', { method: 'POST' })
    toast.success(res.message)
    await loadNotifications()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const createNotification = async () => {
  saving.value = true
  try {
    const res = await request<any>('/admin/notifications', { method: 'POST', body: form.value })
    toast.success(res.message)
    createOpen.value = false
    form.value = { company_id: null, title: '', message: '', type: 'info' }
    await loadNotifications()
  } catch (err: any) {
    toast.error('تعذر الإنشاء', extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

const removeNotification = async (id: number) => {
  try {
    const res = await request<any>(`/admin/notifications/${id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadNotifications()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(loadNotifications)
</script>
