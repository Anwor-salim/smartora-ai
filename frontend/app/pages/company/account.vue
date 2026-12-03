<template>
  <div class="space-y-6">
    <!-- Header -->
    <div>
      <h1 class="text-2xl font-black tracking-tight text-[#181A1F]">إعدادات الحساب</h1>
      <p class="mt-1 text-sm font-medium text-slate-500">
        إدارة معلومات الاشتراك وتجديده، وتغيير كلمة المرور الخاصة بحسابك.
      </p>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
      <!-- Subscription Info & Renewal Card -->
      <section class="rounded-3xl border border-gray-100 bg-white p-6 shadow-xs">
        <div class="flex items-center justify-between gap-3 border-b border-gray-100 pb-4">
          <div>
            <h2 class="text-base font-black text-[#181A1F]">معلومات الاشتراك</h2>
            <p class="mt-0.5 text-xs font-medium text-slate-500">تفاصيل الباقة الحالية وحالة التفعيل</p>
          </div>
          <span
            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-extrabold"
            :class="isSubscriptionActive ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'"
          >
            <span class="h-2 w-2 rounded-full" :class="isSubscriptionActive ? 'bg-emerald-500' : 'bg-red-500'"></span>
            {{ isSubscriptionActive ? 'الاشتراك نشط' : 'الاشتراك منتهي' }}
          </span>
        </div>

        <div class="mt-5 grid gap-3 rounded-2xl border border-gray-100 bg-slate-50/70 p-4 text-xs">
          <div class="flex items-center justify-between">
            <span class="font-bold text-slate-500">اسم المنشأة</span>
            <span class="font-black text-[#181A1F]">{{ activeCompany?.name || '—' }}</span>
          </div>
          <div class="flex items-center justify-between">
            <span class="font-bold text-slate-500">حالة الحساب</span>
            <span class="font-black text-[#181A1F]">{{ activeCompany?.status || 'active' }}</span>
          </div>
          <div class="flex items-center justify-between">
            <span class="font-bold text-slate-500">تاريخ انتهاء الاشتراك</span>
            <span class="font-black text-[#181A1F]" dir="ltr">{{ formattedExpiry }}</span>
          </div>
        </div>

        <!-- Renewal Request Form -->
        <form class="mt-5 space-y-4 border-t border-gray-100 pt-5" @submit.prevent="submitRenewalRequest">
          <h3 class="text-xs font-black text-slate-700">طلب تجديد الاشتراك</h3>
          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1.5 block text-xs font-bold text-slate-600">مدة التجديد</label>
              <select
                v-model.number="renewForm.months"
                class="w-full rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-sm font-bold outline-none focus:border-emerald-500"
              >
                <option :value="1">شهر واحد</option>
                <option :value="3">3 أشهر</option>
                <option :value="6">6 أشهر</option>
                <option :value="12">سنة كاملة (12 شهر)</option>
              </select>
            </div>
            <div>
              <label class="mb-1.5 block text-xs font-bold text-slate-600">ملاحظات (اختياري)</label>
              <input
                v-model="renewForm.notes"
                type="text"
                placeholder="مثال: رقم الحوالة أو ملاحظة"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
          </div>

          <p v-if="renewSuccess" class="rounded-xl bg-emerald-50 px-3.5 py-2.5 text-xs font-bold text-emerald-700">
            {{ renewSuccess }}
          </p>
          <p v-if="renewError" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-xs font-bold text-red-600">
            {{ renewError }}
          </p>

          <button
            type="submit"
            :disabled="renewSubmitting"
            class="w-full rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
          >
            {{ renewSubmitting ? 'جاري إرسال الطلب...' : 'إرسال طلب تجديد الاشتراك' }}
          </button>
        </form>
      </section>

      <!-- Change Password Card -->
      <section class="rounded-3xl border border-gray-100 bg-white p-6 shadow-xs">
        <div class="border-b border-gray-100 pb-4">
          <h2 class="text-base font-black text-[#181A1F]">تغيير كلمة المرور</h2>
          <p class="mt-0.5 text-xs font-medium text-slate-500">
            أدخل بريد الحساب وكلمة المرور القديمة ثم كلمة المرور الجديدة لتحديثها بأمان.
          </p>
        </div>

        <form class="mt-5 space-y-4" @submit.prevent="submitPasswordChange">
          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">البريد الإلكتروني للحساب *</label>
            <input
              v-model="pwdForm.email"
              type="email"
              required
              dir="ltr"
              placeholder="name@company.com"
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm text-right outline-none focus:border-emerald-500"
            />
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">كلمة المرور القديمة *</label>
            <input
              v-model="pwdForm.current_password"
              type="password"
              required
              placeholder="••••••••"
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
            />
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">كلمة المرور الجديدة *</label>
              <input
                v-model="pwdForm.new_password"
                type="password"
                required
                minlength="6"
                placeholder="6 أحرف على الأقل"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
            <div>
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">تأكيد كلمة المرور الجديدة *</label>
              <input
                v-model="pwdForm.new_password_confirmation"
                type="password"
                required
                minlength="6"
                placeholder="أعد إدخال كلمة المرور"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
          </div>

          <p v-if="pwdSuccess" class="rounded-xl bg-emerald-50 px-3.5 py-2.5 text-xs font-bold text-emerald-700">
            {{ pwdSuccess }}
          </p>
          <p v-if="pwdError" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-xs font-bold text-red-600">
            {{ pwdError }}
          </p>

          <button
            type="submit"
            :disabled="pwdSubmitting"
            class="w-full rounded-xl bg-[#181A1F] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-slate-800 disabled:opacity-60"
          >
            {{ pwdSubmitting ? 'جاري التحديث...' : 'تغيير كلمة المرور' }}
          </button>
        </form>
      </section>
    </div>
  </div>
</template>

<script setup lang="ts">
definePageMeta({
  layout: 'company',
})

const { request } = useApi()
const { user, activeCompany } = useAuth()
const toast = useToast()

const isSubscriptionActive = computed(() => {
  const c = activeCompany.value as any
  if (!c) return false
  if (typeof c.is_active === 'boolean') return c.is_active
  if (!c.subscription_expires_at) return c.status === 'active'
  return new Date(c.subscription_expires_at).getTime() > Date.now()
})

const formattedExpiry = computed(() => {
  const raw = (activeCompany.value as any)?.subscription_expires_at
  if (!raw) return 'غير محدد'
  return String(raw).slice(0, 10)
})

const renewSubmitting = ref(false)
const renewSuccess = ref('')
const renewError = ref('')
const renewForm = reactive({
  months: 1,
  notes: '',
})

async function submitRenewalRequest() {
  renewError.value = ''
  renewSuccess.value = ''
  renewSubmitting.value = true
  try {
    const res = await request<any>('/company/account/renew-request', {
      method: 'POST',
      body: {
        months: renewForm.months,
        notes: renewForm.notes || undefined,
      },
    })
    renewSuccess.value = res?.message || 'تم إرسال طلب تجديد الاشتراك بنجاح.'
    renewForm.notes = ''
    toast.success('تم إرسال طلب التجديد')
  } catch (err: any) {
    renewError.value = err?.data?.message || 'تعذر إرسال طلب التجديد.'
  } finally {
    renewSubmitting.value = false
  }
}

const pwdSubmitting = ref(false)
const pwdSuccess = ref('')
const pwdError = ref('')
const pwdForm = reactive({
  email: (user.value as any)?.email || '',
  current_password: '',
  new_password: '',
  new_password_confirmation: '',
})

async function submitPasswordChange() {
  pwdError.value = ''
  pwdSuccess.value = ''
  if (pwdForm.new_password !== pwdForm.new_password_confirmation) {
    pwdError.value = 'كلمة المرور الجديدة وتأكيدها غير متطابقتين.'
    return
  }
  pwdSubmitting.value = true
  try {
    const res = await request<any>('/company/account/change-password', {
      method: 'POST',
      body: {
        email: pwdForm.email,
        current_password: pwdForm.current_password,
        new_password: pwdForm.new_password,
        new_password_confirmation: pwdForm.new_password_confirmation,
      },
    })
    pwdSuccess.value = res?.message || 'تم تغيير كلمة المرور بنجاح.'
    pwdForm.current_password = ''
    pwdForm.new_password = ''
    pwdForm.new_password_confirmation = ''
    toast.success('تم تغيير كلمة المرور بنجاح')
  } catch (err: any) {
    pwdError.value = err?.data?.message || 'تعذر تغيير كلمة المرور، يرجى التحقق من البيانات.'
  } finally {
    pwdSubmitting.value = false
  }
}
</script>
