<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">محاكي البوت العام</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">اختبر ردود الذكاء الاصطناعي ومحرك الحجوزات لأي منشأة مسجلة في النظام.</p>
      </div>
    </div>

    <!-- Chat Container -->
    <div class="mx-auto max-w-4xl overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-xs">
      <!-- Top Bar -->
      <div class="flex flex-wrap items-center justify-between gap-3 bg-[#1F2227] px-5 py-4 text-white">
        <div class="flex items-center gap-3">
          <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#10B981] text-white">
            <Bot class="h-5 w-5" />
          </div>
          <div>
            <p class="text-sm font-black">{{ selectedCompanyName || 'اختر منشأة للاختبار' }}</p>
            <p class="text-[11px] text-emerald-400">محاكي السوبر أدمن المباشر</p>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="selectedCompanyId"
            class="rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-bold text-white focus:border-[#10B981] focus:outline-none"
            @change="resetChat"
          >
            <option v-for="c in companies" :key="c.id" :value="c.id" class="text-[#181A1F]">{{ c.name }}</option>
          </select>

          <input
            v-model="customerPhone"
            type="text"
            dir="ltr"
            placeholder="96777000999"
            class="w-36 rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs text-white placeholder-slate-400 focus:border-[#10B981] focus:outline-none"
          />

          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-lg bg-white/10 px-3 py-1.5 text-xs font-bold text-white hover:bg-white/20"
            @click="resetChat"
          >
            <RotateCcw class="h-3.5 w-3.5" />
            <span>بدء محادثة جديدة</span>
          </button>
        </div>
      </div>

      <!-- Messages -->
      <div ref="chatBox" class="h-[440px] space-y-3 overflow-y-auto bg-[#F8FAFC] p-5">
        <div
          v-for="(msg, i) in messages"
          :key="i"
          class="flex"
          :class="msg.sender === 'customer' ? 'justify-start' : 'justify-end'"
        >
          <div
            class="max-w-[82%] rounded-2xl px-4 py-3 text-xs leading-relaxed sm:text-sm"
            :class="msg.sender === 'customer'
              ? 'border border-gray-200 bg-white text-[#181A1F] shadow-2xs'
              : 'bg-[#1F2227] text-white shadow-xs'"
          >
            <p class="whitespace-pre-wrap">{{ msg.message }}</p>
            <div class="mt-1.5 flex items-center justify-between gap-3 text-[10px] opacity-60">
              <span>{{ msg.sender === 'customer' ? 'العميل (تجريبي)' : 'البوت الذكي' }}</span>
              <span v-if="msg.engine" class="text-emerald-400">{{ msg.engine }}</span>
            </div>
          </div>
        </div>

        <div v-if="sending" class="flex justify-end">
          <div class="rounded-2xl bg-[#1F2227] px-4 py-3 text-xs font-bold text-emerald-400">
            جاري كتابة الرد...
          </div>
        </div>
      </div>

      <!-- Quick Sample Prompts -->
      <div class="flex flex-wrap gap-2 border-t border-gray-100 bg-white px-5 py-2.5">
        <button
          v-for="sample in quickSamples"
          :key="sample"
          type="button"
          class="rounded-full border border-gray-200 bg-slate-50 px-3 py-1 text-xs font-bold text-slate-600 transition hover:border-[#10B981] hover:text-[#181A1F]"
          @click="sendText(sample)"
        >
          {{ sample }}
        </button>
      </div>

      <!-- Input Form -->
      <form class="flex items-center gap-2 border-t border-gray-100 bg-white p-4" @submit.prevent="sendText()">
        <input
          v-model="inputText"
          type="text"
          placeholder="اكتب رسالة العميل هنا لاختبار الرد..."
          class="flex-1 rounded-xl border border-gray-200 bg-slate-50/50 px-4 py-2.5 text-sm focus:border-[#10B981] focus:bg-white focus:outline-none"
        />
        <button
          type="submit"
          :disabled="sending || !inputText.trim() || !selectedCompanyId"
          class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-50 sm:text-sm"
        >
          <Send class="h-4 w-4" />
          <span>إرسال</span>
        </button>
      </form>
    </div>
  </div>
</template>

<script setup lang="ts">
import { Bot, RotateCcw, Send } from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const companies = ref<any[]>([])
const selectedCompanyId = ref<number | null>(null)
const customerPhone = ref('96777000999')
const inputText = ref('')
const sending = ref(false)
const chatBox = ref<HTMLElement | null>(null)
const messages = ref<Array<{ sender: 'customer' | 'bot'; message: string; engine?: string }>>([])

const quickSamples = [
  'السلام عليكم',
  'ما هي الخدمات والأسعار؟',
  'أين موقعكم وساعات الدوام؟',
  'أبغى أحجز موعد',
]

const selectedCompanyName = computed(() =>
  companies.value.find(c => c.id === selectedCompanyId.value)?.name || ''
)

const scrollBottom = () => {
  nextTick(() => {
    if (chatBox.value) {
      chatBox.value.scrollTop = chatBox.value.scrollHeight
    }
  })
}

const loadCompanies = async () => {
  try {
    const res = await request<any>('/admin/companies')
    companies.value = res.companies || []
    if (companies.value.length && !selectedCompanyId.value) {
      selectedCompanyId.value = companies.value[0].id
      await resetChat()
    }
  } catch (err: any) {
    toast.error('تعذر تحميل المنشآت', extractErrorMessage(err))
  }
}

const resetChat = async () => {
  if (!selectedCompanyId.value) return
  try {
    const res = await request<any>('/admin/simulator/reset', {
      method: 'POST',
      body: {
        company_id: selectedCompanyId.value,
        customer_phone: customerPhone.value,
      },
    })
    messages.value = [{ sender: 'bot', message: res.greeting || 'مرحباً بك! كيف يمكنني مساعدتك اليوم؟' }]
    scrollBottom()
  } catch (err: any) {
    toast.error('تعذر إعادة التعيين', extractErrorMessage(err))
  }
}

const sendText = async (override?: string) => {
  const txt = (override ?? inputText.value).trim()
  if (!txt || sending.value || !selectedCompanyId.value) return
  if (!override) inputText.value = ''
  messages.value.push({ sender: 'customer', message: txt })
  scrollBottom()

  sending.value = true
  try {
    const res = await request<any>('/admin/simulator/send', {
      method: 'POST',
      body: {
        company_id: selectedCompanyId.value,
        customer_phone: customerPhone.value,
        message: txt,
      },
    })
    messages.value.push({ sender: 'bot', message: res.reply || '—', engine: res.engine })
    scrollBottom()
  } catch (err: any) {
    toast.error('تعذر الإرسال', extractErrorMessage(err))
  } finally {
    sending.value = false
  }
}

onMounted(loadCompanies)
</script>
