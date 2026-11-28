<template>
  <div class="space-y-5">
    <!-- Top Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex items-center gap-3">
        <NuxtLink
          to="/admin/conversations"
          class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-gray-200 bg-white text-slate-600 hover:bg-slate-50"
        >
          <ArrowRight class="h-4 w-4" />
        </NuxtLink>
        <div>
          <h1 class="text-xl font-black text-[#181A1F] sm:text-2xl">{{ conversation?.customer_name || 'تفاصيل المحادثة' }}</h1>
          <p class="text-xs font-mono text-slate-400" dir="ltr">
            {{ conversation?.company_name }} · {{ conversation?.customer_identifier }}
          </p>
        </div>
      </div>

      <div v-if="conversation" class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-extrabold transition"
          :class="conversation.ai_paused ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'bg-amber-50 text-amber-800 hover:bg-amber-100'"
          @click="togglePause"
        >
          <Play v-if="conversation.ai_paused" class="h-4 w-4" />
          <Pause v-else class="h-4 w-4" />
          <span>{{ conversation.ai_paused ? 'إعادة تفعيل البوت' : 'إيقاف البوت مؤقتاً' }}</span>
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-xl bg-[#1F2227] px-4 py-2 text-xs font-bold text-white hover:bg-[#2A2E35]"
          @click="resetContext"
        >
          <RotateCcw class="h-4 w-4" />
          <span>تصفير السياق</span>
        </button>
      </div>
    </div>

    <div v-if="loading" class="rounded-2xl border border-gray-100 bg-white p-10 text-center text-sm font-bold text-slate-400">
      جاري تحميل سجل الرسائل...
    </div>

    <template v-else-if="conversation">
      <!-- Info Bar -->
      <div class="grid grid-cols-1 gap-3 rounded-2xl border border-gray-100 bg-white p-4 sm:grid-cols-4">
        <div>
          <p class="text-[11px] font-bold text-slate-400">المنشأة</p>
          <p class="mt-0.5 text-sm font-extrabold text-[#181A1F]">{{ conversation.company_name }}</p>
        </div>
        <div>
          <p class="text-[11px] font-bold text-slate-400">القناة</p>
          <p class="mt-0.5 text-sm font-extrabold text-[#181A1F]">{{ channelLabel(conversation.channel) }}</p>
        </div>
        <div>
          <p class="text-[11px] font-bold text-slate-400">معرف العميل</p>
          <p class="mt-0.5 font-mono text-sm font-bold text-[#181A1F]" dir="ltr">{{ conversation.customer_identifier }}</p>
        </div>
        <div>
          <p class="text-[11px] font-bold text-slate-400">حالة الرد الآلي</p>
          <p class="mt-0.5 text-sm font-extrabold" :class="conversation.ai_paused ? 'text-rose-600' : 'text-emerald-600'">
            {{ conversation.ai_paused ? 'متوقف للتدخل البشري' : 'نشط ويعمل' }}
          </p>
        </div>
      </div>

      <!-- Messages Thread -->
      <div class="rounded-2xl border border-gray-100 bg-white p-5">
        <div class="mb-4 flex items-center justify-between border-b border-gray-100 pb-3">
          <h3 class="text-sm font-black text-[#181A1F]">سجل المحادثة ({{ messages.length }} رسالة)</h3>
          <span class="text-xs text-slate-400">{{ conversation.last_interaction_formatted }}</span>
        </div>

        <div class="max-h-[540px] space-y-3 overflow-y-auto px-1">
          <div
            v-for="msg in messages"
            :key="msg.id"
            class="flex"
            :class="msg.sender === 'customer' ? 'justify-start' : 'justify-end'"
          >
            <div
              class="max-w-[82%] rounded-2xl px-4 py-3 text-xs leading-relaxed sm:text-sm"
              :class="msg.sender === 'customer'
                ? 'border border-gray-200 bg-slate-50 text-[#181A1F]'
                : 'bg-[#1F2227] text-white'"
            >
              <p class="mb-1 text-[11px] font-extrabold" :class="msg.sender === 'customer' ? 'text-slate-500' : 'text-emerald-400'">
                {{ msg.sender === 'customer' ? 'العميل' : 'البوت الذكي' }}
              </p>
              <p class="whitespace-pre-wrap">{{ msg.message }}</p>
              <p class="mt-1.5 text-[10px] opacity-60" dir="ltr">{{ msg.created_at_formatted }}</p>
            </div>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { ArrowRight, Play, Pause, RotateCcw } from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const route = useRoute()
const { request, extractErrorMessage } = useApi()
const toast = useToast()

const loading = ref(true)
const conversation = ref<any>(null)
const messages = ref<any[]>([])

const channelLabel = (ch: string) => ({ instagram: 'انستقرام', messenger: 'ماسنجر', whatsapp: 'واتساب' }[ch] || ch)

const loadDetail = async () => {
  loading.value = true
  try {
    const res = await request<any>(`/admin/conversations/${route.params.id}`)
    conversation.value = res.conversation
    messages.value = res.messages || []
  } catch (err: any) {
    toast.error('تعذر تحميل المحادثة', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const togglePause = async () => {
  try {
    const res = await request<any>(`/admin/conversations/${route.params.id}/toggle-pause`, { method: 'POST' })
    toast.success(res.message)
    await loadDetail()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const resetContext = async () => {
  try {
    const res = await request<any>(`/admin/conversations/${route.params.id}/reset-context`, { method: 'POST' })
    toast.success(res.message)
    await loadDetail()
  } catch (err: any) {
    toast.error('تعذر التصفير', extractErrorMessage(err))
  }
}

onMounted(loadDetail)
</script>
