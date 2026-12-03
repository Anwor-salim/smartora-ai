<template>
  <div class="h-screen overflow-hidden bg-[#F6F7F9] text-[#181A1F] flex">
    <!-- Mobile Backdrop -->
    <div
      v-if="mobileMenuOpen"
      class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs lg:hidden"
      @click="mobileMenuOpen = false"
    ></div>

    <!-- Dark Charcoal Sidebar (وقت اللزوم style) -->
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
        <NuxtLink to="/company" class="flex items-center gap-2.5 min-w-0">
          <img src="/app-icon.svg" alt="SmartOra AI" class="h-9 w-9 shrink-0 rounded-xl shadow-sm" />
          <div class="min-w-0">
            <p class="truncate text-sm font-black tracking-tight text-white">SmartOra AI</p>
            <p class="truncate text-[11px] font-medium text-slate-400">
              {{ activeCompany?.name || 'لوحة المنشأة' }}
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
              : 'bg-emerald-500/20 text-emerald-400'"
          >
            {{ item.badge }}
          </span>
        </NuxtLink>
      </nav>

      <!-- Bottom Pinned Account Settings Link -->
      <div class="border-t border-white/10 p-3 space-y-1">
        <NuxtLink
          to="/company/account"
          class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm transition duration-150"
          :class="route.path === '/company/account'
            ? 'bg-[#10B981] font-extrabold text-white shadow-sm'
            : 'font-medium text-slate-300 hover:bg-[#2A2E35] hover:text-white'"
        >
          <Settings class="h-4.5 w-4.5 shrink-0" />
          <span>إعدادات الحساب</span>
        </NuxtLink>
      </div>
    </aside>

    <!-- Main Column -->
    <div class="flex min-w-0 flex-1 flex-col">
      <!-- White Top Header -->
      <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-gray-100 bg-white px-4 sm:px-6 lg:px-8">
        <!-- Mobile Menu Toggle + Active Company Pill -->
        <div class="flex items-center gap-3">
          <button
            type="button"
            class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-gray-200 bg-white text-slate-700 hover:bg-slate-50 lg:hidden"
            @click="mobileMenuOpen = true"
          >
            <Menu class="h-5 w-5" />
          </button>

          <div v-if="isSuperAdmin && availableCompanies.length" class="hidden sm:flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3 py-1.5 text-xs">
            <span class="font-bold text-emerald-800">وضع المشرف:</span>
            <select
              :value="activeCompany?.id"
              class="bg-transparent font-extrabold text-[#181A1F] focus:outline-none"
              @change="onSwitchCompany"
            >
              <option v-for="c in availableCompanies" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
            <NuxtLink
              to="/admin"
              class="rounded-lg bg-[#10B981] px-2.5 py-1 text-[11px] font-extrabold text-white transition hover:bg-[#059669]"
            >
              {{ t('adminDashboard') }}
            </NuxtLink>
          </div>
        </div>

        <!-- User Profile & Language Toggle -->
        <div class="flex items-center gap-3">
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
                <p class="max-w-[140px] truncate text-xs font-extrabold text-[#181A1F]">{{ user?.name || 'مدير المنشأة' }}</p>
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
                <p class="truncate text-xs font-extrabold text-[#181A1F]">{{ activeCompany?.name }}</p>
                <p class="truncate text-[11px] text-slate-400">{{ user?.email }}</p>
              </div>

              <div v-if="isSuperAdmin && availableCompanies.length" class="border-b border-gray-100 p-2 sm:hidden">
                <label class="mb-1 block text-[11px] font-bold text-slate-500">تبديل المنشأة</label>
                <select
                  :value="activeCompany?.id"
                  class="w-full rounded-lg border border-gray-200 px-2 py-1.5 text-xs font-bold"
                  @change="onSwitchCompany"
                >
                  <option v-for="c in availableCompanies" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
              </div>

              <NuxtLink
                v-if="isSuperAdmin"
                to="/admin"
                class="mt-1 flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-emerald-700 hover:bg-emerald-50"
                @click="profileMenuOpen = false"
              >
                <ShieldCheck class="h-4 w-4 text-emerald-600" />
                <span>{{ t('adminDashboard') }}</span>
              </NuxtLink>
              <NuxtLink
                to="/company/settings"
                class="mt-1 flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                @click="profileMenuOpen = false"
              >
                <Settings class="h-4 w-4 text-slate-400" />
                <span>{{ t('settings') }}</span>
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
  CalendarCheck,
  ShoppingBag,
  MessageSquareWarning,
  UserPlus,
  Package,
  BellRing,
  Star,
  Sparkles,
  MessageSquare,
  FileSpreadsheet,
  QrCode,
  Instagram,
  MessagesSquare,
  Bot,
  Settings,
  Menu,
  X,
  Globe,
  ChevronDown,
  LogOut,
  ShieldCheck,
} from 'lucide-vue-next'

const route = useRoute()
const { user, activeCompany, isSuperAdmin, hasChannel, hasModule, switchCompany, logout } = useAuth()
const { locale, toggleLocale, t } = useLocale()
const { request, extractErrorMessage } = useApi()
const toast = useToast()

const mobileMenuOpen = ref(false)
const profileMenuOpen = ref(false)
const pendingAppointmentsCount = useState<number>('pending_appointments_badge', () => 0)

const availableCompanies = computed(() => user.value?.available_companies || [])
const isStadiumCompany = computed(() => activeCompany.value?.industry_type === 'stadium')
const userInitial = computed(() => {
  const name = (user.value?.name || 'س').trim()
  return name.charAt(0).toUpperCase()
})

const navItems = computed(() => {
  const items: Array<{ to: string; label: string; icon: any; exact: boolean; badge?: number }> = [
    { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true },
    { to: '/company/settings', label: t('companyInfo'), icon: Building2, exact: false },
  ]

  if (hasModule('stadium_booking') || isStadiumCompany.value) {
    items.push({ to: '/company/stadiums', label: 'حجز الملاعب', icon: CalendarCheck, exact: false, badge: pendingAppointmentsCount.value })
  }
  if (hasModule('appointments') && !isStadiumCompany.value) {
    items.push({ to: '/company/appointments', label: t('appointments'), icon: CalendarCheck, exact: false, badge: pendingAppointmentsCount.value })
  }
  if (hasModule('entry_vouchers')) {
    items.push({ to: '/company/entry-vouchers', label: 'سندات الدخول', icon: CalendarCheck, exact: false })
  }
  if (hasModule('orders')) {
    items.push({ to: '/company/orders', label: t('orders'), icon: ShoppingBag, exact: false })
  }
  if (hasModule('complaints')) {
    items.push({ to: '/company/complaints', label: t('complaints'), icon: MessageSquareWarning, exact: false })
  }
  if (hasModule('leads')) {
    items.push({ to: '/company/leads', label: t('leads'), icon: UserPlus, exact: false })
  }
  if (hasModule('catalog')) {
    items.push({ to: '/company/catalog', label: t('catalog'), icon: Package, exact: false })
  }
  if (hasModule('reminders')) {
    items.push({ to: '/company/reminders', label: t('reminders'), icon: BellRing, exact: false })
  }
  if (hasModule('feedback')) {
    items.push({ to: '/company/feedback', label: t('feedback'), icon: Star, exact: false })
  }

  items.push({ to: '/company/conversations', label: t('conversations'), icon: MessageSquare, exact: false })
  items.push({ to: '/company/knowledge', label: t('knowledge'), icon: FileSpreadsheet, exact: false })

  if (hasChannel('whatsapp')) {
    items.push({ to: '/company/channels/whatsapp', label: t('whatsapp'), icon: QrCode, exact: false })
  }
  if (hasChannel('instagram')) {
    items.push({ to: '/company/channels/instagram', label: t('instagram'), icon: Instagram, exact: false })
  }
  if (hasChannel('messenger')) {
    items.push({ to: '/company/channels/messenger', label: t('messenger'), icon: MessagesSquare, exact: false })
  }

  items.push({ to: '/company/simulator', label: t('simulator'), icon: Bot, exact: false })
  items.push({ to: '/company/addons', label: t('addons'), icon: Sparkles, exact: false })

  return items
})

const isActiveRoute = (path: string, exact = false) => {
  if (exact) return route.path === path
  return route.path === path || route.path.startsWith(path + '/')
}

const refreshPendingBadge = async () => {
  if (hasModule('stadium_booking') || isStadiumCompany.value) {
    try {
      const res = await request<any>('/company/stadiums/bookings?status=pending')
      pendingAppointmentsCount.value = res?.counts?.pending ?? 0
    } catch {
      // ignore badge fetch errors
    }
    return
  }
  if (!hasModule('appointments')) {
    pendingAppointmentsCount.value = 0
    return
  }
  try {
    const res = await request<any>('/company/appointments?status=pending')
    pendingAppointmentsCount.value = res?.counts?.pending ?? 0
  } catch {
    // ignore badge fetch errors
  }
}

const onSwitchCompany = async (event: Event) => {
  const id = Number((event.target as HTMLSelectElement).value)
  if (!id) return
  try {
    const res = await switchCompany(id)
    toast.success(res.message)
    profileMenuOpen.value = false
    window.location.reload()
  } catch (err: any) {
    toast.error('تعذر التبديل', extractErrorMessage(err))
  }
}

watch(() => route.fullPath, () => {
  mobileMenuOpen.value = false
  profileMenuOpen.value = false
})

onMounted(() => {
  refreshPendingBadge()
})
</script>
