<template>
  <div>
    <div
      class="flex items-stretch overflow-hidden rounded-xl border border-gray-200 bg-white transition focus-within:border-[#10B981]"
      dir="ltr"
    >
      <select
        v-model="countryCode"
        :disabled="disabled"
        class="max-w-[140px] border-r border-gray-200 bg-slate-50 px-2.5 py-2 text-xs font-bold text-slate-700 focus:outline-none"
        @change="onCountryChange"
      >
        <option v-for="c in COUNTRIES" :key="c.code" :value="c.code">
          +{{ c.code }} {{ c.name }}
        </option>
      </select>
      <input
        v-model="localNumber"
        type="tel"
        inputmode="tel"
        :disabled="disabled"
        :placeholder="activePlaceholder"
        class="min-w-0 flex-1 bg-transparent px-3 py-2 text-sm font-medium text-[#181A1F] focus:outline-none"
        @input="onLocalInput"
      />
    </div>
    <p v-if="fullFormatted" class="mt-1 text-[11px] font-bold text-emerald-700" dir="ltr">
      +{{ fullFormatted }}
    </p>
  </div>
</template>

<script setup lang="ts">
const COUNTRIES = [
  { code: '967', name: 'اليمن', placeholder: '771234567' },
  { code: '966', name: 'السعودية', placeholder: '551234567' },
  { code: '971', name: 'الإمارات', placeholder: '501234567' },
  { code: '965', name: 'الكويت', placeholder: '50123456' },
  { code: '974', name: 'قطر', placeholder: '50123456' },
  { code: '973', name: 'البحرين', placeholder: '36123456' },
  { code: '968', name: 'عُمان', placeholder: '92123456' },
  { code: '962', name: 'الأردن', placeholder: '791234567' },
  { code: '20', name: 'مصر', placeholder: '1012345678' },
  { code: '964', name: 'العراق', placeholder: '7701234567' },
  { code: '963', name: 'سوريا', placeholder: '931234567' },
  { code: '961', name: 'لبنان', placeholder: '71123456' },
  { code: '970', name: 'فلسطين', placeholder: '591234567' },
  { code: '249', name: 'السودان', placeholder: '912345678' },
  { code: '212', name: 'المغرب', placeholder: '612345678' },
  { code: '213', name: 'الجزائر', placeholder: '551234567' },
  { code: '216', name: 'تونس', placeholder: '20123456' },
  { code: '218', name: 'ليبيا', placeholder: '912345678' },
  { code: '60', name: 'ماليزيا', placeholder: '1123456789' },
  { code: '90', name: 'تركيا', placeholder: '5321234567' },
  { code: '44', name: 'بريطانيا', placeholder: '7700900123' },
  { code: '1', name: 'أمريكا', placeholder: '2025550123' },
]

const SORTED_CODES = COUNTRIES.map(c => c.code).sort((a, b) => b.length - a.length)

const props = withDefaults(defineProps<{
  modelValue?: string | null
  placeholder?: string
  defaultCountry?: string
  disabled?: boolean
}>(), {
  modelValue: '',
  placeholder: '',
  defaultCountry: '967',
  disabled: false,
})

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void
}>()

const countryCode = ref(props.defaultCountry || '967')
const localNumber = ref('')

const toAsciiDigits = (val: string): string =>
  val
    .replace(/[٠-٩]/g, d => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)))
    .replace(/[۰-۹]/g, d => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))

const parseIncoming = (rawVal?: string | null) => {
  const raw = toAsciiDigits(String(rawVal || '')).trim()
  if (!raw) {
    localNumber.value = ''
    return
  }

  let digits = raw.replace(/\D/g, '')
  if ((raw.startsWith('+') || raw.startsWith('00')) && digits.startsWith('00')) {
    digits = digits.slice(2)
  }

  const matched = SORTED_CODES.find(c => digits.startsWith(c) && digits.length >= c.length + 7)
  if (matched) {
    countryCode.value = matched
    localNumber.value = digits.slice(matched.length).replace(/^0+/, '')
    return
  }

  localNumber.value = digits.replace(/^0+/, '')
}

watch(
  () => props.modelValue,
  (val) => {
    const cleanIncoming = toAsciiDigits(String(val || '')).replace(/\D/g, '')
    if (cleanIncoming !== fullFormatted.value) {
      parseIncoming(val)
    }
  },
  { immediate: true }
)

const activePlaceholder = computed(() => {
  if (props.placeholder) return props.placeholder
  return COUNTRIES.find(c => c.code === countryCode.value)?.placeholder || '771234567'
})

const fullFormatted = computed(() => {
  const cleanLocal = localNumber.value.replace(/\D/g, '').replace(/^0+/, '')
  if (!cleanLocal) return ''
  return `${countryCode.value}${cleanLocal}`
})

const emitCurrent = () => {
  emit('update:modelValue', fullFormatted.value)
}

const onLocalInput = () => {
  const raw = toAsciiDigits(localNumber.value).trim()
  const hasIntl = raw.startsWith('+') || raw.startsWith('00')
  let digits = raw.replace(/\D/g, '')

  if (hasIntl && digits.startsWith('00')) {
    digits = digits.slice(2)
  }

  if (hasIntl && digits.length >= 6) {
    const matched = SORTED_CODES.find(c => digits.startsWith(c))
    if (matched) {
      countryCode.value = matched
      localNumber.value = digits.slice(matched.length).replace(/^0+/, '')
      emitCurrent()
      return
    }
  }

  if (digits.startsWith(countryCode.value) && digits.length >= countryCode.value.length + 7) {
    digits = digits.slice(countryCode.value.length)
  }

  localNumber.value = digits
  emitCurrent()
}

const onCountryChange = () => {
  emitCurrent()
}
</script>
