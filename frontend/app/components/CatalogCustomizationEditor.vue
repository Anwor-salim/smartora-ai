<template>
  <div class="space-y-3">
    <div v-if="!modelValue.length" class="rounded-xl border border-dashed border-gray-200 bg-slate-50/70 p-4 text-center text-xs font-bold text-slate-400">
      {{ emptyText }}
    </div>

    <div
      v-for="(opt, idx) in modelValue"
      :key="opt.key + '_' + idx"
      class="rounded-2xl border border-gray-200 bg-white p-3.5 shadow-2xs space-y-3"
    >
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
        <div class="flex items-center gap-2">
          <span class="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-emerald-50 text-[11px] font-black text-emerald-700">
            {{ idx + 1 }}
          </span>
          <span class="text-xs font-black text-[#181A1F]">
            {{ opt.label || 'خيار تخصيص جديد' }}
          </span>
          <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-extrabold text-slate-600">
            {{ typeLabel(opt.type) }}
          </span>
          <span
            v-if="opt.required"
            class="rounded-md bg-rose-50 px-2 py-0.5 text-[10px] font-extrabold text-rose-600"
          >
            إلزامي
          </span>
          <span
            v-else
            class="rounded-md bg-slate-50 px-2 py-0.5 text-[10px] font-bold text-slate-500"
          >
            اختياري
          </span>
        </div>

        <div class="flex items-center gap-1">
          <button
            type="button"
            :disabled="idx === 0"
            class="rounded-lg bg-slate-100 p-1 text-slate-600 hover:bg-slate-200 disabled:opacity-35"
            title="تحريك للأعلى"
            @click="moveOption(idx, -1)"
          >
            <ChevronUp class="h-3.5 w-3.5" />
          </button>
          <button
            type="button"
            :disabled="idx === modelValue.length - 1"
            class="rounded-lg bg-slate-100 p-1 text-slate-600 hover:bg-slate-200 disabled:opacity-35"
            title="تحريك للأسفل"
            @click="moveOption(idx, 1)"
          >
            <ChevronDown class="h-3.5 w-3.5" />
          </button>
          <button
            type="button"
            class="rounded-lg bg-rose-50 p-1 text-rose-600 hover:bg-rose-100"
            title="حذف الخيار"
            @click="removeOption(idx)"
          >
            <Trash2 class="h-3.5 w-3.5" />
          </button>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
        <div class="sm:col-span-5">
          <label class="mb-1 block text-[11px] font-extrabold text-slate-600">عنوان الخيار *</label>
          <input
            :value="opt.label"
            type="text"
            placeholder="مثال: اللون، الاسم للنقش، تغليف هدية..."
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
            @input="updateField(idx, 'label', ($event.target as HTMLInputElement).value)"
          />
        </div>

        <div class="sm:col-span-3">
          <label class="mb-1 block text-[11px] font-extrabold text-slate-600">نوع الإدخال</label>
          <select
            :value="opt.type"
            class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
            @change="onTypeChange(idx, ($event.target as HTMLSelectElement).value)"
          >
            <option value="choice">اختيار من قائمة (أزرار)</option>
            <option value="text">نص حر (نقش / عبارة)</option>
            <option value="boolean">نعم / لا (إضافة)</option>
            <option value="image">صورة يرسلها العميل</option>
          </select>
        </div>

        <div v-if="opt.type !== 'choice'" class="sm:col-span-2">
          <label class="mb-1 block text-[11px] font-extrabold text-slate-600">سعر إضافي ({{ currency }})</label>
          <input
            :value="opt.price_delta ?? 0"
            type="number"
            min="0"
            step="0.5"
            placeholder="0"
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
            @input="updateField(idx, 'price_delta', Number(($event.target as HTMLInputElement).value || 0))"
          />
        </div>

        <div :class="opt.type !== 'choice' ? 'sm:col-span-2' : 'sm:col-span-4'" class="flex items-end pb-1.5">
          <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-extrabold text-slate-700">
            <input
              :checked="Boolean(opt.required)"
              type="checkbox"
              class="h-4 w-4 accent-[#10B981]"
              @change="updateField(idx, 'required', ($event.target as HTMLInputElement).checked)"
            />
            <span>إلزامي على العميل</span>
          </label>
        </div>

        <div class="sm:col-span-7">
          <label class="mb-1 block text-[11px] font-extrabold text-slate-600">سؤال البوت للعميل (في الشات)</label>
          <input
            :value="opt.prompt"
            type="text"
            placeholder="مثال: ما العبارة التي ترغب بنقشها على الكوب؟"
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
            @input="updateField(idx, 'prompt', ($event.target as HTMLInputElement).value)"
          />
        </div>

        <div v-if="opt.type === 'text'" class="sm:col-span-5">
          <label class="mb-1 block text-[11px] font-extrabold text-slate-600">مثال توضيحي للعميل</label>
          <input
            :value="opt.placeholder"
            type="text"
            placeholder="مثال: أنور / قهوة الصباح"
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
            @input="updateField(idx, 'placeholder', ($event.target as HTMLInputElement).value)"
          />
        </div>
      </div>

      <!-- Choice Values Builder -->
      <div v-if="opt.type === 'choice'" class="rounded-xl border border-slate-100 bg-slate-50/70 p-3 space-y-2">
        <div class="flex items-center justify-between">
          <span class="text-[11px] font-black text-slate-700">الخيارات المتاحة (تظهر كأزرار سريعة للعميل):</span>
          <button
            type="button"
            class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-black text-emerald-700 hover:bg-emerald-100"
            @click="addChoice(idx)"
          >
            <Plus class="h-3 w-3" />
            <span>إضافة اختيار</span>
          </button>
        </div>

        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
          <div
            v-for="(ch, cIdx) in (opt.choices || [])"
            :key="cIdx"
            class="flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-2.5 py-1.5"
          >
            <input
              :value="ch.label"
              type="text"
              placeholder="اسم الاختيار (مثلاً: أبيض)"
              class="min-w-0 flex-1 text-xs font-bold text-[#181A1F] focus:outline-none"
              @input="updateChoice(idx, cIdx, 'label', ($event.target as HTMLInputElement).value)"
            />
            <div class="flex items-center gap-1 border-r border-gray-200 pr-2">
              <span class="text-[10px] font-bold text-slate-400">+</span>
              <input
                :value="ch.price_delta ?? 0"
                type="number"
                min="0"
                step="0.5"
                class="w-14 text-center text-xs font-bold text-emerald-700 focus:outline-none"
                title="سعر إضافي لهذا الاختيار"
                @input="updateChoice(idx, cIdx, 'price_delta', Number(($event.target as HTMLInputElement).value || 0))"
              />
              <span class="text-[10px] font-bold text-slate-400">{{ currency }}</span>
            </div>
            <button
              type="button"
              class="rounded-md p-1 text-rose-500 hover:bg-rose-50"
              title="حذف الاختيار"
              @click="removeChoice(idx, cIdx)"
            >
              <X class="h-3.5 w-3.5" />
            </button>
          </div>
        </div>
      </div>
    </div>

    <button
      type="button"
      class="inline-flex items-center gap-1.5 rounded-xl border border-dashed border-emerald-300 bg-emerald-50/60 px-3.5 py-2 text-xs font-black text-emerald-700 transition hover:bg-emerald-100"
      @click="addOption"
    >
      <Plus class="h-3.5 w-3.5" />
      <span>إضافة خطوة تخصيص جديدة</span>
    </button>
  </div>
</template>

<script setup lang="ts">
import { Plus, Trash2, ChevronUp, ChevronDown, X } from 'lucide-vue-next'

export interface CustomizationChoice {
  label: string
  price_delta: number
}

export interface CustomizationOption {
  key: string
  label: string
  type: 'choice' | 'text' | 'boolean' | 'image'
  required: boolean
  prompt: string
  placeholder: string
  price_delta: number
  choices: CustomizationChoice[]
}

const props = withDefaults(
  defineProps<{
    modelValue: CustomizationOption[]
    currency?: string
    emptyText?: string
  }>(),
  {
    currency: 'ر.س',
    emptyText: 'لا توجد خطوات تخصيص مضافة بعد. أضف خطوة جديدة أو اختر من القوالب الجاهزة.',
  },
)

const emit = defineEmits<{
  (e: 'update:modelValue', value: CustomizationOption[]): void
}>()

const clone = (): CustomizationOption[] => JSON.parse(JSON.stringify(props.modelValue || []))

const typeLabel = (t: string) => {
  if (t === 'choice') return 'اختيار من قائمة'
  if (t === 'text') return 'نص حر'
  if (t === 'boolean') return 'نعم / لا'
  if (t === 'image') return 'صورة'
  return t
}

const updateField = (idx: number, field: keyof CustomizationOption, val: any) => {
  const list = clone()
  if (!list[idx]) return
  ;(list[idx] as any)[field] = val
  emit('update:modelValue', list)
}

const onTypeChange = (idx: number, newType: string) => {
  const list = clone()
  if (!list[idx]) return
  list[idx].type = newType as CustomizationOption['type']
  if (newType === 'choice' && (!Array.isArray(list[idx].choices) || !list[idx].choices.length)) {
    list[idx].choices = [
      { label: '', price_delta: 0 },
      { label: '', price_delta: 0 },
    ]
  }
  emit('update:modelValue', list)
}

const addOption = () => {
  const list = clone()
  list.push({
    key: `opt_${Date.now()}_${list.length + 1}`,
    label: '',
    type: 'choice',
    required: false,
    prompt: '',
    placeholder: '',
    price_delta: 0,
    choices: [
      { label: '', price_delta: 0 },
      { label: '', price_delta: 0 },
    ],
  })
  emit('update:modelValue', list)
}

const removeOption = (idx: number) => {
  const list = clone()
  list.splice(idx, 1)
  emit('update:modelValue', list)
}

const moveOption = (idx: number, delta: number) => {
  const list = clone()
  const target = idx + delta
  if (target < 0 || target >= list.length) return
  const [moved] = list.splice(idx, 1)
  list.splice(target, 0, moved)
  emit('update:modelValue', list)
}

const addChoice = (optIdx: number) => {
  const list = clone()
  if (!list[optIdx]) return
  if (!Array.isArray(list[optIdx].choices)) list[optIdx].choices = []
  list[optIdx].choices.push({ label: '', price_delta: 0 })
  emit('update:modelValue', list)
}

const updateChoice = (optIdx: number, cIdx: number, field: keyof CustomizationChoice, val: any) => {
  const list = clone()
  if (!list[optIdx]?.choices?.[cIdx]) return
  ;(list[optIdx].choices[cIdx] as any)[field] = val
  emit('update:modelValue', list)
}

const removeChoice = (optIdx: number, cIdx: number) => {
  const list = clone()
  if (!list[optIdx]?.choices) return
  list[optIdx].choices.splice(cIdx, 1)
  emit('update:modelValue', list)
}
</script>
