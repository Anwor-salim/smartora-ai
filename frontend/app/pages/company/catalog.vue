<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">كتالوج المنتجات والخدمات</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          أضف أصنافك يدوياً أو استوردها من ملفات PDF و Excel و Word حسب الحقول المحددة في الإعدادات.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2 self-start">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-black text-emerald-700 transition hover:bg-emerald-100 sm:text-sm"
          @click="openImportModal"
        >
          <FileUp class="h-4 w-4" />
          <span>استيراد ملف (PDF / Excel / Word)</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
          @click="openCreateModal"
        >
          <Plus class="h-4 w-4" />
          <span>إضافة منتج / خدمة</span>
        </button>
      </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 pb-2">
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black transition sm:text-sm"
        :class="activeTab === 'items' ? 'bg-[#10B981] text-white' : 'bg-white text-slate-600 hover:bg-slate-100'"
        @click="activeTab = 'items'"
      >
        <Package class="h-4 w-4" />
        <span>الأصناف والمنتجات ({{ counts.all ?? 0 }})</span>
      </button>
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black transition sm:text-sm"
        :class="activeTab === 'settings' ? 'bg-[#10B981] text-white' : 'bg-white text-slate-600 hover:bg-slate-100'"
        @click="activeTab = 'settings'"
      >
        <SlidersHorizontal class="h-4 w-4" />
        <span>إعدادات الحقول والاستيراد ({{ enabledFields.length }})</span>
      </button>
    </div>

    <!-- TAB 1: CATALOG ITEMS -->
    <template v-if="activeTab === 'items'">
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
          لا توجد أصناف مضافة في الكتالوج حالياً. اضغط «إضافة منتج / خدمة» أو استورد ملف PDF / Excel / Word للبدء.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full min-w-[780px] text-start text-sm">
            <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
              <tr>
                <th class="px-4 py-3.5 text-start">{{ fieldLabel('name', 'المنتج / الخدمة') }}</th>
                <th v-if="isFieldEnabled('category')" class="px-4 py-3.5 text-start">{{ fieldLabel('category', 'التصنيف') }}</th>
                <th class="px-4 py-3.5 text-start">{{ fieldLabel('price', 'السعر') }}</th>
                <th v-for="cf in enabledCustomFields" :key="cf.key" class="px-4 py-3.5 text-start">{{ cf.label }}</th>
                <th class="px-4 py-3.5 text-start">التوفر</th>
                <th class="px-4 py-3.5 text-end">الإجراءات</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="it in items" :key="it.id" class="transition hover:bg-slate-50/50">
                <td class="px-4 py-3.5">
                  <p class="font-bold text-[#181A1F]">{{ it.name }}</p>
                  <p v-if="isFieldEnabled('description') && it.description" class="mt-0.5 max-w-md truncate text-xs text-slate-500">{{ it.description }}</p>
                  <p v-if="isFieldEnabled('sku') && it.sku" class="mt-0.5 font-mono text-[11px] text-slate-400" dir="ltr">SKU: {{ it.sku }}</p>
                </td>
                <td v-if="isFieldEnabled('category')" class="px-4 py-3.5">
                  <span v-if="it.category" class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">{{ it.category }}</span>
                  <span v-else class="text-xs text-slate-400">عام</span>
                </td>
                <td class="px-4 py-3.5 font-black text-[#181A1F] whitespace-nowrap">
                  {{ it.price }} <span class="text-xs font-bold text-slate-500">{{ it.currency }}</span>
                </td>
                <td v-for="cf in enabledCustomFields" :key="cf.key" class="px-4 py-3.5 text-xs font-semibold text-slate-600">
                  {{ it.extra_fields?.[cf.key] || '—' }}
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
    </template>

    <!-- TAB 2: FIELD SETTINGS -->
    <template v-else-if="activeTab === 'settings'">
      <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 class="text-base font-black text-[#181A1F]">الحقول المطلوبة والمقروءة في الكتالوج</h2>
            <p class="mt-0.5 text-xs text-slate-500">
              يُبنى نموذج الإضافة اليدوية واستيراد ملفات PDF و Excel و Word تلقائياً حسب هذه الحقول.
            </p>
          </div>
          <div class="flex items-center gap-2">
            <label class="text-xs font-extrabold text-slate-600">العملة الافتراضية:</label>
            <input
              v-model="settingsForm.default_currency"
              type="text"
              class="w-24 rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-bold focus:border-[#10B981] focus:outline-none"
              placeholder="ر.س"
            />
          </div>
        </div>

        <!-- Quick Presets -->
        <div>
          <p class="mb-2 text-xs font-extrabold text-slate-500">إضافة سريعة لحقول إضافية شائعة:</p>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="preset in presets"
              :key="preset.key"
              type="button"
              class="inline-flex items-center gap-1 rounded-xl border border-gray-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700"
              @click="addPresetField(preset)"
            >
              <Plus class="h-3.5 w-3.5" />
              <span>{{ preset.label }}</span>
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1 rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-black text-emerald-700 hover:bg-emerald-100"
              @click="addCustomField"
            >
              <Plus class="h-3.5 w-3.5" />
              <span>حقل مخصص جديد</span>
            </button>
          </div>
        </div>

        <!-- Fields List -->
        <div class="space-y-3">
          <div
            v-for="(field, idx) in settingsForm.fields"
            :key="field.key + '_' + idx"
            class="rounded-2xl border p-4 transition"
            :class="field.enabled ? 'border-gray-200 bg-white' : 'border-gray-100 bg-slate-50/60 opacity-70'"
          >
            <div class="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end">
              <div class="md:col-span-3">
                <label class="mb-1 block text-[11px] font-extrabold text-slate-500">
                  اسم الحقل (يظهر في النموذج ويُقرأ من الملف)
                </label>
                <input
                  v-model="field.label"
                  type="text"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
                />
              </div>

              <div class="md:col-span-2">
                <label class="mb-1 block text-[11px] font-extrabold text-slate-500">نوع الحقل</label>
                <select
                  v-model="field.type"
                  :disabled="field.key === 'name' || field.key === 'price'"
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none disabled:bg-slate-100"
                >
                  <option value="text">نص</option>
                  <option value="number">رقم</option>
                  <option value="textarea">نص طويل</option>
                </select>
              </div>

              <div class="md:col-span-3">
                <label class="mb-1 block text-[11px] font-extrabold text-slate-500">مثال / تلميح الإدخال</label>
                <input
                  v-model="field.placeholder"
                  type="text"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
                />
              </div>

              <div class="md:col-span-2">
                <label class="mb-1 block text-[11px] font-extrabold text-slate-500">مرادفات في الملف</label>
                <input
                  v-model="field.aliases"
                  type="text"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
                  placeholder="مثال: المقاس, size"
                />
              </div>

              <div class="md:col-span-2 flex flex-wrap items-center justify-end gap-3 pt-1">
                <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-bold text-slate-700">
                  <input
                    v-model="field.enabled"
                    type="checkbox"
                    :disabled="field.key === 'name' || field.key === 'price'"
                    class="h-4 w-4 accent-[#10B981]"
                  />
                  <span>مفعّل</span>
                </label>
                <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-bold text-slate-700">
                  <input
                    v-model="field.required"
                    type="checkbox"
                    :disabled="field.key === 'name' || field.key === 'price' || !field.enabled"
                    class="h-4 w-4 accent-[#10B981]"
                  />
                  <span>إلزامي</span>
                </label>
                <button
                  v-if="!field.is_core"
                  type="button"
                  class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                  title="حذف الحقل"
                  @click="settingsForm.fields.splice(idx, 1)"
                >
                  <Trash2 class="h-4 w-4" />
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="flex justify-end pt-2">
          <button
            type="button"
            :disabled="savingSettings"
            class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60 sm:text-sm"
            @click="saveSettings"
          >
            <Save class="h-4 w-4" />
            <span>{{ savingSettings ? 'جاري الحفظ...' : 'حفظ إعدادات الحقول' }}</span>
          </button>
        </div>
      </div>
    </template>

    <!-- Dynamic Manual Add/Edit Modal -->
    <UiModalDialog
      :open="modalOpen"
      :title="editingId ? 'تعديل الصنف' : 'إضافة منتج أو خدمة للكتالوج'"
      @close="modalOpen = false"
    >
      <div class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div
            v-for="field in enabledFields"
            :key="field.key"
            :class="field.type === 'textarea' || field.key === 'name' ? 'sm:col-span-2' : ''"
          >
            <label class="mb-1 block text-xs font-extrabold text-slate-700">
              {{ field.label }}
              <span v-if="field.required" class="text-rose-500">*</span>
              <span v-else class="text-slate-400">(اختياري)</span>
            </label>

            <textarea
              v-if="field.type === 'textarea'"
              :value="getFieldValue(field)"
              rows="2"
              :placeholder="field.placeholder"
              class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
              @input="setFieldValue(field, ($event.target as HTMLTextAreaElement).value)"
            ></textarea>

            <input
              v-else-if="field.type === 'number'"
              :value="getFieldValue(field)"
              type="number"
              min="0"
              step="0.01"
              :placeholder="field.placeholder"
              class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
              @input="setFieldValue(field, ($event.target as HTMLInputElement).value)"
            />

            <input
              v-else
              :value="getFieldValue(field)"
              type="text"
              :dir="field.key === 'sku' ? 'ltr' : undefined"
              :placeholder="field.placeholder"
              class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
              @input="setFieldValue(field, ($event.target as HTMLInputElement).value)"
            />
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

    <!-- File Import Modal (PDF / Excel / Word) -->
    <UiModalDialog
      :open="importModalOpen"
      title="استيراد الأصناف من ملف (PDF / Excel / Word)"
      max-width="max-w-3xl"
      @close="importModalOpen = false"
    >
      <div class="space-y-4">
        <div class="rounded-xl border border-emerald-100 bg-emerald-50/70 p-3 text-xs text-emerald-900">
          <p class="font-black">الحقول التي سيتم استخراجها من الملف حسب إعداداتك:</p>
          <div class="mt-1.5 flex flex-wrap gap-1.5">
            <span
              v-for="f in enabledFields"
              :key="f.key"
              class="rounded-lg bg-white px-2.5 py-1 text-[11px] font-bold text-emerald-800 shadow-2xs"
            >
              {{ f.label }}
            </span>
          </div>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
          <input
            ref="fileInputRef"
            type="file"
            accept=".pdf,.xlsx,.xls,.csv,.docx,.doc,.txt"
            class="block w-full text-xs text-slate-600 file:ml-3 file:rounded-xl file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-xs file:font-black file:text-slate-700 hover:file:bg-slate-200"
            @change="onFileSelected"
          />
          <button
            type="button"
            :disabled="!selectedFile || previewingImport"
            class="shrink-0 rounded-xl bg-[#181A1F] px-4 py-2 text-xs font-black text-white hover:bg-slate-800 disabled:opacity-50"
            @click="previewImport"
          >
            {{ previewingImport ? 'جاري التحليل...' : 'قراءة ومعاينة الملف' }}
          </button>
        </div>

        <div v-if="importWarnings.length" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-bold text-amber-800">
          <p v-for="(w, i) in importWarnings" :key="i">{{ w }}</p>
        </div>

        <div v-if="previewItems.length" class="space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs font-black text-slate-700">تم استخراج {{ previewItems.length }} صنف:</p>
            <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-bold text-rose-600">
              <input v-model="replaceExistingOnImport" type="checkbox" class="h-4 w-4 accent-rose-600" />
              <span>استبدال الكتالوج الحالي بالكامل</span>
            </label>
          </div>

          <div class="max-h-72 overflow-auto rounded-xl border border-gray-200">
            <table class="w-full text-start text-xs">
              <thead class="sticky top-0 bg-slate-50 font-extrabold text-slate-600">
                <tr>
                  <th class="px-3 py-2 text-start">{{ fieldLabel('name', 'المنتج') }}</th>
                  <th class="px-3 py-2 text-start">{{ fieldLabel('price', 'السعر') }}</th>
                  <th v-if="isFieldEnabled('category')" class="px-3 py-2 text-start">{{ fieldLabel('category', 'التصنيف') }}</th>
                  <th v-for="cf in enabledCustomFields" :key="cf.key" class="px-3 py-2 text-start">{{ cf.label }}</th>
                  <th class="px-3 py-2 text-end">حذف</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="(row, rIdx) in previewItems" :key="rIdx">
                  <td class="px-3 py-2 font-bold text-[#181A1F]">{{ row.name }}</td>
                  <td class="px-3 py-2 whitespace-nowrap">{{ row.price }} {{ row.currency }}</td>
                  <td v-if="isFieldEnabled('category')" class="px-3 py-2">{{ row.category || '—' }}</td>
                  <td v-for="cf in enabledCustomFields" :key="cf.key" class="px-3 py-2">
                    {{ row.extra_fields?.[cf.key] || '—' }}
                  </td>
                  <td class="px-3 py-2 text-end">
                    <button type="button" class="text-rose-500 hover:text-rose-700" @click="previewItems.splice(rIdx, 1)">
                      <Trash2 class="h-3.5 w-3.5" />
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="importModalOpen = false">إغلاق</button>
          <button
            v-if="previewItems.length"
            type="button"
            :disabled="confirmingImport"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="confirmImport"
          >
            {{ confirmingImport ? 'جاري الاستيراد...' : `اعتماد واستيراد (${previewItems.length})` }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { Plus, Search, Pencil, Trash2, FileUp, SlidersHorizontal, Package, Save } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const activeTab = ref<'items' | 'settings'>('items')
const loading = ref(true)
const saving = ref(false)
const savingSettings = ref(false)
const items = ref<any[]>([])
const counts = ref<any>({ all: 0, available: 0, unavailable: 0 })
const categories = ref<string[]>([])
const search = ref('')
const categoryFilter = ref('')
const availFilter = ref('all')

const settingsForm = ref<{
  fields: any[]
  default_currency: string
}>({
  fields: [],
  default_currency: 'ر.س',
})
const presets = ref<any[]>([])

const enabledFields = computed(() => settingsForm.value.fields.filter((f) => f.enabled !== false))
const enabledCustomFields = computed(() => enabledFields.value.filter((f) => !f.is_core))
const isFieldEnabled = (key: string) => enabledFields.value.some((f) => f.key === key)
const fieldLabel = (key: string, fallback: string) => {
  const f = settingsForm.value.fields.find((x) => x.key === key)
  return f?.label || fallback
}

const modalOpen = ref(false)
const editingId = ref<number | null>(null)
const form = ref<any>({
  name: '',
  category: '',
  sku: '',
  price: 0,
  currency: 'ر.س',
  description: '',
  extra_fields: {},
  is_available: true,
})

const getFieldValue = (field: any) => {
  if (field.is_core) {
    return form.value[field.key] ?? ''
  }
  return form.value.extra_fields?.[field.key] ?? ''
}

const setFieldValue = (field: any, val: any) => {
  if (field.is_core) {
    form.value[field.key] = field.type === 'number' ? Number(val || 0) : val
  } else {
    if (!form.value.extra_fields) form.value.extra_fields = {}
    form.value.extra_fields[field.key] = val
  }
}

// File Import state
const importModalOpen = ref(false)
const fileInputRef = ref<HTMLInputElement | null>(null)
const selectedFile = ref<File | null>(null)
const previewingImport = ref(false)
const confirmingImport = ref(false)
const previewItems = ref<any[]>([])
const importWarnings = ref<string[]>([])
const replaceExistingOnImport = ref(false)

let timer: any = null
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(loadCatalog, 300)
}

const applySettingsPayload = (s: any) => {
  if (!s) return
  settingsForm.value = {
    fields: JSON.parse(JSON.stringify(s.fields || [])),
    default_currency: s.default_currency || 'ر.س',
  }
  presets.value = s.presets || []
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
    if (res.settings) {
      applySettingsPayload(res.settings)
    }
  } catch (err: any) {
    toast.error('تعذر تحميل الكتالوج', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const addPresetField = (preset: any) => {
  const exists = settingsForm.value.fields.some((f) => f.key === preset.key || f.label === preset.label)
  if (exists) {
    toast.info('موجود مسبقاً', `الحقل «${preset.label}» مضاف بالفعل.`)
    return
  }
  settingsForm.value.fields.push({
    key: preset.key,
    label: preset.label,
    type: preset.type || 'text',
    required: Boolean(preset.required),
    enabled: true,
    is_core: false,
    placeholder: preset.placeholder || '',
    aliases: preset.aliases || '',
  })
}

const addCustomField = () => {
  const num = settingsForm.value.fields.filter((f) => !f.is_core).length + 1
  settingsForm.value.fields.push({
    key: `custom_${Date.now()}_${num}`,
    label: '',
    type: 'text',
    required: false,
    enabled: true,
    is_core: false,
    placeholder: '',
    aliases: '',
  })
}

const saveSettings = async () => {
  if (settingsForm.value.fields.some((f) => !String(f.label || '').trim())) {
    toast.warning('تنبيه', 'يرجى كتابة اسم لكل حقل مضاف.')
    return
  }
  savingSettings.value = true
  try {
    const res = await request<any>('/company/catalog/settings', {
      method: 'PUT',
      body: settingsForm.value,
    })
    applySettingsPayload(res)
    toast.success(res.message || 'تم حفظ إعدادات الحقول')
  } catch (err: any) {
    toast.error('تعذر حفظ الإعدادات', extractErrorMessage(err))
  } finally {
    savingSettings.value = false
  }
}

const openCreateModal = () => {
  editingId.value = null
  form.value = {
    name: '',
    category: '',
    sku: '',
    price: 0,
    currency: settingsForm.value.default_currency || 'ر.س',
    description: '',
    extra_fields: {},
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
    currency: it.currency || settingsForm.value.default_currency || 'ر.س',
    description: it.description || '',
    extra_fields: { ...(it.extra_fields || {}) },
    is_available: Boolean(it.is_available),
  }
  modalOpen.value = true
}

const saveItem = async () => {
  if (!String(form.value.name || '').trim()) {
    toast.warning('تنبيه', `يرجى إدخال ${fieldLabel('name', 'اسم المنتج أو الخدمة')}`)
    return
  }
  for (const cf of enabledCustomFields.value) {
    if (cf.required && !String(form.value.extra_fields?.[cf.key] ?? '').trim()) {
      toast.warning('تنبيه', `الحقل «${cf.label}» مطلوب حسب الإعدادات`)
      return
    }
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

const openImportModal = () => {
  selectedFile.value = null
  previewItems.value = []
  importWarnings.value = []
  replaceExistingOnImport.value = false
  if (fileInputRef.value) fileInputRef.value.value = ''
  importModalOpen.value = true
}

const onFileSelected = (e: Event) => {
  const input = e.target as HTMLInputElement
  selectedFile.value = input.files?.[0] || null
  previewItems.value = []
  importWarnings.value = []
}

const previewImport = async () => {
  if (!selectedFile.value) return
  previewingImport.value = true
  importWarnings.value = []
  try {
    const fd = new FormData()
    fd.append('file', selectedFile.value)
    const res = await request<any>('/company/catalog/import/preview', {
      method: 'POST',
      body: fd,
    })
    previewItems.value = res.items || []
    importWarnings.value = res.warnings || []
  } catch (err: any) {
    toast.error('تعذر قراءة الملف', extractErrorMessage(err))
  } finally {
    previewingImport.value = false
  }
}

const confirmImport = async () => {
  if (!previewItems.value.length) return
  confirmingImport.value = true
  try {
    const res = await request<any>('/company/catalog/import', {
      method: 'POST',
      body: {
        items: previewItems.value,
        replace_existing: replaceExistingOnImport.value,
      },
    })
    toast.success(res.message)
    importModalOpen.value = false
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر الاستيراد', extractErrorMessage(err))
  } finally {
    confirmingImport.value = false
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

onMounted(loadCatalog)
</script>
