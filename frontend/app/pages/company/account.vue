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

    <!-- Team Users & Granular Permissions Section -->
    <section class="rounded-3xl border border-gray-100 bg-white p-6 shadow-xs">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-4">
        <div>
          <h2 class="text-base font-black text-[#181A1F]">إدارة مستخدمي النظام والصلاحيات</h2>
          <p class="mt-0.5 text-xs font-medium text-slate-500">
            أضف مستخدمين آخرين للمنشأة وحدد صلاحياتهم على كل ميزة متاحة في باقتك.
          </p>
        </div>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669]"
          @click="openNewUserForm"
        >
          <span>+ إضافة مستخدم جديد</span>
        </button>
      </div>

      <!-- Existing Users List -->
      <div v-if="teamLoading" class="py-8 text-center text-xs font-bold text-slate-500">
        جاري تحميل قائمة المستخدمين...
      </div>
      <div v-else-if="teamUsers.length" class="mt-4 overflow-x-auto">
        <table class="w-full text-right text-xs">
          <thead>
            <tr class="border-b border-gray-100 text-[11px] font-extrabold text-slate-500">
              <th class="py-2.5 px-3">الاسم</th>
              <th class="py-2.5 px-3">البريد الإلكتروني</th>
              <th class="py-2.5 px-3">الحالة</th>
              <th class="py-2.5 px-3 text-left">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="u in teamUsers" :key="u.id" class="hover:bg-slate-50/60">
              <td class="py-3 px-3 font-black text-[#181A1F]">{{ u.name }}</td>
              <td class="py-3 px-3 font-medium text-slate-600" dir="ltr">{{ u.email }}</td>
              <td class="py-3 px-3">
                <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                  {{ u.status === 'active' ? 'نشط' : u.status }}
                </span>
              </td>
              <td class="py-3 px-3 text-left">
                <div class="inline-flex items-center gap-2">
                  <button
                    type="button"
                    class="rounded-lg border border-gray-200 px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100"
                    @click="editUserPermissions(u)"
                  >
                    تعديل الصلاحيات
                  </button>
                  <button
                    v-if="u.id !== (user as any)?.id"
                    type="button"
                    class="rounded-lg border border-red-200 px-2.5 py-1 text-[11px] font-bold text-red-600 hover:bg-red-50"
                    @click="removeTeamUser(u)"
                  >
                    حذف
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Add / Edit User & Permission Matrix -->
      <form
        v-if="showUserEditor"
        class="mt-6 space-y-5 rounded-2xl border border-gray-200 bg-slate-50/50 p-5"
        @submit.prevent="saveTeamUser"
      >
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h3 class="text-sm font-black text-[#181A1F]">
            {{ editingUserId ? `تعديل صلاحيات: ${userForm.name}` : 'إضافة مستخدم جديد وتحديد صلاحياته' }}
          </h3>
          <div class="rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2 text-[11px] font-bold text-sky-800">
            اختر الصلاحيات المسموح بها لهذا المستخدم، ويمكنك تعديلها لاحقاً.
          </div>
        </div>

        <div v-if="!editingUserId" class="grid gap-3 sm:grid-cols-3">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الاسم الكامل *</label>
            <input
              v-model="userForm.name"
              type="text"
              required
              placeholder="مثال: سارة أحمد"
              class="w-full rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-sm outline-none focus:border-emerald-500"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">البريد الإلكتروني *</label>
            <input
              v-model="userForm.email"
              type="email"
              required
              dir="ltr"
              placeholder="staff@company.com"
              class="w-full rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-sm text-right outline-none focus:border-emerald-500"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">كلمة المرور *</label>
            <input
              v-model="userForm.password"
              type="password"
              required
              minlength="6"
              placeholder="6 أحرف على الأقل"
              class="w-full rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-sm outline-none focus:border-emerald-500"
            />
          </div>
        </div>

        <!-- Permission Matrix Table -->
        <div class="overflow-x-auto rounded-2xl border border-gray-200 bg-white">
          <table class="w-full text-right text-xs">
            <thead>
              <tr class="border-b border-gray-200 bg-slate-50 text-xs font-black text-slate-700">
                <th class="py-3 px-4">الوحدة / القسم</th>
                <th class="py-3 px-3 text-center">عرض</th>
                <th class="py-3 px-3 text-center">+ إضافة</th>
                <th class="py-3 px-3 text-center">تعديل</th>
                <th class="py-3 px-3 text-center">حذف</th>
                <th class="py-3 px-3 text-center">
                  <label class="inline-flex cursor-pointer items-center gap-1.5">
                    <input
                      type="checkbox"
                      :checked="allPermissionsSelected"
                      class="h-4 w-4 rounded border-gray-300 accent-[#10B981]"
                      @change="toggleAllPermissions(($event.target as HTMLInputElement).checked)"
                    />
                    <span>تحديد الكل</span>
                  </label>
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="mod in availableModules" :key="mod.key" class="hover:bg-slate-50/70">
                <td class="py-3 px-4 font-extrabold text-[#181A1F]">{{ mod.label }}</td>
                <td v-for="act in permissionActions" :key="act" class="py-3 px-3 text-center">
                  <input
                    v-model="userForm.permissions[mod.key][act]"
                    type="checkbox"
                    class="h-4 w-4 cursor-pointer rounded border-gray-300 accent-[#10B981]"
                  />
                </td>
                <td class="py-3 px-3 text-center">
                  <input
                    type="checkbox"
                    :checked="isRowAllSelected(mod.key)"
                    class="h-4 w-4 cursor-pointer rounded border-gray-300 accent-[#10B981]"
                    @change="toggleRowPermissions(mod.key, ($event.target as HTMLInputElement).checked)"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <label
          v-if="userForm.permissions.appointments"
          class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs font-bold text-[#181A1F]"
        >
          <input
            v-model="userForm.permissions.appointments.book_reserved_slots"
            type="checkbox"
            class="h-4 w-4 rounded border-gray-300 accent-[#10B981]"
          />
          <span>السماح بالتسجيل في الأدوار المحجوزة الأولى (قبل رقم بدء الدور المحدد للعامة)</span>
        </label>

        <p v-if="teamError" class="rounded-xl bg-red-50 px-3.5 py-2 text-xs font-bold text-red-600">
          {{ teamError }}
        </p>

        <div class="flex items-center justify-end gap-2">
          <button
            type="button"
            class="rounded-xl border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="showUserEditor = false"
          >
            إلغاء
          </button>
          <button
            type="submit"
            :disabled="teamSubmitting"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
          >
            {{ teamSubmitting ? 'جاري الحفظ...' : (editingUserId ? 'حفظ الصلاحيات' : 'إضافة المستخدم') }}
          </button>
        </div>
      </form>
    </section>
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

// Team Users & Granular Permissions
type PermAction = 'view' | 'create' | 'edit' | 'delete'
const permissionActions: PermAction[] = ['view', 'create', 'edit', 'delete']

const teamLoading = ref(false)
const teamSubmitting = ref(false)
const teamError = ref('')
const teamUsers = ref<any[]>([])
const availableModules = ref<Array<{ key: string; label: string; icon?: string }>>([])
const showUserEditor = ref(false)
const editingUserId = ref<number | null>(null)

const userForm = reactive({
  name: '',
  email: '',
  password: '',
  permissions: {} as Record<string, Record<PermAction, boolean>>,
})

function buildEmptyPermissions(source?: Record<string, any>) {
  const map: Record<string, Record<string, boolean>> = {}
  for (const mod of availableModules.value) {
    const src = source?.[mod.key] || {}
    map[mod.key] = {
      view: !!src.view,
      create: !!src.create,
      edit: !!src.edit,
      delete: !!src.delete,
      ...(mod.key === 'appointments' ? { book_reserved_slots: !!src.book_reserved_slots } : {}),
    }
  }
  return map
}

const allPermissionsSelected = computed(() => {
  if (!availableModules.value.length) return false
  return availableModules.value.every((m) => isRowAllSelected(m.key))
})

function isRowAllSelected(moduleKey: string): boolean {
  const row = userForm.permissions[moduleKey]
  if (!row) return false
  return permissionActions.every((act) => !!row[act])
}

function toggleRowPermissions(moduleKey: string, checked: boolean) {
  if (!userForm.permissions[moduleKey]) return
  for (const act of permissionActions) {
    userForm.permissions[moduleKey][act] = checked
  }
}

function toggleAllPermissions(checked: boolean) {
  for (const mod of availableModules.value) {
    toggleRowPermissions(mod.key, checked)
  }
}

async function loadTeamUsers() {
  teamLoading.value = true
  try {
    const res = await request<any>('/company/account/users')
    teamUsers.value = res?.users || []
    availableModules.value = res?.modules || []
  } catch {
    // silent fallback
  } finally {
    teamLoading.value = false
  }
}

function openNewUserForm() {
  teamError.value = ''
  editingUserId.value = null
  userForm.name = ''
  userForm.email = ''
  userForm.password = ''
  userForm.permissions = buildEmptyPermissions()
  showUserEditor.value = true
}

function editUserPermissions(u: any) {
  teamError.value = ''
  editingUserId.value = u.id
  userForm.name = u.name
  userForm.email = u.email
  userForm.password = ''
  userForm.permissions = buildEmptyPermissions(u.staff_permissions || {})
  showUserEditor.value = true
}

async function saveTeamUser() {
  teamError.value = ''
  teamSubmitting.value = true
  try {
    if (editingUserId.value) {
      await request<any>(`/company/account/users/${editingUserId.value}/permissions`, {
        method: 'PUT',
        body: { staff_permissions: userForm.permissions },
      })
      toast.success('تم تحديث صلاحيات المستخدم بنجاح')
    } else {
      await request<any>('/company/account/users', {
        method: 'POST',
        body: {
          name: userForm.name,
          email: userForm.email,
          password: userForm.password,
          staff_permissions: userForm.permissions,
        },
      })
      toast.success('تم إضافة المستخدم وصلاحياته بنجاح')
    }
    showUserEditor.value = false
    await loadTeamUsers()
  } catch (err: any) {
    teamError.value = err?.data?.message || 'تعذر حفظ بيانات المستخدم.'
  } finally {
    teamSubmitting.value = false
  }
}

async function removeTeamUser(u: any) {
  if (!confirm(`هل أنت متأكد من حذف المستخدم "${u.name}"؟`)) return
  try {
    await request<any>(`/company/account/users/${u.id}`, { method: 'DELETE' })
    toast.success('تم حذف المستخدم')
    await loadTeamUsers()
  } catch (err: any) {
    toast.error(err?.data?.message || 'تعذر حذف المستخدم')
  }
}

onMounted(() => {
  loadTeamUsers()
})
</script>
