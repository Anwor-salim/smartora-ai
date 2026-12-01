<template>
  <div class="flex min-h-screen items-center justify-center bg-[#F6F7F9]">
    <div class="flex flex-col items-center gap-3 text-center">
      <img src="/app-icon.svg" alt="SmartOra AI" class="h-12 w-12 rounded-2xl shadow-sm" />
      <p class="text-sm font-bold text-slate-500">جاري التحقق من الجلسة...</p>
    </div>
  </div>
</template>

<script setup lang="ts">
const { hydrateToken, fetchMe, isAuthenticated, isSuperAdmin } = useAuth()

onMounted(async () => {
  hydrateToken()
  const user = await fetchMe()
  if (user && isAuthenticated.value) {
    await navigateTo(isSuperAdmin.value ? '/admin' : '/company', { replace: true })
  } else {
    await navigateTo('/login', { replace: true })
  }
})
</script>
