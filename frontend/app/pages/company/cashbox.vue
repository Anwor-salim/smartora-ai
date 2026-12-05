<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-[#181A1F]">الصندوق والمحاسبة</h1>
        <p class="mt-1 text-sm font-medium text-slate-500">
          متابعة مقبوضات الحجوزات وسندات الدخول والمصروفات مع معرفة المستلم لكل مبلغ.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="rounded-xl border border-gray-200 bg-white px-4 py-2 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50"
          @click="printCashbox"
        >
          طباعة كشف الصندوق
        </button>
        <button
          type="button"
          class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669]"
          @click="openTxModal"
        >
          + إضافة حركة يدوية
        </button>
      </div>
    </div>

    <!-- Summary KPIs -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <div class="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
        <div class="text-xs font-bold text-slate-500">إجمالي المقبوضات</div>
        <div class="mt-1.5 text-xl font-black text-emerald-700">
          {{ summary.total_in.toLocaleString() }} {{ summary.currency }}
        </div>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
        <div class="text-xs font-bold text-slate-500">إجمالي المصروفات</div>
        <div class="mt-1.5 text-xl font-black text-rose-600">
          {{ summary.total_out.toLocaleString() }} {{ summary.currency }}
        </div>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
        <div class="text-xs font-bold text-slate-500">صافي الصندوق</div>
        <div class="mt-1.5 text-xl font-black text-[#181A1F]">
          {{ summary.net_balance.toLocaleString() }} {{ summary.currency }}
        </div>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
        <div class="text-xs font-bold text-slate-500">مقبوضات اليوم</div>
        <div class="mt-1.5 text-xl font-black text-sky-700">
          {{ summary.today_in.toLocaleString() }} {{ summary.currency }}
        </div>
      </div>
    </div>

    <!-- Per-User Breakdown (For Accountant) -->
    <section v-if="byUser.length" class="rounded-3xl border border-gray-100 bg-white p-5 shadow-xs">
      <h2 class="mb-3 text-sm font-black text-[#181A1F]">ملخص التحصيل حسب المستخدم (للمحاسب)</h2>
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <div
          v-for="u in byUser"
          :key="u.user_id || u.received_by_name"
          class="rounded-2xl border border-gray-100 bg-slate-50/70 p-3.5 text-xs"
        >
          <div class="flex items-center justify-between">
            <span class="font-black text-[#181A1F]">{{ u.received_by_name }}</span>
            <span class="rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-slate-500">
              {{ u.count }} حركة
            </span>
          </div>
          <div class="mt-2 flex items-center justify-between text-[11px]">
            <span class="font-bold text-emerald-700">قبض: {{ u.total_in.toLocaleString() }} {{ summary.currency }}</span>
            <span class="font-bold text-rose-600">صرف: {{ u.total_out.toLocaleString() }} {{ summary.currency }}</span>
            <span class="font-black text-[#181A1F]">الصافي: {{ u.net.toLocaleString() }}</span>
          </div>
        </div>
      </div>
    </section>

    <!-- Filters -->
    <div class="grid gap-3 rounded-2xl border border-gray-100 bg-white p-4 shadow-xs sm:grid-cols-2 lg:grid-cols-5">
      <input
        v-model="filters.search"
        type="text"
        placeholder="ابحث بالمرجع، المستلم، الملاحظات..."
        class="rounded-xl border border-gray-200 px-3 py-2 text-xs outline-none focus:border-emerald-500"
        @input="debouncedLoad"
      />
      <select
        v-model="filters.user_id"
        class="rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold outline-none focus:border-emerald-500"
        @change="loadCashbox"
      >
        <option value="">كل المستخدمين</option>
        <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
      </select>
      <select
        v-model="filters.type"
        class="rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold outline-none focus:border-emerald-500"
        @change="loadCashbox"
      >
        <option value="">الكل (قبض وصرف)</option>
        <option value="in">مقبوضات فقط</option>
        <option value="out">مصروفات فقط</option>
      </select>
      <input
        v-model="filters.date_from"
        type="date"
        class="rounded-xl border border-gray-200 px-3 py-2 text-xs outline-none focus:border-emerald-500"
        @change="loadCashbox"
      />
      <input
        v-model="filters.date_to"
        type="date"
        class="rounded-xl border border-gray-200 px-3 py-2 text-xs outline-none focus:border-emerald-500"
        @change="loadCashbox"
      />
    </div>

    <!-- Transactions Table -->
    <div class="overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-xs">
      <div v-if="loading" class="py-12 text-center text-xs font-bold text-slate-500">
        جاري تحميل حركات الصندوق...
      </div>
      <div v-else-if="loadError" class="py-12 text-center text-xs font-bold text-red-600">
        {{ loadError }}
      </div>
      <div v-else-if="!transactions.length" class="py-12 text-center text-xs font-bold text-slate-500">
        لا توجد حركات مسجلة في الصندوق حالياً.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-right text-xs">
          <thead>
            <tr class="border-b border-gray-100 bg-slate-50/80 text-[11px] font-extrabold text-slate-500">
              <th class="py-3 px-4">التاريخ والوقت</th>
              <th class="py-3 px-4">النوع</th>
              <th class="py-3 px-4">المبلغ</th>
              <th class="py-3 px-4">المرجع / السند</th>
              <th class="py-3 px-4">المستلم (المستخدم)</th>
              <th class="py-3 px-4">البيان / الملاحظات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="tx in transactions" :key="tx.id" class="hover:bg-slate-50/60">
              <td class="py-3 px-4 font-medium text-slate-600" dir="ltr">
                {{ String(tx.occurred_at || tx.created_at || '').slice(0, 16).replace('T', ' ') }}
              </td>
              <td class="py-3 px-4">
                <span
                  class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-extrabold"
                  :class="tx.type === 'in' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                >
                  {{ tx.type === 'in' ? 'قبض' : 'صرف' }}
                </span>
              </td>
              <td class="py-3 px-4 font-black" :class="tx.type === 'in' ? 'text-emerald-700' : 'text-rose-600'">
                {{ tx.type === 'in' ? '+' : '-' }}{{ Number(tx.amount).toLocaleString() }} {{ tx.currency }}
              </td>
              <td class="py-3 px-4 font-bold text-slate-700" dir="ltr">{{ tx.reference || '—' }}</td>
              <td class="py-3 px-4 font-black text-[#181A1F]">{{ tx.received_by_name || '—' }}</td>
              <td class="py-3 px-4 text-slate-600">{{ tx.notes || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Manual Transaction Modal -->
    <div
      v-if="txModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-xs"
      @click.self="txModalOpen = false"
    >
      <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-xl">
        <div class="mb-4 border-b border-gray-100 pb-3">
          <h3 class="text-base font-black text-[#181A1F]">إضافة حركة صندوق يدوية</h3>
          <p class="mt-0.5 text-xs font-medium text-slate-500">سيتم تسجيل الحركة باسم حسابك الحالي تلقائياً.</p>
        </div>

        <form class="space-y-4" @submit.prevent="submitTx">
          <div class="grid grid-cols-2 gap-2">
            <button
              type="button"
              class="rounded-xl border py-2 text-xs font-black transition"
              :class="txForm.type === 'in' ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-gray-200 text-slate-600'"
              @click="txForm.type = 'in'"
            >
              سند قبض (+)
            </button>
            <button
              type="button"
              class="rounded-xl border py-2 text-xs font-black transition"
              :class="txForm.type === 'out' ? 'border-rose-500 bg-rose-50 text-rose-700' : 'border-gray-200 text-slate-600'"
              @click="txForm.type = 'out'"
            >
              سند صرف (-)
            </button>
          </div>

          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">المبلغ ({{ summary.currency }}) *</label>
            <input
              v-model.number="txForm.amount"
              type="number"
              min="0.01"
              step="0.01"
              required
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-sm font-bold outline-none focus:border-emerald-500"
            />
          </div>

          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم المرجع (اختياري)</label>
            <input
              v-model="txForm.reference"
              type="text"
              placeholder="مثال: سند رقم 105"
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-xs outline-none focus:border-emerald-500"
            />
          </div>

          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">البيان / الملاحظات</label>
            <textarea
              v-model="txForm.notes"
              rows="2"
              placeholder="تفاصيل الحركة..."
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-xs outline-none focus:border-emerald-500"
            ></textarea>
          </div>

          <p v-if="txError" class="rounded-xl bg-red-50 px-3 py-2 text-xs font-bold text-red-600">
            {{ txError }}
          </p>

          <div class="flex justify-end gap-2 border-t border-gray-100 pt-3">
            <button
              type="button"
              class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
              @click="txModalOpen = false"
            >
              إلغاء
            </button>
            <button
              type="submit"
              :disabled="txSubmitting"
              class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-50"
            >
              {{ txSubmitting ? 'جاري الحفظ...' : 'حفظ الحركة' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
definePageMeta({
  layout: 'company',
})

const { request } = useApi()
const toast = useToast()

const loading = ref(false)
const loadError = ref('')
const summary = ref({
  total_in: 0,
  total_out: 0,
  net_balance: 0,
  today_in: 0,
  currency: 'SAR',
})
const byUser = ref<any[]>([])
const transactions = ref<any[]>([])
const users = ref<any[]>([])

const filters = reactive({
  search: '',
  user_id: '',
  type: '',
  date_from: '',
  date_to: '',
})

const txModalOpen = ref(false)
const txSubmitting = ref(false)
const txError = ref('')
const txForm = reactive({
  type: 'in' as 'in' | 'out',
  amount: 0,
  reference: '',
  notes: '',
})

let searchTimer: ReturnType<typeof setTimeout> | null = null
function debouncedLoad() {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => loadCashbox(), 300)
}

async function loadCashbox() {
  loading.value = true
  loadError.value = ''
  try {
    const params = new URLSearchParams()
    if (filters.search.trim()) params.set('search', filters.search.trim())
    if (filters.user_id) params.set('user_id', String(filters.user_id))
    if (filters.type) params.set('type', filters.type)
    if (filters.date_from) params.set('date_from', filters.date_from)
    if (filters.date_to) params.set('date_to', filters.date_to)
    const qs = params.toString() ? `?${params.toString()}` : ''
    const res = await request<any>(`/company/cashbox${qs}`)
    summary.value = res?.summary || summary.value
    byUser.value = res?.by_user || []
    transactions.value = res?.transactions || []
    users.value = res?.users || []
  } catch (err: any) {
    loadError.value = err?.data?.message || 'تعذر تحميل بيانات الصندوق.'
  } finally {
    loading.value = false
  }
}

function openTxModal() {
  txError.value = ''
  txForm.type = 'in'
  txForm.amount = 0
  txForm.reference = ''
  txForm.notes = ''
  txModalOpen.value = true
}

async function submitTx() {
  txError.value = ''
  txSubmitting.value = true
  try {
    await request<any>('/company/cashbox/transactions', {
      method: 'POST',
      body: {
        type: txForm.type,
        amount: txForm.amount,
        reference: txForm.reference || undefined,
        notes: txForm.notes || undefined,
      },
    })
    toast.success('تم تسجيل الحركة في الصندوق')
    txModalOpen.value = false
    await loadCashbox()
  } catch (err: any) {
    txError.value = err?.data?.message || 'تعذر تسجيل الحركة.'
  } finally {
    txSubmitting.value = false
  }
}

function printCashbox() {
  window.print()
}

onMounted(() => {
  loadCashbox()
})
</script>
