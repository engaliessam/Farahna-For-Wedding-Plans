<script setup>
import { computed } from 'vue'
import { useL } from '@/i18n'

const props = defineProps({
  label: String,
  value: [String, Number],
  delta: { type: String, default: '' },
  sub: { type: String, default: '' },
})

// KPI labels come from the API in English; show Arabic for the known ones.
const AR = {
  'Profile views (30d)': 'مشاهدات الصفحة (30 يوم)',
  'Inquiries (30d)': 'الاستفسارات (30 يوم)',
  Conversion: 'نسبة التحويل',
  Rating: 'التقييم',
}
const L = useL()
const shownLabel = computed(() => L(props.label, AR[props.label] || props.label))
const shownSub = computed(() => {
  const reviews = /^(\d+) reviews?$/.exec(props.sub || '')
  return reviews ? L(props.sub, `${reviews[1]} تقييم`) : props.sub
})
</script>

<template>
  <div class="rounded-md border border-line-200 bg-surface-100 p-4">
    <p class="text-[12px] font-semibold uppercase tracking-wide text-ink-500">{{ shownLabel }}</p>
    <p class="mt-1 font-display text-h2 font-bold text-ink-900">{{ value }}</p>
    <p v-if="delta" class="mt-1 text-[13px] font-semibold text-success">{{ delta }}</p>
    <p v-else-if="shownSub" class="mt-1 text-[13px] text-ink-500">{{ shownSub }}</p>
  </div>
</template>
