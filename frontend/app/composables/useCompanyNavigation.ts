import {
  Activity,
  BellRing,
  Bot,
  CalendarCheck,
  CalendarClock,
  FileText,
  Instagram,
  LayoutDashboard,
  MessageCircle,
  MessageSquare,
  MessageSquareWarning,
  Package,
  QrCode,
  Receipt,
  Settings,
  ShoppingBag,
  Sparkles,
  Star,
  Users,
} from 'lucide-vue-next'

export interface CompanyNavItem {
  to: string
  label: string
  icon: any
  exact?: boolean
  badge?: () => number
  module?: string
  channel?: string
  permissionKey?: string
}

export interface CompanyNavGroup {
  title: string
  items: CompanyNavItem[]
}

export const useCompanyNavigation = (pendingAppointmentsCount: Ref<number>) => {
  const { user, hasModule, hasChannel } = useAuth()
  const { t } = useLocale()

  const canAccess = (item: CompanyNavItem): boolean => {
    if (item.module && !hasModule(item.module)) {
      return false
    }
    if (item.channel && !hasChannel(item.channel)) {
      return false
    }

    const u = user.value as any
    if (u && u.role !== 'super_admin' && u.staff_permissions && Object.keys(u.staff_permissions).length > 0) {
      if (item.permissionKey) {
        return !!u.staff_permissions?.[item.permissionKey]?.view
      }
    }

    return true
  }

  const rawNavigationGroups = computed<CompanyNavGroup[]>(() => [
    {
      title: 'الرئيسية',
      items: [
        { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true, permissionKey: 'dashboard' },
        { to: '/company/settings', label: 'معلومات المنشأة', icon: Settings, exact: true, permissionKey: 'settings' },
      ],
    },
    {
      title: 'العمليات والحجوزات',
      items: [
        { to: '/company/stadiums', label: 'إدارة الملاعب', icon: CalendarClock, exact: false, module: 'stadium_booking', permissionKey: 'appointments' },
        { to: '/company/appointments', label: t('appointments'), icon: CalendarCheck, exact: false, module: 'appointments', badge: () => pendingAppointmentsCount.value, permissionKey: 'appointments' },
        { to: '/company/entry-vouchers', label: 'سندات الدخول', icon: Receipt, exact: false, module: 'entry_vouchers', permissionKey: 'appointments' },
        { to: '/company/orders', label: t('orders'), icon: ShoppingBag, exact: false, module: 'orders', permissionKey: 'orders' },
        { to: '/company/complaints', label: t('complaints'), icon: MessageSquareWarning, exact: false, module: 'complaints', permissionKey: 'complaints' },
        { to: '/company/leads', label: t('leads'), icon: Users, exact: false, module: 'leads', permissionKey: 'leads' },
        { to: '/company/catalog', label: t('catalog'), icon: Package, exact: false, module: 'catalog', permissionKey: 'catalog' },
      ],
    },
    {
      title: 'التفاعل والأتمتة',
      items: [
        { to: '/company/conversations', label: t('conversations'), icon: MessageSquare, exact: false, permissionKey: 'conversations' },
        { to: '/company/knowledge', label: t('knowledge'), icon: FileText, exact: false, permissionKey: 'knowledge' },
        { to: '/company/reminders', label: t('reminders'), icon: BellRing, exact: false, module: 'reminders', permissionKey: 'reminders' },
        { to: '/company/feedback', label: t('feedback'), icon: Star, exact: false, module: 'feedback', permissionKey: 'feedback' },
      ],
    },
    {
      title: 'قنوات التواصل والربط',
      items: [
        { to: '/company/channels/whatsapp', label: 'ربط الواتساب', icon: QrCode, exact: false, channel: 'whatsapp', permissionKey: 'channels' },
        { to: '/company/channels/instagram', label: 'ربط إنستقرام', icon: Instagram, exact: false, channel: 'instagram', permissionKey: 'channels' },
        { to: '/company/channels/messenger', label: 'ربط ماسنجر فيسبوك', icon: MessageCircle, exact: false, channel: 'messenger', permissionKey: 'channels' },
        { to: '/company/simulator', label: t('simulator'), icon: Bot, exact: false, permissionKey: 'conversations' },
        { to: '/company/addons', label: 'الإضافات والمميزات', icon: Sparkles, exact: false, permissionKey: 'account' },
      ],
    },
  ])

  const navigationGroups = computed(() =>
    rawNavigationGroups.value
      .map((group) => ({
        ...group,
        items: group.items.filter((item) => canAccess(item)),
      }))
      .filter((group) => group.items.length > 0)
  )

  return {
    navigationGroups,
    canAccess,
  }
}
