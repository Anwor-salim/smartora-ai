import {
  BellRing,
  Bot,
  Building2,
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
  Send,
  Settings,
  Share2,
  ShoppingBag,
  Sparkles,
  Star,
  Stethoscope,
  Users,
  Wallet,
} from 'lucide-vue-next'

export interface CompanyNavItem {
  to: string
  label?: string
  title?: string
  defaultTitle?: string
  icon: any
  exact?: boolean
  badge?: () => number
  module?: string
  modules?: string[]
  channel?: string
  permissionKey?: string
  permissionKeys?: string[]
  alwaysVisibleInPackage?: boolean
}

export interface CompanyNavGroup {
  title: string
  defaultTitle?: string
  icon?: any
  items: CompanyNavItem[]
}

export const useCompanyNavigation = (pendingAppointmentsCount: Ref<number>) => {
  const { user, activeCompany, hasModule, hasChannel } = useAuth()
  const { t } = useLocale()

  const activeIndustry = computed(() => (activeCompany.value?.industry_type || 'custom').toLowerCase())

  const isStadium = computed(() => activeIndustry.value === 'stadium')
  const isDental = computed(() => activeIndustry.value === 'dental')
  const isClinic = computed(() => ['clinic', 'hospital', 'medical'].includes(activeIndustry.value))
  const isStore = computed(() => ['store', 'restaurant'].includes(activeIndustry.value))
  const isHotel = computed(() => activeIndustry.value === 'hotel')
  const isRealEstate = computed(() => activeIndustry.value === 'real_estate')
  const isAcademy = computed(() => activeIndustry.value === 'academy')

  const activePackageLabel = computed(() => {
    if (isStadium.value) return 'باقة الملاعب'
    if (isDental.value) return 'باقة عيادات الأسنان'
    if (isClinic.value) return 'باقة العيادات'
    if (isStore.value) return activeIndustry.value === 'restaurant' ? 'باقة المطاعم' : 'باقة المتاجر'
    if (isHotel.value) return 'باقة الفنادق'
    if (isRealEstate.value) return 'باقة العقارات'
    if (isAcademy.value) return 'باقة الأكاديميات'
    if (activeIndustry.value === 'services') return 'باقة الخدمات'
    return 'باقة مخصصة'
  })

  const canAccess = (item: CompanyNavItem): boolean => {
    if (!item.alwaysVisibleInPackage) {
      if (item.module && !hasModule(item.module)) {
        return false
      }
      if (Array.isArray(item.modules) && item.modules.length > 0) {
        const hasAny = item.modules.some(m => hasModule(m))
        if (!hasAny) return false
      }
    }

    if (item.channel && !hasChannel(item.channel)) {
      return false
    }

    const u = user.value as any
    if (u && u.role !== 'super_admin' && u.staff_permissions && Object.keys(u.staff_permissions).length > 0) {
      if (item.permissionKey && !u.staff_permissions?.[item.permissionKey]?.view) {
        return false
      }
      if (Array.isArray(item.permissionKeys) && item.permissionKeys.length > 0) {
        const hasPerm = item.permissionKeys.some(k => !!u.staff_permissions?.[k]?.view)
        if (!hasPerm) return false
      }
    }

    return true
  }

  const getTitle = (entry: { label?: string; title?: string; defaultTitle?: string }): string => {
    return entry.label || entry.defaultTitle || entry.title || ''
  }

  const commonInteractionItems = (knowledgeLabel: string): CompanyNavItem[] => [
    { to: '/company/conversations', label: t('conversations'), icon: MessageSquare, exact: false, permissionKey: 'conversations' },
    { to: '/company/knowledge', label: knowledgeLabel, icon: FileText, exact: false, permissionKey: 'knowledge' },
    { to: '/company/reminders', label: t('reminders'), icon: BellRing, exact: false, module: 'reminders', permissionKey: 'reminders' },
    { to: '/company/feedback', label: t('feedback'), icon: Star, exact: false, module: 'feedback', permissionKey: 'feedback' },
    { to: '/company/simulator', label: t('simulator'), icon: Bot, exact: false, permissionKey: 'conversations' },
  ]

  const commonChannelsGroup = (): CompanyNavGroup => ({
    title: 'قنوات التواصل والباقة',
    icon: Share2,
    items: [
      { to: '/company/channels/whatsapp', label: 'ربط الواتساب', icon: QrCode, exact: false, channel: 'whatsapp', permissionKey: 'channels' },
      { to: '/company/channels/instagram', label: 'ربط إنستقرام', icon: Instagram, exact: false, channel: 'instagram', permissionKey: 'channels' },
      { to: '/company/channels/messenger', label: 'ربط ماسنجر فيسبوك', icon: MessageCircle, exact: false, channel: 'messenger', permissionKey: 'channels' },
      ...(!isStore.value
        ? [{ to: '/company/social-publishing', label: t('socialPublishing'), icon: Send, exact: false, module: 'social_publishing' }]
        : []),
      { to: '/company/addons', label: 'الإضافات والمميزات', icon: Sparkles, exact: false, permissionKey: 'account' },
    ],
  })

  // ══════════════════════════════════════════════
  // تبويبات باقة الملاعب (Stadium Navigation)
  // ══════════════════════════════════════════════
  const stadiumNavigationGroups = computed<CompanyNavGroup[]>(() => [
    {
      title: 'الرئيسية',
      icon: LayoutDashboard,
      items: [
        { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true, permissionKey: 'dashboard' },
        { to: '/company/settings', label: 'معلومات الملاعب', icon: Settings, exact: true, permissionKey: 'settings' },
      ],
    },
    {
      title: 'إدارة الملاعب والحجوزات',
      icon: CalendarClock,
      items: [
        {
          to: '/company/stadiums',
          label: 'حجز الملاعب والجدول الحي',
          icon: CalendarClock,
          exact: false,
          alwaysVisibleInPackage: true,
          badge: () => pendingAppointmentsCount.value,
          permissionKey: 'appointments',
        },
        { to: '/company/complaints', label: 'الشكاوى والتذاكر', icon: MessageSquareWarning, exact: false, module: 'complaints', permissionKey: 'complaints' },
        { to: '/company/leads', label: 'الاستفسارات والعملاء', icon: Users, exact: false, module: 'leads', permissionKey: 'leads' },
      ],
    },
    {
      title: 'التفاعل والذكاء الاصطناعي',
      icon: MessageSquare,
      items: commonInteractionItems('ملفات المعرفة'),
    },
    commonChannelsGroup(),
  ])

  // ══════════════════════════════════════════════
  // تبويبات باقة العيادات (Clinic Navigation)
  // ══════════════════════════════════════════════
  const clinicNavigationGroups = computed<CompanyNavGroup[]>(() => [
    {
      title: 'الرئيسية',
      icon: LayoutDashboard,
      items: [
        { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true, permissionKey: 'dashboard' },
        { to: '/company/settings', label: 'معلومات العيادة', icon: Settings, exact: true, permissionKey: 'settings' },
      ],
    },
    {
      title: 'العيادة والمواعيد',
      icon: Stethoscope,
      items: [
        {
          to: '/company/appointments',
          label: t('appointments'),
          icon: CalendarCheck,
          exact: false,
          module: 'appointments',
          badge: () => pendingAppointmentsCount.value,
          permissionKey: 'appointments',
        },
        { to: '/company/entry-vouchers', label: 'سندات الدخول', icon: Receipt, exact: false, module: 'entry_vouchers', permissionKey: 'appointments' },
        { to: '/company/cashbox', label: 'الصندوق', icon: Wallet, exact: false, module: 'cashbox', permissionKey: 'cashbox' },
        { to: '/company/complaints', label: t('complaints'), icon: MessageSquareWarning, exact: false, module: 'complaints', permissionKey: 'complaints' },
        { to: '/company/leads', label: 'الاستفسارات والعملاء', icon: Users, exact: false, module: 'leads', permissionKey: 'leads' },
      ],
    },
    {
      title: 'الأطباء والمعرفة والأتمتة',
      icon: Stethoscope,
      items: commonInteractionItems('الأطباء وقاعدة المعرفة'),
    },
    commonChannelsGroup(),
  ])

  // ══════════════════════════════════════════════
  // تبويبات باقة المتاجر والمطاعم (Store Navigation)
  // ══════════════════════════════════════════════
  const storeNavigationGroups = computed<CompanyNavGroup[]>(() => [
    {
      title: 'الرئيسية',
      icon: LayoutDashboard,
      items: [
        { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true, permissionKey: 'dashboard' },
        { to: '/company/settings', label: 'معلومات المتجر', icon: Settings, exact: true, permissionKey: 'settings' },
      ],
    },
    {
      title: 'المبيعات والطلبات',
      icon: ShoppingBag,
      items: [
        { to: '/company/orders', label: t('orders'), icon: ShoppingBag, exact: false, module: 'orders', permissionKey: 'orders' },
        { to: '/company/catalog', label: t('catalog'), icon: Package, exact: false, module: 'catalog', permissionKey: 'catalog' },
        {
          to: '/company/social-publishing',
          label: t('socialPublishing'),
          icon: Send,
          exact: false,
          alwaysVisibleInPackage: true,
        },
        { to: '/company/complaints', label: t('complaints'), icon: MessageSquareWarning, exact: false, module: 'complaints', permissionKey: 'complaints' },
        { to: '/company/leads', label: t('leads'), icon: Users, exact: false, module: 'leads', permissionKey: 'leads' },
      ],
    },
    {
      title: 'التفاعل والذكاء الاصطناعي',
      icon: MessageSquare,
      items: commonInteractionItems('قاعدة المعرفة والأسعار'),
    },
    commonChannelsGroup(),
  ])

  // ══════════════════════════════════════════════
  // تبويبات باقة الفنادق والمنتجعات (Hotel Navigation)
  // ══════════════════════════════════════════════
  const hotelNavigationGroups = computed<CompanyNavGroup[]>(() => [
    {
      title: 'الرئيسية',
      icon: LayoutDashboard,
      items: [
        { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true, permissionKey: 'dashboard' },
        { to: '/company/settings', label: 'معلومات الفندق', icon: Settings, exact: true, permissionKey: 'settings' },
      ],
    },
    {
      title: 'الحجوزات والنزلاء',
      icon: Building2,
      items: [
        {
          to: '/company/appointments',
          label: t('appointments'),
          icon: CalendarCheck,
          exact: false,
          module: 'appointments',
          badge: () => pendingAppointmentsCount.value,
          permissionKey: 'appointments',
        },
        { to: '/company/catalog', label: 'كتالوج الغرف والأجنحة', icon: Package, exact: false, module: 'catalog', permissionKey: 'catalog' },
        { to: '/company/complaints', label: t('complaints'), icon: MessageSquareWarning, exact: false, module: 'complaints', permissionKey: 'complaints' },
        { to: '/company/leads', label: 'الاستفسارات والحجوزات الخاصة', icon: Users, exact: false, module: 'leads', permissionKey: 'leads' },
      ],
    },
    {
      title: 'التفاعل والأتمتة',
      icon: MessageSquare,
      items: commonInteractionItems(t('knowledge')),
    },
    commonChannelsGroup(),
  ])

  // ══════════════════════════════════════════════
  // تبويبات باقة العقارات والمقاولات (Real Estate Navigation)
  // ══════════════════════════════════════════════
  const realEstateNavigationGroups = computed<CompanyNavGroup[]>(() => [
    {
      title: 'الرئيسية',
      icon: LayoutDashboard,
      items: [
        { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true, permissionKey: 'dashboard' },
        { to: '/company/settings', label: 'معلومات الشركة', icon: Settings, exact: true, permissionKey: 'settings' },
      ],
    },
    {
      title: 'المبيعات والمعاينات',
      icon: Building2,
      items: [
        { to: '/company/leads', label: t('leads'), icon: Users, exact: false, module: 'leads', permissionKey: 'leads' },
        {
          to: '/company/appointments',
          label: 'مواعيد المعاينة',
          icon: CalendarCheck,
          exact: false,
          module: 'appointments',
          badge: () => pendingAppointmentsCount.value,
          permissionKey: 'appointments',
        },
        { to: '/company/catalog', label: 'كتالوج العقارات', icon: Package, exact: false, module: 'catalog', permissionKey: 'catalog' },
        { to: '/company/complaints', label: t('complaints'), icon: MessageSquareWarning, exact: false, module: 'complaints', permissionKey: 'complaints' },
      ],
    },
    {
      title: 'التفاعل والأتمتة',
      icon: MessageSquare,
      items: commonInteractionItems(t('knowledge')),
    },
    commonChannelsGroup(),
  ])

  // ══════════════════════════════════════════════
  // تبويبات باقة الأكاديميات والمعاهد (Academy Navigation)
  // ══════════════════════════════════════════════
  const academyNavigationGroups = computed<CompanyNavGroup[]>(() => [
    {
      title: 'الرئيسية',
      icon: LayoutDashboard,
      items: [
        { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true, permissionKey: 'dashboard' },
        { to: '/company/settings', label: 'معلومات الأكاديمية', icon: Settings, exact: true, permissionKey: 'settings' },
      ],
    },
    {
      title: 'التسجيل والدورات',
      icon: Package,
      items: [
        { to: '/company/leads', label: 'الطلاب المهتمون', icon: Users, exact: false, module: 'leads', permissionKey: 'leads' },
        { to: '/company/orders', label: 'طلبات التسجيل', icon: ShoppingBag, exact: false, module: 'orders', permissionKey: 'orders' },
        { to: '/company/catalog', label: 'كتالوج الدورات', icon: Package, exact: false, module: 'catalog', permissionKey: 'catalog' },
        {
          to: '/company/appointments',
          label: t('appointments'),
          icon: CalendarCheck,
          exact: false,
          module: 'appointments',
          badge: () => pendingAppointmentsCount.value,
          permissionKey: 'appointments',
        },
        { to: '/company/complaints', label: t('complaints'), icon: MessageSquareWarning, exact: false, module: 'complaints', permissionKey: 'complaints' },
      ],
    },
    {
      title: 'التفاعل والأتمتة',
      icon: MessageSquare,
      items: commonInteractionItems(t('knowledge')),
    },
    commonChannelsGroup(),
  ])

  // ══════════════════════════════════════════════
  // التبويبات الافتراضية (خدمات ومجال مخصص)
  // ══════════════════════════════════════════════
  const defaultNavigationGroups = computed<CompanyNavGroup[]>(() => [
    {
      title: 'الرئيسية',
      icon: LayoutDashboard,
      items: [
        { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true, permissionKey: 'dashboard' },
        { to: '/company/settings', label: 'معلومات المنشأة', icon: Settings, exact: true, permissionKey: 'settings' },
      ],
    },
    {
      title: 'العمليات والحجوزات',
      icon: CalendarCheck,
      items: [
        {
          to: '/company/appointments',
          label: t('appointments'),
          icon: CalendarCheck,
          exact: false,
          module: 'appointments',
          badge: () => pendingAppointmentsCount.value,
          permissionKey: 'appointments',
        },
        { to: '/company/orders', label: t('orders'), icon: ShoppingBag, exact: false, module: 'orders', permissionKey: 'orders' },
        { to: '/company/complaints', label: t('complaints'), icon: MessageSquareWarning, exact: false, module: 'complaints', permissionKey: 'complaints' },
        { to: '/company/leads', label: t('leads'), icon: Users, exact: false, module: 'leads', permissionKey: 'leads' },
        { to: '/company/catalog', label: t('catalog'), icon: Package, exact: false, module: 'catalog', permissionKey: 'catalog' },
      ],
    },
    {
      title: 'التفاعل والأتمتة',
      icon: MessageSquare,
      items: commonInteractionItems(t('knowledge')),
    },
    commonChannelsGroup(),
  ])

  // ══════════════════════════════════════════════
  // تبويبات باقة عيادات الأسنان (Dental Clinic Navigation)
  // ══════════════════════════════════════════════
  const dentalNavigationGroups = computed<CompanyNavGroup[]>(() => [
    {
      title: 'الرئيسية',
      icon: LayoutDashboard,
      items: [
        { to: '/company', label: t('dashboard'), icon: LayoutDashboard, exact: true, permissionKey: 'dashboard' },
        { to: '/company/settings', label: 'معلومات عيادة الأسنان', icon: Settings, exact: true, permissionKey: 'settings' },
      ],
    },
    {
      title: 'العيادة وملفات المراجعين',
      icon: Stethoscope,
      items: [
        {
          to: '/company/appointments',
          label: t('appointments'),
          icon: CalendarCheck,
          exact: false,
          module: 'appointments',
          badge: () => pendingAppointmentsCount.value,
          permissionKey: 'appointments',
        },
        {
          to: '/company/patients',
          label: 'ملفات المراجعين والجلسات',
          icon: Users,
          exact: false,
          alwaysVisibleInPackage: true,
          permissionKey: 'appointments',
        },
        { to: '/company/entry-vouchers', label: 'سندات الدخول', icon: Receipt, exact: false, module: 'entry_vouchers', permissionKey: 'appointments' },
        { to: '/company/complaints', label: t('complaints'), icon: MessageSquareWarning, exact: false, module: 'complaints', permissionKey: 'complaints' },
        { to: '/company/leads', label: 'الاستفسارات والعملاء', icon: Users, exact: false, module: 'leads', permissionKey: 'leads' },
      ],
    },
    {
      title: 'الأطباء والمعرفة والأتمتة',
      icon: Stethoscope,
      items: commonInteractionItems('الأطباء وقاعدة المعرفة'),
    },
    commonChannelsGroup(),
  ])

  const navigationGroups = computed(() => {
    const activeGroups = isStadium.value
      ? stadiumNavigationGroups.value
      : isDental.value
        ? dentalNavigationGroups.value
        : isClinic.value
          ? clinicNavigationGroups.value
          : isStore.value
            ? storeNavigationGroups.value
            : isHotel.value
              ? hotelNavigationGroups.value
              : isRealEstate.value
                ? realEstateNavigationGroups.value
                : isAcademy.value
                  ? academyNavigationGroups.value
                  : defaultNavigationGroups.value

    return activeGroups
      .map(group => ({
        ...group,
        items: group.items.filter(item => canAccess(item)),
      }))
      .filter(group => group.items.length > 0)
  })

  return {
    isStadium,
    isDental,
    isClinic,
    isStore,
    isHotel,
    isRealEstate,
    isAcademy,
    activeIndustry,
    activePackageLabel,
    navigationGroups,
    stadiumNavigationGroups,
    dentalNavigationGroups,
    clinicNavigationGroups,
    storeNavigationGroups,
    hotelNavigationGroups,
    realEstateNavigationGroups,
    academyNavigationGroups,
    defaultNavigationGroups,
    canAccess,
    getTitle,
  }
}
