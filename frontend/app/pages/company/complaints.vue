<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">الشكاوى والتذاكر</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">استقبال شكاوى العملاء تلقائياً من البوت، متابعة حلها، وإرسال الرد الرسمي للعميل.</p>
      </div>
      <button
        type="button"
        class="inline-flex items-center gap-2 self-start rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
        @click="openCreateModal"
      >
        <Plus class="h-4 w-4" />
        <span>فتح تذكرة جديدة</span>
      </button>
    </div>

    <!-- Search + Tabs -->
    <div class="rounded-2xl border border-gray-100 bg-white">
      <div class="border-b border-gray-100 p-4">
        <div class="relative max-w-md">
          <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="search"
            type="text"
            placeholder="بحث برقم التذكرة، العميل، أو تفاصيل الشكوى..."
            class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @input="debouncedLoad"
          />
        </div>
      </div>

      <div class="flex items-center gap-6 overflow-x-auto px-5 pt-3 text-xs font-bold sm:text-sm">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="statusFilter === tab.key ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="statusFilter = tab.key; loadComplaints()"
        >
          <span>{{ tab.label }}</span>
          <span class="rounded-full px-2 py-0.5 text-[11px] font-extrabold" :class="statusFilter === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'">
            {{ counts[tab.key] ?? 0 }}
          </span>
        </button>
      </div>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل التذاكر...</div>
      <div v-else-if="!complaints.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد شكاوى أو تذاكر حالياً.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[880px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3.5 text-start">رقم التذكرة</th>
              <th class="px-4 py-3.5 text-start">العميل</th>
              <th class="px-4 py-3.5 text-start">الموضوع والتفاصيل</th>
              <th class="px-4 py-3.5 text-start">الأولوية</th>
              <th class="px-4 py-3.5 text-start">الحالة</th>
              <th class="px-4 py-3.5 text-start">الوقت</th>
              <th class="px-4 py-3.5 text-end">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="t in complaints" :key="t.id" class="transition hover:bg-slate-50/50">
              <td class="px-4 py-3.5 font-mono text-xs font-extrabold text-[#181A1F]">{{ t.ticket_code }}</td>
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ t.customer_name }}</p>
                <p class="font-mono text-xs text-slate-400" dir="ltr">{{ t.customer_phone }}</p>
              </td>
              <td class="px-4 py-3.5 max-w-[290px]">
                <p class="font-bold text-xs text-[#181A1F] truncate">{{ t.subject }}</p>
                <p class="mt-0.5 line-clamp-2 text-xs text-slate-500">{{ t.details }}</p>
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge :label="t.priority_label" :tone="t.priority === 'urgent' ? 'rose' : 'slate'" />
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge :label="t.status_label" :tone="statusTone(t.status)" dot />
              </td>
              <td class="px-4 py-3.5 text-xs text-slate-500">{{ t.created_at_human }}</td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-end gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg bg-[#10B981] px-2.5 py-1.5 text-xs font-black text-white hover:bg-[#059669]"
                    @click="openResolveModal(t)"
                  >
                    رد / حل
                  </button>
                  <button
                    type="button"
                    class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                    title="حذف"
                    @click="removeComplaint(t)"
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

    <!-- Create Modal -->
    <UiModalDialog :open="createOpen" title="فتح تذكرة شكوى جديدة" @close="createOpen = false">
      <div class="space-y-3">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم العميل *</label>
            <input v-model="createForm.customer_name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الهاتف / المعرف *</label>
            <input v-model="createForm.customer_phone" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-extrabold text-slate-700">عنوان الشكوى *</label>
            <input v-model="createForm.subject" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الأولوية</label>
            <select v-model="createForm.priority" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option value="normal">عادي</option>
              <option value="urgent">عاجل</option>
            </select>
          </div>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">التفاصيل *</label>
          <textarea v-model="createForm.details" rows="3" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="createOpen = false">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitCreate">حفظ التذكرة</button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Reply & Resolve Modal -->
    <UiModalDialog :open="Boolean(resolveTarget)" :title="`معالجة التذكرة: ${resolveTarget?.ticket_code || ''}`" @close="resolveTarget = null">
      <div class="space-y-4">
        <div class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
          <p class="font-extrabold text-[#181A1F]">{{ resolveTarget?.subject }}</p>
          <p class="mt-1 whitespace-pre-wrap">{{ resolveTarget?.details }}</p>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الحالة</label>
            <select v-model="resolveForm.status" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option value="open">مفتوحة</option>
              <option value="in_progress">قيد المعالجة</option>
              <option value="resolved">تم الحل</option>
              <option value="closed">مغلقة</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الأولوية</label>
            <select v-model="resolveForm.priority" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option value="normal">عادي</option>
              <option value="urgent">عاجل</option>
            </select>
          </div>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">رد الإدارة / الحل المقدم للعميل</label>
          <textarea v-model="resolveForm.resolution_note" rows="3" class="w-full rounded-xl border border-gray-200 p-3 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
          <input v-model="resolveForm.notify_customer" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
          <span>إرسال إشعار فوري بالرد إلى العميل عبر قناته</span>
        </label>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="resolveTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitResolve">حفظ وإرسال</button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { Plus, Search, Trash2 } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { hasModule } = useAuth()
const toast = useToast()

const loading = ref(true)
const complaints = ref<any[]>([])
const counts = ref<any>({ all: 0, open: 0, in_progress: 0, resolved: 0, closed: 0 })
const statusFilter = ref('all')
const search = ref('')

const createOpen = ref(false)
const createForm = ref({ customer_name: '', customer_phone: '', subject: '', details: '', priority: 'normal' })
const resolveTarget = ref<any>(null)
const resolveForm = ref({ status: 'resolved', priority: 'normal', resolution_note: '', notify_customer: true })

const tabs = [
  { key: 'all', label: 'الكل' },
  { key: 'open', label: 'مفتوحة' },
  { key: 'in_progress', label: 'قيد المعالجة' },
  { key: 'resolved', label: 'تم الحل' },
  { key: 'closed', label: 'مغلقة' },
]

const statusTone = (s: string): any => ({
  open: 'rose',
  in_progress: 'amber',
  resolved: 'emerald',
  closed: 'slate',
}[s] || 'slate')

let timer: any = null
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(loadComplaints, 350)
}

const loadComplaints = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (statusFilter.value !== 'all') params.set('status', statusFilter.value)
    if (search.value.trim()) params.set('search', search.value.trim())

    const res = await request<any>(`/company/complaints?${params.toString()}`)
    complaints.value = res.complaints || []
    counts.value = res.counts || {}
  } catch (err: any) {
    toast.error('تعذر تحميل التذاكر', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const openCreateModal = () => {
  createForm.value = { customer_name: '', customer_phone: '', subject: '', details: '', priority: 'normal' }
  createOpen.value = true
}

const submitCreate = async () => {
  try {
    const res = await request<any>('/company/complaints', { method: 'POST', body: createForm.value })
    toast.success(res.message)
    createOpen.value = false
    await loadComplaints()
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  }
}

const openResolveModal = (t: any) => {
  resolveTarget.value = t
  resolveForm.value = {
    status: t.status === 'open' ? 'resolved' : t.status,
    priority: t.priority || 'normal',
    resolution_note: t.resolution_note || '',
    notify_customer: true,
  }
}

const submitResolve = async () => {
  if (!resolveTarget.value) return
  try {
    const res = await request<any>(`/company/complaints/${resolveTarget.value.id}/status`, { method: 'POST', body: resolveForm.value })
    toast.success(res.message)
    resolveTarget.value = null
    await loadComplaints()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const removeComplaint = async (t: any) => {
  try {
    const res = await request<any>(`/company/complaints/${t.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadComplaints()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(async () => {
  if (!hasModule('complaints')) {
    toast.warning('هذه الميزة غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons', { replace: true })
    return
  }
  await loadComplaints()
})
</script>
