<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">كتالوج المنتجات والخدمات</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          أضف أصنافك وأسعارك الدقيقة ليقرأها البوت فوراً ويحسب إجمالي الطلبات تلقائياً للعملاء.
        </p>
      </div>
      <button
        type="button"
        class="inline-flex items-center gap-2 self-start rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
        @click="openCreateModal"
      >
        <Plus class="h-4 w-4" />
        <span>إضافة منتج / خدمة</span>
      </button>
    </div>

    <!-- KPI Strip -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-slate-400">إجمالي الأصناف</p>
        <p class="mt-1 text-2xl font-black text-[#181A1F]">{{ counts.all ?? 0 }}</p>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-emerald-600">متوفر للطلب</p>
        <p class="mt-1 text-2xl font-black text-[#10B981]">{{ counts.available ?? 0 }}</p>
      </div>
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <p class="text-xs font-bold text-slate-400">غير متوفر حالياً</p>
        <p class="mt-1 text-2xl font-black text-slate-600">{{ counts.unavailable ?? 0 }}</p>
      </div>
    </div>

    <!-- Filters -->
    <div class="rounded-2xl border border-gray-100 bg-white p-4">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="relative flex-1 max-w-md">
          <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="search"
            type="text"
            placeholder="بحث باسم المنتج، التصنيف، أو الكود..."
            class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @input="debouncedLoad"
          />
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="categoryFilter"
            class="rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
            @change="loadCatalog"
          >
            <option value="">كل التصنيفات</option>
            <option v-for="cat in categories" :key="cat" :value="cat">{{ cat }}</option>
          </select>

          <select
            v-model="availFilter"
            class="rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
            @change="loadCatalog"
          >
            <option value="all">جميع الحالات</option>
            <option value="available">متوفر فقط</option>
            <option value="unavailable">غير متوفر</option>
          </select>
        </div>
      </div>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل الكتالوج...</div>
      <div v-else-if="!items.length" class="p-12 text-center text-sm font-bold text-slate-400">
        لا توجد أصناف مضافة في الكتالوج حالياً. اضغط «إضافة منتج / خدمة» للبدء.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[780px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3.5 text-start">المنتج / الخدمة</th>
              <th class="px-4 py-3.5 text-start">التصنيف</th>
              <th class="px-4 py-3.5 text-start">السعر</th>
              <th class="px-4 py-3.5 text-start">التوفر</th>
              <th class="px-4 py-3.5 text-end">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="it in items" :key="it.id" class="transition hover:bg-slate-50/50">
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ it.name }}</p>
                <p v-if="it.description" class="mt-0.5 max-w-md truncate text-xs text-slate-500">{{ it.description }}</p>
                <p v-if="it.sku" class="mt-0.5 font-mono text-[11px] text-slate-400" dir="ltr">SKU: {{ it.sku }}</p>
              </td>
              <td class="px-4 py-3.5">
                <span v-if="it.category" class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">{{ it.category }}</span>
                <span v-else class="text-xs text-slate-400">عام</span>
              </td>
              <td class="px-4 py-3.5 font-black text-[#181A1F] whitespace-nowrap">
                {{ it.price }} <span class="text-xs font-bold text-slate-500">{{ it.currency }}</span>
              </td>
              <td class="px-4 py-3.5">
                <button type="button" @click="toggleAvailability(it)">
                  <UiStatusBadge
                    :label="it.is_available ? 'متوفر' : 'غير متوفر'"
                    :tone="it.is_available ? 'emerald' : 'slate'"
                    dot
                  />
                </button>
              </td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-end gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg bg-slate-100 p-1.5 text-slate-700 hover:bg-slate-200"
                    title="تعديل"
                    @click="openEditModal(it)"
                  >
                    <Pencil class="h-4 w-4" />
                  </button>
                  <button
                    type="button"
                    class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                    title="حذف"
                    @click="removeItem(it)"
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

    <!-- Add/Edit Modal -->
    <UiModalDialog
      :open="modalOpen"
      :title="editingId ? 'تعديل الصنف' : 'إضافة منتج أو خدمة للكتالوج'"
      @close="modalOpen = false"
    >
      <div class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم المنتج أو الخدمة *</label>
            <input v-model="form.name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" placeholder="مثال: قهوة مختصة / تنظيف أسنان" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">السعر *</label>
            <input v-model.number="form.price" type="number" min="0" step="0.01" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">العملة</label>
            <input v-model="form.currency" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" placeholder="ر.س / ريال / $" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">التصنيف (اختياري)</label>
            <input v-model="form.category" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" placeholder="مثال: مشروبات / عيادة الأسنان" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الكود / SKU (اختياري)</label>
            <input v-model="form.sku" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-extrabold text-slate-700">وصف مختصر (اختياري)</label>
            <textarea v-model="form.description" rows="2" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
          </div>
          <div class="sm:col-span-2">
            <label class="flex cursor-pointer items-center gap-2 text-xs font-extrabold text-slate-700">
              <input v-model="form.is_available" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
              <span>الصنف متوفر حالياً للعملاء</span>
            </label>
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="modalOpen = false">إلغاء</button>
          <button
            type="button"
            :disabled="saving"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="saveItem"
          >
            {{ saving ? 'جاري الحفظ...' : (editingId ? 'حفظ التعديلات' : 'إضافة للكتالوج') }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { Plus, Search, Pencil, Trash2 } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { hasModule } = useAuth()
const toast = useToast()

const loading = ref(true)
const saving = ref(false)
const items = ref<any[]>([])
const counts = ref<any>({ all: 0, available: 0, unavailable: 0 })
const categories = ref<string[]>([])
const search = ref('')
const categoryFilter = ref('')
const availFilter = ref('all')

const modalOpen = ref(false)
const editingId = ref<number | null>(null)
const form = ref({
  name: '',
  category: '',
  sku: '',
  price: 0,
  currency: 'ر.س',
  description: '',
  is_available: true,
})

let timer: any = null
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(loadCatalog, 300)
}

const loadCatalog = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (availFilter.value !== 'all') params.set('availability', availFilter.value)
    if (categoryFilter.value) params.set('category', categoryFilter.value)
    if (search.value.trim()) params.set('search', search.value.trim())

    const res = await request<any>(`/company/catalog?${params.toString()}`)
    items.value = res.items || []
    counts.value = res.counts || {}
    categories.value = res.categories || []
  } catch (err: any) {
    toast.error('تعذر تحميل الكتالوج', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const openCreateModal = () => {
  editingId.value = null
  form.value = {
    name: '',
    category: '',
    sku: '',
    price: 0,
    currency: 'ر.س',
    description: '',
    is_available: true,
  }
  modalOpen.value = true
}

const openEditModal = (it: any) => {
  editingId.value = it.id
  form.value = {
    name: it.name || '',
    category: it.category || '',
    sku: it.sku || '',
    price: Number(it.price || 0),
    currency: it.currency || 'ر.س',
    description: it.description || '',
    is_available: Boolean(it.is_available),
  }
  modalOpen.value = true
}

const saveItem = async () => {
  if (!form.value.name.trim()) {
    toast.warning('تنبيه', 'يرجى إدخال اسم المنتج أو الخدمة')
    return
  }
  saving.value = true
  try {
    const url = editingId.value ? `/company/catalog/${editingId.value}` : '/company/catalog'
    const method = editingId.value ? 'PUT' : 'POST'
    const res = await request<any>(url, { method, body: form.value })
    toast.success(res.message)
    modalOpen.value = false
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

const toggleAvailability = async (it: any) => {
  try {
    const res = await request<any>(`/company/catalog/${it.id}`, {
      method: 'PUT',
      body: { is_available: !it.is_available },
    })
    toast.success(res.message)
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const removeItem = async (it: any) => {
  if (!confirm(`هل تريد حذف "${it.name}" من الكتالوج؟`)) return
  try {
    const res = await request<any>(`/company/catalog/${it.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(async () => {
  if (!hasModule('catalog')) {
    toast.warning('ميزة الكتالوج غير مفعّلة', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons')
    return
  }
  await loadCatalog()
})
</script>
