<template>
  <component
    :is="to ? NuxtLinkComponent : 'div'"
    :to="to"
    class="group flex items-center justify-between gap-4 rounded-2xl border border-slate-200/80 bg-white p-5 transition-colors duration-150 hover:border-slate-300"
    :class="{ 'cursor-pointer': Boolean(to) }"
  >
    <div class="min-w-0 flex-1 text-start">
      <p class="truncate text-xs font-semibold text-slate-500">{{ label }}</p>
      <div class="mt-1.5 flex items-baseline gap-2">
        <span class="tabular-nums text-2xl font-extrabold tracking-tight text-[#181A1F] sm:text-[26px]">{{ value }}</span>
        <span v-if="unit" class="text-xs font-semibold text-slate-500">{{ unit }}</span>
      </div>
      <div v-if="subtext || (dots && dots.length)" class="mt-2.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-medium text-slate-500">
        <template v-if="dots && dots.length">
          <span v-for="(dot, i) in dots" :key="i" class="inline-flex items-center gap-1.5 tabular-nums text-slate-600">
            <span class="h-1.5 w-1.5 shrink-0 rounded-full" :style="{ backgroundColor: dot.color }"></span>
            <span>{{ dot.label }}</span>
          </span>
        </template>
        <span v-else>{{ subtext }}</span>
      </div>
    </div>

    <div
      class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border transition-colors duration-150"
      :class="iconBoxClass"
    >
      <slot name="icon" />
    </div>
  </component>
</template>

<script setup lang="ts">
const NuxtLinkComponent = resolveComponent('NuxtLink')

const props = withDefaults(defineProps<{
  label: string
  value: string | number
  unit?: string
  subtext?: string
  dots?: Array<{ label: string; color: string }>
  tone?: 'amber' | 'sky' | 'emerald' | 'indigo' | 'teal' | 'rose' | 'slate'
  to?: string
}>(), {
  unit: '',
  subtext: '',
  dots: () => [],
  tone: 'slate',
  to: '',
})

const iconBoxClass = computed(() => {
  if (props.tone === 'emerald') {
    return 'border-emerald-200/80 bg-emerald-50/80 text-emerald-700 group-hover:bg-emerald-100/70'
  }
  return 'border-slate-200/70 bg-slate-50 text-slate-600 group-hover:border-emerald-200 group-hover:bg-emerald-50/60 group-hover:text-emerald-700'
})
</script>
