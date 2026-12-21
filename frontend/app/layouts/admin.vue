<template>
  <div class="h-screen overflow-hidden bg-[#F6F7F9] text-[#181A1F] flex">
    <!-- Mobile Backdrop -->
    <div
      v-if="mobileMenuOpen"
      class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs lg:hidden"
      @click="mobileMenuOpen = false"
    ></div>

    <!-- Dark Charcoal Sidebar -->
    <aside
      class="fixed inset-y-0 z-50 flex w-64 shrink-0 flex-col bg-[#1F2227] text-slate-300 transition-transform duration-200 lg:static lg:translate-x-0"
      :class="[
        locale === 'ar' ? 'right-0' : 'left-0',
        mobileMenuOpen
          ? 'translate-x-0'
          : (locale === 'ar' ? 'translate-x-full lg:translate-x-0' : '-translate-x-full lg:translate-x-0')
      ]"
    >
      <!-- Sidebar Brand -->
      <div class="flex h-16 items-center justify-between border-b border-white/10 px-4">
        <NuxtLink to="/admin" class="flex items-center gap-2.5 min-w-0">
          <img src="/app-icon.svg" alt="SmartOra AI" class="h-9 w-9 shrink-0 rounded-xl shadow-sm" />
          <div class="min-w-0">
            <p class="truncate text-sm font-black tracking-tight text-white">SmartOra AI</p>
            <p class="truncate text-[11px] font-medium text-emerald-400">
              {{ t('adminDashboard') }}
            </p>
          </div>
        </NuxtLink>

        <button
          type="button"
          class="rounded-lg p-1.5 text-slate-400 hover:bg-white/10 hover:text-white lg:hidden"
          @click="mobileMenuOpen = false"
        >
          <X class="h-5 w-5" />
        </button>
      </div>

      <!-- Navigation List -->
      <nav class="sidebar-scroll flex-1 space-y-1 overflow-y-auto px-3 py-4">
        <NuxtLink
          v-for="item in navItems"
          :key="item.to"
          :to="item.to"
          class="flex items-center justify-between rounded-xl px-3.5 py-2.5 text-sm transition duration-150"
          :class="isActiveRoute(item.to, item.exact)
            ? 'bg-[#10B981] font-extrabold text-white shadow-sm'
            : 'font-medium text-slate-300 hover:bg-[#2A2E35] hover:text-white'"
        >
          <span class="flex items-center gap-3 min-w-0">
            <component :is="item.icon" class="h-4.5 w-4.5 shrink-0" />
            <span class="truncate">{{ item.label }}</span>
          </span>
          <span
            v-if="item.badge && item.badge > 0"
            class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
            :class="isActiveRoute(item.to, item.exact)
              ? 'bg-white/20 text-white'
              : (item.badgeTone === 'danger' ? 'bg-rose-500/20 text-rose-400' : 'bg-emerald-500/20 text-emerald-400')"
          >
            {{ item.badge }}
          </span>
        </NuxtLink>
      </nav>

      <!-- Bottom Pinned Link to Company Portal -->
      <div class="border-t border-white/10 p-3 space-y-1">
        <NuxtLink
          to="/company"
          class="flex items-center justify-between rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-300 transition duration-150 hover:bg-[#2A2E35] hover:text-white"
        >
          <span class="flex items-center gap-3 min-w-0">
            <LayoutGrid class="h-4.5 w-4.5 shrink-0 text-emerald-400" />
            <span class="truncate">{{ t('companyPortal') }}</span>
          </span>
          <ExternalLink class="h-3.5 w-3.5 shrink-0 text-slate-400" />
        </NuxtLink>
      </div>
    </aside>

    <!-- Main Column -->
    <div class="flex min-w-0 flex-1 flex-col">
      <!-- White Top Header -->
      <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-gray-100 bg-white px-4 sm:px-6 lg:px-8">
        <!-- Mobile Menu Toggle + Quick Role Pill -->
        <div class="flex items-center gap-3">
          <button
            type="button"
            class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-gray-200 bg-white text-slate-700 hover:bg-slate-50 lg:hidden"
            @click="mobileMenuOpen = true"
          >
            <Menu class="h-5 w-5" />
          </button>

          <div class="hidden sm:inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3 py-1.5 text-xs">
            <ShieldCheck class="h-4 w-4 text-emerald-600" />
            <span class="font-extrabold text-emerald-800">لوحة تحكم الإدارة العامة (السوبر أدمن)</span>
          </div>
        </div>

        <!-- User Profile & Language Toggle -->
        <div class="flex items-center gap-3">
          <NuxtLink
            to="/admin/logs"
            class="relative inline-flex h-9 w-9 items-center justify-center rounded-xl border border-gray-200 bg-white text-slate-600 transition hover:bg-slate-50"
            title="سجل أخطاء النظام (Laravel Logs)"
          >
            <Terminal class="h-4 w-4" />
            <span
              v-if="errorLogsBadge > 0"
              class="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-black text-white"
            >
              {{ errorLogsBadge > 99 ? '99+' : errorLogsBadge }}
            </span>
          </NuxtLink>

          <NuxtLink
            to="/admin/notifications"
            class="relative inline-flex h-9 w-9 items-center justify-center rounded-xl border border-gray-200 bg-white text-slate-600 transition hover:bg-slate-50"
            title="التنبيهات الفورية"
          >
            <Bell class="h-4 w-4" />
            <span
              v-if="unreadNotificationsBadge > 0"
              class="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-black text-white"
            >
              {{ unreadNotificationsBadge > 99 ? '99+' : unreadNotificationsBadge }}
            </span>
          </NuxtLink>

          <button
            type="button"
            class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50"
            @click="toggleLocale"
          >
            <Globe class="h-4 w-4 text-slate-500" />
            <span>{{ t('switchLangLabel') }}</span>
          </button>

          <!-- User Dropdown -->
          <div class="relative">
            <button
              type="button"
              class="flex items-center gap-2.5 rounded-2xl border border-gray-100 bg-slate-50/60 px-2.5 py-1.5 transition hover:bg-slate-100"
              @click="profileMenuOpen = !profileMenuOpen"
            >
              <div class="flex h-9 w-9 items-center justify-center rounded-full bg-[#10B981] text-sm font-black text-white">
                {{ userInitial }}
              </div>
              <div class="hidden text-start sm:block">
                <p class="max-w-[140px] truncate text-xs font-extrabold text-[#181A1F]">{{ user?.name || 'السوبر أدمن' }}</p>
                <p class="max-w-[140px] truncate text-[11px] text-slate-400">{{ user?.email }}</p>
              </div>
              <ChevronDown class="h-4 w-4 text-slate-400" />
            </button>

            <div
              v-if="profileMenuOpen"
              class="absolute top-full mt-2 w-60 rounded-2xl border border-gray-100 bg-white p-2 shadow-xl"
              :class="locale === 'ar' ? 'left-0' : 'right-0'"
            >
              <div class="border-b border-gray-100 px-3 py-2">
                <p class="truncate text-xs font-extrabold text-[#181A1F]">{{ user?.name || 'السوبر أدمن' }}</p>
                <p class="truncate text-[11px] text-slate-400">{{ user?.email }}</p>
              </div>

              <NuxtLink
                to="/company"
                class="mt-1 flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                @click="profileMenuOpen = false"
              >
                <LayoutGrid class="h-4 w-4 text-emerald-600" />
                <span>{{ t('companyPortal') }}</span>
              </NuxtLink>

              <button
                type="button"
                class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-rose-600 hover:bg-rose-50"
                @click="logout"
              >
                <LogOut class="h-4 w-4" />
                <span>{{ t('logout') }}</span>
              </button>
            </div>
          </div>
        </div>
      </header>

      <!-- Page Content Canvas -->
      <main class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-[1380px]">
          <slot />
        </div>
      </main>
    </div>
  </div>
</template>

<script setup lang="ts">
import {
  LayoutDashboard,
  Building2,
  MessageSquare,
  Users,
  Bell,
  Terminal,
  Activity,
  Bot,
  Sparkles,
  Boxes,
  LayoutGrid,
  ExternalLink,
  ShieldCheck,
  Menu,
  X,
  Globe,
  ChevronDown,
  LogOut,
} from 'lucide-vue-next'

const route = useRoute()
const { user, logout } = useAuth()
const { locale, toggleLocale, t } = useLocale()
const { request } = useApi()

const mobileMenuOpen = ref(false)
const profileMenuOpen = ref(false)
const pendingCompaniesBadge = useState<number>('admin_pending_companies_badge', () => 0)
const pendingFeatureRequestsBadge = useState<number>('admin_pending_feature_requests_badge', () => 0)
const unreadNotificationsBadge = useState<number>('admin_unread_notifications_badge', () => 0)
const errorLogsBadge = useState<number>('admin_error_logs_badge', () => 0)

const userInitial = computed(() => {
  const name = (user.value?.name || 'أ').trim()
  return name.charAt(0).toUpperCase()
})

const navItems = computed(() => [
  { to: '/admin', label: t('dashboard'), icon: LayoutDashboard, exact: true },
  { to: '/admin/companies', label: t('companies'), icon: Building2, exact: false, badge: pendingCompaniesBadge.value },
  { to: '/admin/features', label: t('featuresCatalog'), icon: Boxes, exact: false },
  { to: '/admin/feature-requests', label: t('featureRequests'), icon: Sparkles, exact: false, badge: pendingFeatureRequestsBadge.value },
  { to: '/admin/conversations', label: t('globalConversations'), icon: MessageSquare, exact: false },
  { to: '/admin/users', label: t('users'), icon: Users, exact: false },
  { to: '/admin/notifications', label: t('notifications'), icon: Bell, exact: false, badge: unreadNotificationsBadge.value },
  { to: '/admin/logs', label: t('systemLogs'), icon: Terminal, exact: false, badge: errorLogsBadge.value, badgeTone: 'danger' },
  { to: '/admin/health', label: t('systemHealth'), icon: Activity, exact: false },
  { to: '/admin/simulator', label: t('globalSimulator'), icon: Bot, exact: false },
])

const isActiveRoute = (path: string, exact = false) => {
  if (exact) return route.path === path
  return route.path === path || route.path.startsWith(path + '/')
}

const refreshAdminBadges = async () => {
  try {
    const res = await request<any>('/admin/dashboard')
    pendingCompaniesBadge.value = res?.kpis?.pending_companies ?? 0
    pendingFeatureRequestsBadge.value = res?.kpis?.pending_feature_requests ?? 0
    unreadNotificationsBadge.value = res?.kpis?.unread_notifications ?? 0
    errorLogsBadge.value = res?.kpis?.log_errors_count ?? 0
  } catch {
    // ignore badge fetch errors
  }
}

watch(() => route.fullPath, () => {
  mobileMenuOpen.value = false
  profileMenuOpen.value = false
})

onMounted(() => {
  refreshAdminBadges()
})
</script>
