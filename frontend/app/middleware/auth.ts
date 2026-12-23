export default defineNuxtRouteMiddleware(async (to) => {
  const { hydrateToken, fetchMe, isAuthenticated } = useAuth()
  hydrateToken()

  const user = await fetchMe()
  if (!user || !isAuthenticated.value) {
    return navigateTo(`/login?redirect=${encodeURIComponent(to.fullPath)}`)
  }

  // Isolate doctor accounts strictly to the Doctor Portal (/doctor)
  if (user.role === 'doctor' && !to.path.startsWith('/doctor')) {
    return navigateTo('/doctor', { replace: true })
  }

  // Prevent non-doctor accounts from landing on the Doctor Portal
  if (user.role !== 'doctor' && to.path.startsWith('/doctor')) {
    return navigateTo(user.role === 'super_admin' ? '/admin' : '/company', { replace: true })
  }
})
