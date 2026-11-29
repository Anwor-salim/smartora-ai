<template>
  <div class="rounded-2xl border border-gray-100 bg-white p-10 text-center text-sm font-bold text-slate-400">
    جاري التحويل إلى صفحة الحجوزات والإعدادات الموحدة...
  </div>
</template>

<script setup lang="ts">
definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

onMounted(async () => {
  if (!useAuth().hasModule('appointments')) {
    await navigateTo('/company/addons')
    return
  }
  await navigateTo('/company/appointments?view=settings', { replace: true })
})
</script>
