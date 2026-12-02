<template>
  <div class="space-y-3">
    <!-- Copyable Webhook Box -->
    <div class="rounded-xl border border-slate-200 bg-slate-50/90 p-3.5 text-xs space-y-2.5">
      <div class="flex items-center justify-between gap-2">
        <span class="font-black text-[#181A1F]">بيانات ربط Webhook ({{ channelLabel }})</span>
        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-black text-emerald-800">
          تُنسخ إلى لوحة Meta للعميل
        </span>
      </div>

      <div class="flex items-center justify-between gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2">
        <div class="min-w-0">
          <p class="text-[10px] font-bold text-slate-400">Callback URL</p>
          <p class="truncate font-mono text-[11px] font-bold text-[#181A1F]" dir="ltr">{{ webhookUrl }}</p>
        </div>
        <button
          type="button"
          class="shrink-0 rounded-lg border border-gray-200 bg-slate-50 px-2.5 py-1 text-[11px] font-extrabold text-slate-700 hover:bg-emerald-50 hover:text-emerald-700"
          @click="copyValue('url', webhookUrl)"
        >
          {{ copiedKey === 'url' ? 'تم النسخ ✓' : 'نسخ' }}
        </button>
      </div>

      <div class="flex items-center justify-between gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2">
        <div class="min-w-0">
          <p class="text-[10px] font-bold text-slate-400">Verify Token</p>
          <p class="truncate font-mono text-[11px] font-bold text-[#181A1F]" dir="ltr">{{ verifyToken }}</p>
        </div>
        <button
          type="button"
          class="shrink-0 rounded-lg border border-gray-200 bg-slate-50 px-2.5 py-1 text-[11px] font-extrabold text-slate-700 hover:bg-emerald-50 hover:text-emerald-700"
          @click="copyValue('token', verifyToken)"
        >
          {{ copiedKey === 'token' ? 'تم النسخ ✓' : 'نسخ' }}
        </button>
      </div>
    </div>

    <!-- Done-For-You 3-Step Guide -->
    <details class="rounded-xl border border-emerald-200/80 bg-emerald-50/40 px-3.5 py-2.5 text-xs">
      <summary class="cursor-pointer font-black text-emerald-900 select-none">
        ⚡ دليل الربط الرسمي السريع في 10 دقائق (تطبيق وتوكن العميل — بدون سجل تجاري)
      </summary>
      <ol class="mt-2.5 list-decimal space-y-1.5 ps-4 text-[11px] font-bold leading-relaxed text-slate-700">
        <li>من حافظة أعمال العميل في Meta أنشئ تطبيقاً وأنشئ <strong>System User Token</strong> دائم بالصلاحيات المطلوبة (يعمل لأصول العميل بدون توثيق تجاري أو App Review).</li>
        <li>أدخل الحقول الثلاثة فقط أعلاه: <strong dir="ltr">{{ idLabel }}</strong> + <strong>التوكن الدائم</strong> + <strong dir="ltr">App Secret</strong> ثم اضغط <strong>حفظ وفحص الربط</strong>.</li>
        <li>في إعدادات Webhooks داخل تطبيق العميل الصق <strong>Callback URL</strong> و<strong>Verify Token</strong> أعلاه واشترك في الحقول (<span class="font-mono" dir="ltr">{{ webhookFieldsHint }}</span>).</li>
      </ol>
    </details>
  </div>
</template>

<script setup lang="ts">
const props = defineProps<{
  webhookUrl: string
  verifyToken: string
  channelLabel: string
  idLabel: string
  webhookFieldsHint: string
}>()

const copiedKey = ref<'url' | 'token' | null>(null)

const copyValue = async (key: 'url' | 'token', val: string) => {
  if (!val) return
  try {
    await navigator.clipboard.writeText(val)
    copiedKey.value = key
    setTimeout(() => {
      if (copiedKey.value === key) copiedKey.value = null
    }, 1800)
  } catch {
    // fallback ignored if clipboard blocked
  }
}
</script>
