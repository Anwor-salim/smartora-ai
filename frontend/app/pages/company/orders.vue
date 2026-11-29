<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">إدارة الطلبات والمبيعات</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">استقبل طلبات العملاء التلقائية من البوت وتابع حالات التجهيز والتوصيل مع إشعار العميل.</p>
      </div>
      <button
        type="button"
        class="inline-flex items-center gap-2 self-start rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
        @click="openCreateModal"
      >
        <Plus class="h-4 w-4" />
        <span>تسجيل طلب يدوي</span>
      </button>
    </div>

    <!-- Search + Status Tabs -->
    <div class="rounded-2xl border border-gray-100 bg-white">
      <div class="border-b border-gray-100 p-4">
        <div class="relative max-w-md">
          <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="search"
            type="text"
            placeholder="بحث برقم الطلب، اسم العميل، الهاتف، أو المنتجات..."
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
          @click="statusFilter = tab.key; loadOrders()"
        >
          <span>{{ tab.label }}</span>
          <span class="rounded-full px-2 py-0.5 text-[11px] font-extrabold" :class="statusFilter === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'">
            {{ counts[tab.key] ?? 0 }}
          </span>
        </button>
      </div>
    </div>

    <!-- Orders Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل الطلبات...</div>
      <div v-else-if="!orders.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد طلبات مسجلة حالياً.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[880px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3.5 text-start">رقم الطلب</th>
              <th class="px-4 py-3.5 text-start">العميل</th>
              <th class="px-4 py-3.5 text-start">تفاصيل الطلب</th>
              <th class="px-4 py-3.5 text-start">العنوان</th>
              <th class="px-4 py-3.5 text-start">الحالة</th>
              <th class="px-4 py-3.5 text-start">الوقت</th>
              <th class="px-4 py-3.5 text-end">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="o in orders" :key="o.id" class="transition hover:bg-slate-50/50">
              <td class="px-4 py-3.5 font-mono text-xs font-extrabold text-[#181A1F]">{{ o.order_code }}</td>
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ o.customer_name }}</p>
                <p class="font-mono text-xs text-slate-400" dir="ltr">{{ o.customer_phone }}</p>
              </td>
              <td class="px-4 py-3.5 max-w-[260px]">
                <p class="line-clamp-2 text-xs font-medium text-slate-700">{{ o.items_summary }}</p>
              </td>
              <td class="px-4 py-3.5 max-w-[200px]">
                <p class="truncate text-xs text-slate-500">{{ o.delivery_address || '—' }}</p>
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge :label="o.status_label" :tone="statusTone(o.status)" dot />
              </td>
              <td class="px-4 py-3.5 text-xs text-slate-500">{{ o.created_at_human }}</td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-end gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg bg-[#10B981] px-2.5 py-1.5 text-xs font-black text-white hover:bg-[#059669]"
                    @click="openStatusModal(o)"
                  >
                    تحديث الحالة
                  </button>
                  <button
                    type="button"
                    class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                    title="حذف"
                    @click="removeOrder(o)"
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

    <!-- Create Order Modal -->
    <UiModalDialog :open="createOpen" title="تسجيل طلب جديد يدوياً" @close="createOpen = false">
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
          <label class="mb-1 block text-xs font-extrabold text-slate-700">تفاصيل المنتجات والكمية *</label>
          <textarea v-model="createForm.items_summary" rows="3" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">العنوان / التوصيل</label>
          <input v-model="createForm.delivery_address" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="createOpen = false">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitCreate">حفظ الطلب</button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Status Update Modal -->
    <UiModalDialog :open="Boolean(statusTarget)" :title="`تحديث حالة الطلب: ${statusTarget?.order_code || ''}`" @close="statusTarget = null">
      <div class="space-y-4">
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">الحالة الجديدة</label>
          <select v-model="statusForm.status" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-[#10B981] focus:outline-none">
            <option value="new">طلب جديد</option>
            <option value="processing">قيد التجهيز</option>
            <option value="shipped">قيد التوصيل</option>
            <option value="completed">مكتمل</option>
            <option value="cancelled">ملغي</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">ملاحظة للعميل (اختياري)</label>
          <textarea v-model="statusForm.admin_notes" rows="2" class="w-full rounded-xl border border-gray-200 p-3 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
          <input v-model="statusForm.notify_customer" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
          <span>إرسال إشعار فوري للعميل بتحديث الحالة عبر قناته</span>
        </label>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="statusTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitStatus">حفظ وإرسال</button>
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
const orders = ref<any[]>([])
const counts = ref<any>({ all: 0, new: 0, processing: 0, shipped: 0, completed: 0, cancelled: 0 })
const statusFilter = ref('all')
const search = ref('')

const createOpen = ref(false)
const createForm = ref({ customer_name: '', customer_phone: '', items_summary: '', delivery_address: '' })
const statusTarget = ref<any>(null)
const statusForm = ref({ status: 'processing', admin_notes: '', notify_customer: true })

const tabs = [
  { key: 'all', label: 'الكل' },
  { key: 'new', label: 'جديد' },
  { key: 'processing', label: 'قيد التجهيز' },
  { key: 'shipped', label: 'قيد التوصيل' },
  { key: 'completed', label: 'مكتمل' },
  { key: 'cancelled', label: 'ملغي' },
]

const statusTone = (s: string): any => ({
  new: 'amber',
  processing: 'sky',
  shipped: 'indigo',
  completed: 'emerald',
  cancelled: 'rose',
}[s] || 'slate')

let timer: any = null
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(loadOrders, 350)
}

const loadOrders = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (statusFilter.value !== 'all') params.set('status', statusFilter.value)
    if (search.value.trim()) params.set('search', search.value.trim())

    const res = await request<any>(`/company/orders?${params.toString()}`)
    orders.value = res.orders || []
    counts.value = res.counts || {}
  } catch (err: any) {
    toast.error('تعذر تحميل الطلبات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const openCreateModal = () => {
  createForm.value = { customer_name: '', customer_phone: '', items_summary: '', delivery_address: '' }
  createOpen.value = true
}

const submitCreate = async () => {
  try {
    const res = await request<any>('/company/orders', { method: 'POST', body: createForm.value })
    toast.success(res.message)
    createOpen.value = false
    await loadOrders()
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  }
}

const openStatusModal = (o: any) => {
  statusTarget.value = o
  statusForm.value = { status: o.status, admin_notes: o.admin_notes || '', notify_customer: true }
}

const submitStatus = async () => {
  if (!statusTarget.value) return
  try {
    const res = await request<any>(`/company/orders/${statusTarget.value.id}/status`, { method: 'POST', body: statusForm.value })
    toast.success(res.message)
    statusTarget.value = null
    await loadOrders()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const removeOrder = async (o: any) => {
  try {
    const res = await request<any>(`/company/orders/${o.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadOrders()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(async () => {
  if (!hasModule('orders')) {
    toast.warning('هذه الميزة غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons', { replace: true })
    return
  }
  await loadOrders()
})
</script>
