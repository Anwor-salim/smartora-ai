export default defineNuxtRouteMiddleware(async (to) => {
  const { hydrateToken, fetchMe, isAuthenticated, isSuperAdmin } = useAuth()
  hydrateToken()

  const user = await fetchMe()
  if (!user || !isAuthenticated.value) {
    return navigateTo(`/login?redirect=${encodeURIComponent(to.fullPath)}`)
  }

  if (!isSuperAdmin.value) {
    return navigateTo('/company')
  }
})
