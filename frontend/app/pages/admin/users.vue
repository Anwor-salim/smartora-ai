<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">المستخدمون والمدراء</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">إدارة حسابات السوبر أدمن ومدراء المنشآت وصلاحيات الدخول.</p>
      </div>

      <button
        type="button"
        class="inline-flex items-center gap-2 self-start rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
        @click="openCreateModal"
      >
        <UserPlus class="h-4 w-4" />
        <span>إضافة مستخدم</span>
      </button>
    </div>

    <!-- Filters + Tabs Card -->
    <div class="rounded-2xl border border-gray-100 bg-white">
      <div class="flex flex-col gap-3 border-b border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="relative flex-1 max-w-md">
          <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="filters.search"
            type="text"
            placeholder="بحث بالاسم، البريد، الهاتف، أو المنشأة..."
            class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @input="debouncedLoad"
          />
        </div>

        <select
          v-model="filters.status"
          class="rounded-xl border border-gray-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
          @change="loadUsers"
        >
          <option value="">كل الحالات</option>
          <option value="active">نشط فقط</option>
          <option value="inactive">معطل فقط</option>
        </select>
      </div>

      <div class="flex items-center gap-6 overflow-x-auto px-5 pt-3 text-xs font-bold sm:text-sm">
        <button
          v-for="tab in roleTabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="filters.role === tab.key
            ? 'border-[#10B981] text-[#181A1F]'
            : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="filters.role = tab.key; loadUsers()"
        >
          <span>{{ tab.label }}</span>
          <span
            class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
            :class="filters.role === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
          >
            {{ counts[tab.countKey] ?? 0 }}
          </span>
        </button>
      </div>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل المستخدمين...</div>
      <div v-else-if="!users.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد حسابات مطابقة للبحث.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[780px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3.5 text-start">المستخدم</th>
              <th class="px-4 py-3.5 text-start">الدور</th>
              <th class="px-4 py-3.5 text-start">المنشأة</th>
              <th class="px-4 py-3.5 text-start">الهاتف</th>
              <th class="px-4 py-3.5 text-start">الحالة</th>
              <th class="px-4 py-3.5 text-end">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="u in users" :key="u.id" class="transition hover:bg-slate-50/50">
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ u.name }}</p>
                <p class="text-xs text-slate-400" dir="ltr">{{ u.email }}</p>
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge
                  :label="u.role === 'super_admin' ? 'سوبر أدمن' : 'مدير منشأة'"
                  :tone="u.role === 'super_admin' ? 'indigo' : 'sky'"
                />
              </td>
              <td class="px-4 py-3.5 text-xs font-bold text-slate-700">
                {{ u.company_name || 'النظام العام' }}
              </td>
              <td class="px-4 py-3.5 font-mono text-xs text-slate-500" dir="ltr">
                {{ u.phone || '—' }}
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge
                  :label="u.status === 'active' ? 'نشط' : 'معطل'"
                  :tone="u.status === 'active' ? 'emerald' : 'rose'"
                  dot
                />
              </td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-end gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg bg-slate-100 p-1.5 text-slate-600 transition hover:bg-slate-200"
                    title="تعديل"
                    @click="openEditModal(u)"
                  >
                    <Pencil class="h-4 w-4" />
                  </button>
                  <button
                    v-if="u.id !== currentUser?.id"
                    type="button"
                    class="rounded-lg bg-rose-50 p-1.5 text-rose-600 transition hover:bg-rose-100"
                    title="حذف"
                    @click="deleteTarget = u"
                  >
                    <Trash2 class="h-4 w-4" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Create / Edit Modal -->
    <UiModalDialog
      :open="modalOpen"
      :title="editingId ? 'تعديل بيانات المستخدم' : 'إضافة مستخدم جديد'"
      @close="modalOpen = false"
    >
      <div class="space-y-4">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الاسم الكامل *</label>
            <input v-model="form.name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">البريد الإلكتروني *</label>
            <input v-model="form.email" type="email" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">
              {{ editingId ? 'كلمة مرور جديدة (اختياري)' : 'كلمة المرور *' }}
            </label>
            <input v-model="form.password" type="password" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الهاتف</label>
            <input v-model="form.phone" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الدور / الصلاحية</label>
            <select v-model="form.role" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option value="company_admin">مدير منشأة</option>
              <option value="super_admin">سوبر أدمن</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">حالة الحساب</label>
            <select v-model="form.status" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option value="active">نشط ومفعل</option>
              <option value="inactive">معطل مؤقتاً</option>
            </select>
          </div>
        </div>

        <div v-if="form.role === 'company_admin'">
          <label class="mb-1 block text-xs font-extrabold text-slate-700">المنشأة التابع لها</label>
          <select v-model="form.company_id" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
            <option :value="null">اختر المنشأة...</option>
            <option v-for="c in companiesList" :key="c.id" :value="c.id">{{ c.name }}</option>
          </select>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="modalOpen = false">
            إلغاء
          </button>
          <button type="button" :disabled="saving" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="saveUser">
            {{ saving ? 'جاري الحفظ...' : (editingId ? 'حفظ التعديلات' : 'إضافة المستخدم') }}
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Delete Confirmation Modal -->
    <UiModalDialog :open="Boolean(deleteTarget)" title="تأكيد حذف المستخدم" @close="deleteTarget = null">
      <div class="space-y-4">
        <p class="text-sm text-slate-600">
          هل أنت متأكد من حذف حساب <strong>{{ deleteTarget?.name }}</strong> ({{ deleteTarget?.email }})؟
        </p>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="deleteTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-rose-600 px-5 py-2 text-xs font-black text-white hover:bg-rose-700" @click="confirmDelete">تأكيد الحذف</button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { UserPlus, Search, Pencil, Trash2 } from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const { user: currentUser } = useAuth()
const toast = useToast()

const loading = ref(true)
const saving = ref(false)
const users = ref<any[]>([])
const companiesList = ref<any[]>([])
const counts = ref<any>({ all: 0, super_admin: 0, company_admin: 0 })
const filters = ref({ search: '', role: 'all', status: '' })

const modalOpen = ref(false)
const editingId = ref<number | null>(null)
const deleteTarget = ref<any>(null)
const form = ref<any>({
  name: '',
  email: '',
  password: '',
  phone: '',
  role: 'company_admin',
  company_id: null,
  status: 'active',
})

const roleTabs = [
  { key: 'all', countKey: 'all', label: 'الكل' },
  { key: 'company_admin', countKey: 'company_admin', label: 'مدراء المنشآت' },
  { key: 'super_admin', countKey: 'super_admin', label: 'السوبر أدمن' },
]

let searchTimer: any = null
const debouncedLoad = () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(loadUsers, 350)
}

const loadUsers = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (filters.value.role !== 'all') params.set('role', filters.value.role)
    if (filters.value.status) params.set('status', filters.value.status)
    if (filters.value.search.trim()) params.set('search', filters.value.search.trim())

    const res = await request<any>(`/admin/users?${params.toString()}`)
    users.value = res.users || []
    counts.value = res.counts || {}
    companiesList.value = res.companies || []
  } catch (err: any) {
    toast.error('تعذر تحميل المستخدمين', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const openCreateModal = () => {
  editingId.value = null
  form.value = { name: '', email: '', password: '', phone: '', role: 'company_admin', company_id: null, status: 'active' }
  modalOpen.value = true
}

const openEditModal = (u: any) => {
  editingId.value = u.id
  form.value = {
    name: u.name || '',
    email: u.email || '',
    password: '',
    phone: u.phone || '',
    role: u.role || 'company_admin',
    company_id: u.company_id || null,
    status: u.status || 'active',
  }
  modalOpen.value = true
}

const saveUser = async () => {
  saving.value = true
  try {
    if (editingId.value) {
      const res = await request<any>(`/admin/users/${editingId.value}`, { method: 'PUT', body: form.value })
      toast.success(res.message)
    } else {
      const res = await request<any>('/admin/users', { method: 'POST', body: form.value })
      toast.success(res.message)
    }
    modalOpen.value = false
    await loadUsers()
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

const confirmDelete = async () => {
  if (!deleteTarget.value) return
  try {
    const res = await request<any>(`/admin/users/${deleteTarget.value.id}`, { method: 'DELETE' })
    toast.success(res.message)
    deleteTarget.value = null
    await loadUsers()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(loadUsers)
</script>
