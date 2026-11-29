<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">العملاء المحتملون (Leads)</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">إدارة طلبات عروض الأسعار والاستشارات والعملاء المهتمين القادمين عبر المحادثات.</p>
      </div>
      <button
        type="button"
        class="inline-flex items-center gap-2 self-start rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
        @click="openCreateModal"
      >
        <Plus class="h-4 w-4" />
        <span>إضافة عميل محتمل</span>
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
            placeholder="بحث بالكود، الاسم، الهاتف، الاهتمام، أو المدينة..."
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
          @click="statusFilter = tab.key; loadLeads()"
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
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري التحميل...</div>
      <div v-else-if="!leads.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد سجلات عملاء محتملين حالياً.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[880px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3.5 text-start">المرجع</th>
              <th class="px-4 py-3.5 text-start">العميل</th>
              <th class="px-4 py-3.5 text-start">الاهتمام / المطلوب</th>
              <th class="px-4 py-3.5 text-start">المدينة / الميزانية</th>
              <th class="px-4 py-3.5 text-start">المرحلة</th>
              <th class="px-4 py-3.5 text-start">الوقت</th>
              <th class="px-4 py-3.5 text-end">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="l in leads" :key="l.id" class="transition hover:bg-slate-50/50">
              <td class="px-4 py-3.5 font-mono text-xs font-extrabold text-[#181A1F]">{{ l.lead_code }}</td>
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ l.customer_name }}</p>
                <p class="font-mono text-xs text-slate-400" dir="ltr">{{ l.customer_phone }}</p>
              </td>
              <td class="px-4 py-3.5 max-w-[260px]">
                <p class="line-clamp-2 text-xs font-medium text-slate-700">{{ l.interest }}</p>
              </td>
              <td class="px-4 py-3.5 text-xs text-slate-500">
                <span>{{ l.city || '—' }}</span>
                <span v-if="l.budget"> · {{ l.budget }}</span>
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge :label="l.status_label" :tone="statusTone(l.status)" dot />
              </td>
              <td class="px-4 py-3.5 text-xs text-slate-500">{{ l.created_at_human }}</td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-end gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-200"
                    @click="openEditModal(l)"
                  >
                    متابعة / تعديل
                  </button>
                  <button
                    type="button"
                    class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                    title="حذف"
                    @click="removeLead(l)"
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

    <!-- Create Lead Modal -->
    <UiModalDialog :open="createOpen" title="إضافة عميل محتمل جديد" @close="createOpen = false">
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
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">الخدمة أو المنتج المطلوب *</label>
          <textarea v-model="createForm.interest" rows="2" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">المدينة</label>
            <input v-model="createForm.city" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الميزانية المتوقعة</label>
            <input v-model="createForm.budget" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="createOpen = false">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitCreate">حفظ</button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Edit Stage Modal -->
    <UiModalDialog :open="Boolean(editTarget)" :title="`متابعة العميل: ${editTarget?.customer_name || ''}`" @close="editTarget = null">
      <div class="space-y-3">
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">المرحلة البيعية</label>
          <select v-model="editForm.status" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-[#10B981] focus:outline-none">
            <option value="new">جديد</option>
            <option value="contacted">تم التواصل</option>
            <option value="qualified">مهتم</option>
            <option value="won">تم الإغلاق / عميل</option>
            <option value="lost">ملغي / غير مهتم</option>
          </select>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">المدينة</label>
            <input v-model="editForm.city" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الميزانية</label>
            <input v-model="editForm.budget" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">ملاحظات المتابعة</label>
          <textarea v-model="editForm.notes" rows="3" class="w-full rounded-xl border border-gray-200 p-3 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="editTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitEdit">حفظ التعديلات</button>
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
const leads = ref<any[]>([])
const counts = ref<any>({ all: 0, new: 0, contacted: 0, qualified: 0, won: 0, lost: 0 })
const statusFilter = ref('all')
const search = ref('')

const createOpen = ref(false)
const createForm = ref({ customer_name: '', customer_phone: '', interest: '', city: '', budget: '' })
const editTarget = ref<any>(null)
const editForm = ref({ status: 'contacted', city: '', budget: '', notes: '' })

const tabs = [
  { key: 'all', label: 'الكل' },
  { key: 'new', label: 'جديد' },
  { key: 'contacted', label: 'تم التواصل' },
  { key: 'qualified', label: 'مهتم' },
  { key: 'won', label: 'تم الإغلاق' },
  { key: 'lost', label: 'ملغي' },
]

const statusTone = (s: string): any => ({
  new: 'amber',
  contacted: 'sky',
  qualified: 'indigo',
  won: 'emerald',
  lost: 'rose',
}[s] || 'slate')

let timer: any = null
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(loadLeads, 350)
}

const loadLeads = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (statusFilter.value !== 'all') params.set('status', statusFilter.value)
    if (search.value.trim()) params.set('search', search.value.trim())

    const res = await request<any>(`/company/leads?${params.toString()}`)
    leads.value = res.leads || []
    counts.value = res.counts || {}
  } catch (err: any) {
    toast.error('تعذر تحميل السجلات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const openCreateModal = () => {
  createForm.value = { customer_name: '', customer_phone: '', interest: '', city: '', budget: '' }
  createOpen.value = true
}

const submitCreate = async () => {
  try {
    const res = await request<any>('/company/leads', { method: 'POST', body: createForm.value })
    toast.success(res.message)
    createOpen.value = false
    await loadLeads()
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  }
}

const openEditModal = (l: any) => {
  editTarget.value = l
  editForm.value = { status: l.status, city: l.city || '', budget: l.budget || '', notes: l.notes || '' }
}

const submitEdit = async () => {
  if (!editTarget.value) return
  try {
    const res = await request<any>(`/company/leads/${editTarget.value.id}`, { method: 'PUT', body: editForm.value })
    toast.success(res.message)
    editTarget.value = null
    await loadLeads()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const removeLead = async (l: any) => {
  try {
    const res = await request<any>(`/company/leads/${l.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadLeads()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(async () => {
  if (!hasModule('leads')) {
    toast.warning('هذه الميزة غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons', { replace: true })
    return
  }
  await loadLeads()
})
</script>
