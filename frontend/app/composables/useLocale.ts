export const useLocale = () => {
  const locale = useState<'ar' | 'en'>('app_locale', () => 'ar')

  const applyHtmlAttrs = (lang: 'ar' | 'en') => {
    if (process.client && typeof document !== 'undefined') {
      document.documentElement.lang = lang
      document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr'
    }
  }

  const initLocale = () => {
    if (process.client) {
      const saved = localStorage.getItem('smartora_locale')
      if (saved === 'en' || saved === 'ar') {
        locale.value = saved
      }
      applyHtmlAttrs(locale.value)
    }
  }

  const toggleLocale = () => {
    const next: 'ar' | 'en' = locale.value === 'ar' ? 'en' : 'ar'
    locale.value = next
    if (process.client) {
      localStorage.setItem('smartora_locale', next)
    }
    applyHtmlAttrs(next)
  }

  const dict: Record<string, { ar: string; en: string }> = {
    dashboard: { ar: 'لوحة التحكم', en: 'Dashboard' },
    companyInfo: { ar: 'معلومات المنشأة', en: 'Company Info' },
    appointments: { ar: 'الحجوزات والمواعيد', en: 'Appointments' },
    conversations: { ar: 'محادثات العملاء', en: 'Conversations' },
    knowledge: { ar: 'قاعدة المعرفة', en: 'Knowledge Base' },
    bookingSettings: { ar: 'إعدادات الحجز و Sheets', en: 'Booking & Sheets' },
    whatsapp: { ar: 'ربط الواتساب', en: 'WhatsApp' },
    instagram: { ar: 'ربط انستقرام', en: 'Instagram' },
    messenger: { ar: 'ربط ماسنجر فيسبوك', en: 'Messenger' },
    simulator: { ar: 'محاكي البوت', en: 'Bot Simulator' },
    orders: { ar: 'إدارة الطلبات', en: 'Orders' },
    complaints: { ar: 'الشكاوى والتذاكر', en: 'Complaints & Tickets' },
    leads: { ar: 'العملاء المحتملون', en: 'Leads' },
    catalog: { ar: 'كتالوج المنتجات والأسعار', en: 'Catalog & Prices' },
    reminders: { ar: 'التذكيرات التلقائية', en: 'Auto Reminders' },
    feedback: { ar: 'تقييم رضا العملاء', en: 'Customer Feedback' },
    voiceNotes: { ar: 'الرسائل الصوتية', en: 'Voice Notes' },
    socialPublishing: { ar: 'النشر عبر Buffer', en: 'Buffer Publishing' },
    addons: { ar: 'الإضافات والمميزات', en: 'Add-ons & Features' },
    featureRequests: { ar: 'طلبات المميزات', en: 'Feature Requests' },
    featuresCatalog: { ar: 'دليل المميزات', en: 'Features Catalog' },
    settings: { ar: 'الإعدادات', en: 'Settings' },
    adminDashboard: { ar: 'لوحة السوبر أدمن', en: 'Super Admin' },
    companies: { ar: 'إدارة المنشآت', en: 'Companies' },
    globalConversations: { ar: 'سجل المحادثات', en: 'All Conversations' },
    users: { ar: 'المستخدمون والمدراء', en: 'Users & Admins' },
    notifications: { ar: 'التنبيهات الفورية', en: 'Notifications' },
    systemLogs: { ar: 'سجل الأخطاء (Logs)', en: 'System Logs' },
    systemHealth: { ar: 'صحة النظام', en: 'System Health' },
    globalSimulator: { ar: 'محاكي البوت العام', en: 'Global Simulator' },
    companyPortal: { ar: 'بوابة المنشآت', en: 'Company Portal' },
    logout: { ar: 'تسجيل الخروج', en: 'Sign Out' },
    switchLangLabel: { ar: 'English', en: 'العربية' },
  }

  const t = (key: string) => dict[key]?.[locale.value] ?? key

  return {
    locale,
    initLocale,
    toggleLocale,
    t,
  }
}
