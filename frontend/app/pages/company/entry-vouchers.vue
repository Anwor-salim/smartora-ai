<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-[#181A1F]">سندات الدخول</h1>
        <p class="mt-1 text-sm font-medium text-slate-500">
          معالجة دفع الدخولية للمواعيد المؤكدة والمقبولة وإصدار سند الدخولية للمراجع.
        </p>
      </div>
    </div>

    <!-- Filters & Search -->
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
      <div class="flex flex-wrap gap-2">
        <button
          v-for="tab in filterTabs"
          :key="tab.value"
          type="button"
          class="rounded-xl px-3.5 py-2 text-xs font-extrabold transition"
          :class="paymentFilter === tab.value ? 'bg-[#10B981] text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
          @click="paymentFilter = tab.value; loadVouchers()"
        >
          {{ tab.label }}
        </button>
      </div>

      <div class="w-full sm:w-72">
        <input
          v-model="searchQuery"
          type="text"
          placeholder="ابحث باسم المراجع، الجوال، رقم الحجز، الطبيب..."
          class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-xs outline-none focus:border-emerald-500"
          @input="debouncedLoad"
        />
      </div>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-xs">
      <div v-if="loading" class="py-12 text-center text-xs font-bold text-slate-500">
        جاري تحميل المواعيد المؤكدة...
      </div>
      <div v-else-if="loadError" class="py-12 text-center text-xs font-bold text-red-600">
        {{ loadError }}
      </div>
      <div v-else-if="!vouchers.length" class="py-12 text-center text-xs font-bold text-slate-500">
        لا توجد مواعيد مطابقة حالياً.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-right text-xs">
          <thead>
            <tr class="border-b border-gray-100 bg-slate-50/80 text-[11px] font-extrabold text-slate-500">
              <th class="py-3 px-4">الحجز والدور</th>
              <th class="py-3 px-4">المراجع والجوال</th>
              <th class="py-3 px-4">الطبيب والموعد</th>
              <th class="py-3 px-4">العربون</th>
              <th class="py-3 px-4">حالة الدخولية</th>
              <th class="py-3 px-4 text-left">الإجراء</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="v in vouchers" :key="v.id" class="hover:bg-slate-50/60">
              <td class="py-3.5 px-4">
                <div class="font-black text-[#181A1F]" dir="ltr">#{{ v.booking_code }}</div>
                <div v-if="v.queue_number" class="mt-0.5 text-[11px] font-bold text-emerald-700">
                  دور #{{ v.queue_number }}
                </div>
              </td>
              <td class="py-3.5 px-4">
                <div class="font-black text-[#181A1F]">{{ v.customer_name }}</div>
                <div class="mt-0.5 text-[11px] font-medium text-slate-500" dir="ltr">{{ v.customer_phone }}</div>
              </td>
              <td class="py-3.5 px-4">
                <div class="font-bold text-slate-800">{{ v.doctor_name || '—' }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500">
                  {{ v.appointment_date }}
                  <span v-if="v.appointment_time">• {{ v.appointment_time }}</span>
                </div>
              </td>
              <td class="py-3.5 px-4">
                <span
                  v-if="v.deposit_paid_amount > 0"
                  class="inline-flex rounded-full bg-sky-50 px-2.5 py-0.5 text-[11px] font-bold text-sky-700"
                >
                  مدفوع {{ v.deposit_paid_amount }} {{ v.currency }}
                </span>
                <span v-else class="text-[11px] text-slate-400">بدون عربون</span>
              </td>
              <td class="py-3.5 px-4">
                <span
                  v-if="v.entry_payment_status === 'paid'"
                  class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-extrabold text-emerald-700"
                >
                  ✓ مدفوعة ({{ v.entry_paid_amount }} {{ v.currency }})
                </span>
                <span
                  v-else
                  class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-extrabold text-amber-700"
                >
                  بانتظار الدفع
                </span>
              </td>
              <td class="py-3.5 px-4 text-left">
                <button
                  v-if="v.entry_payment_status !== 'paid'"
                  type="button"
                  class="rounded-xl bg-[#10B981] px-3.5 py-1.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669]"
                  @click="openPayModal(v)"
                >
                  تم الدفع
                </button>
                <button
                  v-else
                  type="button"
                  class="rounded-xl border border-gray-200 bg-white px-3.5 py-1.5 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50"
                  @click="openReceiptPreview(v)"
                >
                  عرض / طباعة السند
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Payment Modal -->
    <div
      v-if="payModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-xs"
      @click.self="payModalOpen = false"
    >
      <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-xl">
        <div class="mb-4 border-b border-gray-100 pb-3">
          <h3 class="text-base font-black text-[#181A1F]">تأكيد دفع الدخولية</h3>
          <p class="mt-0.5 text-xs font-medium text-slate-500">أدخل رسوم الدخولية ليتم احتساب المتبقي وإصدار السند.</p>
        </div>
        <form v-if="selectedItem" class="space-y-4" @submit.prevent="confirmPayment">
        <div class="rounded-2xl border border-gray-100 bg-slate-50 p-3.5 text-xs space-y-1.5">
          <div class="flex justify-between">
            <span class="text-slate-500">المراجع:</span>
            <span class="font-black text-[#181A1F]">{{ selectedItem.customer_name }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">الطبيب:</span>
            <span class="font-bold text-slate-800">{{ selectedItem.doctor_name || '—' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">رقم الحجز:</span>
            <span class="font-black text-emerald-700" dir="ltr">#{{ selectedItem.booking_code }}</span>
          </div>
          <div v-if="selectedItem.deposit_paid_amount > 0" class="flex justify-between text-sky-700">
            <span>العربون المدفوع مسبقاً:</span>
            <span class="font-black">{{ selectedItem.deposit_paid_amount }} {{ selectedItem.currency }}</span>
          </div>
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">
            إجمالي رسوم الدخولية ({{ selectedItem.currency }}) *
          </label>
          <input
            v-model.number="payForm.entry_fee_amount"
            type="number"
            min="0"
            step="0.01"
            required
            class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-sm font-bold outline-none focus:border-emerald-500"
          />
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">
            المبلغ المدفوع الآن ({{ selectedItem.currency }}) *
          </label>
          <input
            v-model.number="payForm.entry_paid_amount"
            type="number"
            min="0"
            step="0.01"
            required
            class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-sm font-bold outline-none focus:border-emerald-500"
          />
        </div>

        <p v-if="payError" class="rounded-xl bg-red-50 px-3 py-2 text-xs font-bold text-red-600">
          {{ payError }}
        </p>

        <div class="flex justify-end gap-2 border-t border-gray-100 pt-3">
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="payModalOpen = false"
          >
            إلغاء
          </button>
          <button
            type="submit"
            :disabled="paying"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-50"
          >
            {{ paying ? 'جاري التأكيد...' : 'تأكيد الدفع وإصدار السند' }}
          </button>
        </div>
      </form>
      </div>
    </div>

    <!-- Printable Entry Voucher Modal -->
    <div
      v-if="receiptModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-xs"
      @click.self="receiptModalOpen = false"
    >
      <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-xl">
        <div class="mb-4 border-b border-gray-100 pb-3">
          <h3 class="text-base font-black text-[#181A1F]">سند دخولية مراجع</h3>
        </div>
        <div v-if="receiptVoucher" class="space-y-4">
        <div id="entry-voucher-print" class="rounded-2xl border border-gray-200 bg-white p-5 text-xs space-y-3">
          <div class="border-b border-dashed border-gray-200 pb-3 text-center">
            <div class="text-base font-black text-[#181A1F]">{{ companyInfo?.name || 'العيادة' }}</div>
            <div class="mt-1 text-xs font-extrabold text-emerald-700">سند دخولية مراجع</div>
            <div class="mt-1 text-[11px] font-bold text-slate-500" dir="ltr">
              {{ receiptVoucher.entry_voucher_number }}
            </div>
          </div>

          <div class="space-y-2">
            <div class="flex justify-between">
              <span class="text-slate-500">رقم الحجز:</span>
              <span class="font-black text-[#181A1F]" dir="ltr">#{{ receiptVoucher.booking_code }}</span>
            </div>
            <div v-if="receiptVoucher.queue_number" class="flex justify-between">
              <span class="text-slate-500">رقم الدور:</span>
              <span class="font-black text-emerald-700">#{{ receiptVoucher.queue_number }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-slate-500">اسم المراجع:</span>
              <span class="font-black text-[#181A1F]">{{ receiptVoucher.customer_name }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-slate-500">رقم الجوال:</span>
              <span class="font-bold text-slate-700" dir="ltr">{{ receiptVoucher.customer_phone }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-slate-500">الطبيب:</span>
              <span class="font-black text-[#181A1F]">{{ receiptVoucher.doctor_name || '—' }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-slate-500">تاريخ الموعد:</span>
              <span class="font-bold text-slate-700">
                {{ receiptVoucher.appointment_date }}
                <span v-if="receiptVoucher.appointment_time">({{ receiptVoucher.appointment_time }})</span>
              </span>
            </div>
          </div>

          <div class="border-t border-dashed border-gray-200 pt-3 space-y-1.5">
            <div class="flex justify-between">
              <span class="text-slate-500">إجمالي الدخولية:</span>
              <span class="font-black text-[#181A1F]">
                {{ receiptVoucher.entry_fee_amount }} {{ receiptVoucher.currency || companyInfo?.currency || 'SAR' }}
              </span>
            </div>
            <div v-if="receiptVoucher.deposit_paid_amount > 0" class="flex justify-between text-sky-700">
              <span>العربون المدفوع:</span>
              <span class="font-bold">
                {{ receiptVoucher.deposit_paid_amount }} {{ receiptVoucher.currency || companyInfo?.currency || 'SAR' }}
              </span>
            </div>
            <div class="flex justify-between text-sm font-black text-emerald-700">
              <span>المبلغ المدفوع:</span>
              <span>
                {{ receiptVoucher.entry_paid_amount }} {{ receiptVoucher.currency || companyInfo?.currency || 'SAR' }}
              </span>
            </div>
          </div>
        </div>

        <div class="flex justify-end gap-2">
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="receiptModalOpen = false"
          >
            إغلاق
          </button>
          <button
            type="button"
            class="rounded-xl bg-[#181A1F] px-5 py-2 text-xs font-black text-white shadow-xs transition hover:bg-slate-800"
            @click="printVoucher"
          >
            طباعة / حفظ PDF
          </button>
        </div>
      </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
definePageMeta({
  layout: 'company',
})

const { request } = useApi()
const { hasModule } = useAuth()
const toast = useToast()

const filterTabs = [
  { value: '', label: 'الكل' },
  { value: 'unpaid', label: 'بانتظار الدفع' },
  { value: 'paid', label: 'مدفوعة' },
]

const loading = ref(false)
const loadError = ref('')
const paymentFilter = ref('')
const searchQuery = ref('')
const vouchers = ref<any[]>([])
const companyInfo = ref<any>(null)

const payModalOpen = ref(false)
const paying = ref(false)
const payError = ref('')
const selectedItem = ref<any>(null)
const payForm = reactive({
  entry_fee_amount: 0,
  entry_paid_amount: 0,
})

const receiptModalOpen = ref(false)
const receiptVoucher = ref<any>(null)

let searchTimer: ReturnType<typeof setTimeout> | null = null
function debouncedLoad() {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => loadVouchers(), 300)
}

async function loadVouchers() {
  loading.value = true
  loadError.value = ''
  try {
    const params = new URLSearchParams()
    if (paymentFilter.value) params.set('payment_status', paymentFilter.value)
    if (searchQuery.value.trim()) params.set('search', searchQuery.value.trim())
    const qs = params.toString() ? `?${params.toString()}` : ''
    const res = await request<any>(`/company/entry-vouchers${qs}`)
    vouchers.value = res?.vouchers || []
    companyInfo.value = res?.company || null
  } catch (err: any) {
    vouchers.value = []
    loadError.value = err?.data?.message || err?.message || 'تعذر تحميل سندات الدخول.'
  } finally {
    loading.value = false
  }
}

function openPayModal(item: any) {
  payError.value = ''
  selectedItem.value = item
  payForm.entry_fee_amount = item.entry_fee_amount ?? 0
  const remaining = Math.max(0, (item.entry_fee_amount ?? 0) - (item.deposit_paid_amount ?? 0))
  payForm.entry_paid_amount = remaining
  payModalOpen.value = true
}

async function confirmPayment() {
  if (!selectedItem.value) return
  payError.value = ''
  paying.value = true
  try {
    const res = await request<any>(`/company/entry-vouchers/${selectedItem.value.id}/pay`, {
      method: 'POST',
      body: {
        entry_fee_amount: payForm.entry_fee_amount,
        entry_paid_amount: payForm.entry_paid_amount,
      },
    })
    toast.success('تم تأكيد الدفع وإصدار السند')
    payModalOpen.value = false
    await loadVouchers()
    if (res?.voucher) {
      receiptVoucher.value = {
        ...selectedItem.value,
        ...res.voucher,
      }
      receiptModalOpen.value = true
    }
  } catch (err: any) {
    payError.value = err?.data?.message || 'تعذر تأكيد الدفع.'
  } finally {
    paying.value = false
  }
}

function openReceiptPreview(item: any) {
  receiptVoucher.value = item
  receiptModalOpen.value = true
}

function printVoucher() {
  const el = document.getElementById('entry-voucher-print')
  if (!el) {
    window.print()
    return
  }
  const win = window.open('', '_blank', 'width=480,height=680')
  if (!win) {
    window.print()
    return
  }
  win.document.write(`
    <html dir="rtl" lang="ar">
      <head>
        <title>سند دخولية - ${receiptVoucher.value?.entry_voucher_number || ''}</title>
        <style>
          body { font-family: Tahoma, Arial, sans-serif; padding: 20px; color: #181a1f; }
          .box { border: 1px solid #e5e7eb; border-radius: 12px; padding: 18px; }
          .row { display: flex; justify-content: space-between; margin: 8px 0; font-size: 13px; }
          .center { text-align: center; border-bottom: 1px dashed #cbd5e1; padding-bottom: 12px; margin-bottom: 12px; }
          .total { border-top: 1px dashed #cbd5e1; padding-top: 10px; margin-top: 10px; font-weight: bold; color: #047857; }
        </style>
      </head>
      <body>
        <div class="box">${el.innerHTML}</div>
        <script>window.onload = function() { window.print(); }<\/script>
      </body>
    </html>
  `)
  win.document.close()
}

onMounted(async () => {
  if (!hasModule('entry_vouchers')) {
    toast.warning('ميزة سندات الدخول غير مفعّلة لمنشأتك')
    await navigateTo('/company/addons')
    return
  }
  await loadVouchers()
})
</script>
