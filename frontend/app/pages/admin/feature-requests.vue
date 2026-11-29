<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">طلبات تفعيل المميزات</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          راجع طلبات المنشآت لإضافة قنوات أو وحدات تشغيلية جديدة، وفعّلها بضغطة زر.
        </p>
      </div>
    </div>

    <!-- Tabs -->
    <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-bold sm:text-sm">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="statusFilter === tab.key
            ? 'border-[#10B981] text-[#181A1F]'
            : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="statusFilter = tab.key; loadRequests()"
        >
          <span>{{ tab.label }}</span>
          <span
            class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
            :class="statusFilter === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
          >
            {{ counts[tab.key] ?? 0 }}
          </span>
        </button>
      </div>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل الطلبات...</div>
      <div v-else-if="!requests.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد طلبات في هذا القسم حالياً.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3.5 text-start">المنشأة</th>
              <th class="px-4 py-3.5 text-start">النوع</th>
              <th class="px-4 py-3.5 text-start">الميزة المطلوبة</th>
              <th class="px-4 py-3.5 text-start">ملاحظة العميل</th>
              <th class="px-4 py-3.5 text-start">الحالة</th>
              <th class="px-4 py-3.5 text-start">الوقت</th>
              <th class="px-4 py-3.5 text-end">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="r in requests" :key="r.id" class="transition hover:bg-slate-50/50">
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ r.company_name }}</p>
                <p class="text-xs text-slate-400">{{ r.requester_email || r.requester_name || '—' }}</p>
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge
                  :label="r.feature_type === 'channel' ? 'قناة تواصل' : 'وحدة تشغيلية'"
                  :tone="r.feature_type === 'channel' ? 'sky' : 'indigo'"
                />
              </td>
              <td class="px-4 py-3.5 font-extrabold text-[#181A1F]">{{ r.feature_label }}</td>
              <td class="px-4 py-3.5 max-w-[240px]">
                <p class="truncate text-xs text-slate-600">{{ r.note || r.admin_note || '—' }}</p>
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge
                  :label="statusLabel(r.status)"
                  :tone="r.status === 'approved' ? 'emerald' : (r.status === 'rejected' ? 'rose' : 'amber')"
                  dot
                />
              </td>
              <td class="px-4 py-3.5 text-xs text-slate-500">{{ r.created_at_human }}</td>
              <td class="px-4 py-3.5">
                <div v-if="r.status === 'pending'" class="flex items-center justify-end gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg bg-[#10B981] px-3 py-1.5 text-xs font-black text-white transition hover:bg-[#059669]"
                    @click="approveReq(r.id)"
                  >
                    قبول وتفعيل فوراً
                  </button>
                  <button
                    type="button"
                    class="rounded-lg bg-rose-50 px-3 py-1.5 text-xs font-extrabold text-rose-600 transition hover:bg-rose-100"
                    @click="openReject(r)"
                  >
                    رفض
                  </button>
                </div>
                <span v-else class="text-xs text-slate-400">تمت المراجعة</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Reject Modal -->
    <UiModalDialog :open="Boolean(rejectTarget)" title="رفض طلب الميزة" @close="rejectTarget = null">
      <div class="space-y-4">
        <p class="text-sm text-slate-600">
          سيتم رفض طلب <strong>{{ rejectTarget?.feature_label }}</strong> لمنشأة <strong>{{ rejectTarget?.company_name }}</strong>.
        </p>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">سبب الرفض (اختياري)</label>
          <textarea v-model="rejectReason" rows="3" class="w-full rounded-xl border border-gray-200 p-3 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="rejectTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-rose-600 px-5 py-2 text-xs font-black text-white hover:bg-rose-700" @click="confirmReject">
            تأكيد الرفض
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const loading = ref(true)
const statusFilter = ref('all')
const requests = ref<any[]>([])
const counts = ref<any>({ all: 0, pending: 0, approved: 0, rejected: 0 })
const pendingBadge = useState<number>('admin_pending_feature_requests_badge', () => 0)

const rejectTarget = ref<any>(null)
const rejectReason = ref('')

const tabs = [
  { key: 'all', label: 'الكل' },
  { key: 'pending', label: 'قيد الانتظار' },
  { key: 'approved', label: 'مُفعّل' },
  { key: 'rejected', label: 'مرفوض' },
]

const statusLabel = (s: string) => ({ pending: 'قيد الانتظار', approved: 'مُفعّل', rejected: 'مرفوض' }[s] || s)

const loadRequests = async () => {
  loading.value = true
  try {
    const res = await request<any>(`/admin/feature-requests?status=${statusFilter.value}`)
    requests.value = res.requests || []
    counts.value = res.counts || { all: 0, pending: 0, approved: 0, rejected: 0 }
    pendingBadge.value = counts.value.pending ?? 0
  } catch (err: any) {
    toast.error('تعذر تحميل الطلبات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const approveReq = async (id: number) => {
  try {
    const res = await request<any>(`/admin/feature-requests/${id}/approve`, { method: 'POST' })
    toast.success(res.message)
    await loadRequests()
  } catch (err: any) {
    toast.error('تعذر التفعيل', extractErrorMessage(err))
  }
}

const openReject = (r: any) => {
  rejectTarget.value = r
  rejectReason.value = ''
}

const confirmReject = async () => {
  if (!rejectTarget.value) return
  try {
    const res = await request<any>(`/admin/feature-requests/${rejectTarget.value.id}/reject`, {
      method: 'POST',
      body: { admin_note: rejectReason.value },
    })
    toast.warning(res.message)
    rejectTarget.value = null
    await loadRequests()
  } catch (err: any) {
    toast.error('تعذر الرفض', extractErrorMessage(err))
  }
}

onMounted(loadRequests)
</script>
