<template>
  <div class="flex min-h-screen items-center justify-center bg-[#F6F7F9]">
    <p class="text-sm font-bold text-slate-500">جاري التوجيه لصفحة تسجيل الدخول...</p>
  </div>
</template>

<script setup lang="ts">
onMounted(() => {
  navigateTo('/login?redirect=/admin', { replace: true })
})
</script>
