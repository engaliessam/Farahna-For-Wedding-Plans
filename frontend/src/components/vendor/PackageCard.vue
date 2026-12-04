<script setup>
import { computed } from 'vue'
import { useL } from '@/i18n'
import BaseButton from '@/components/ui/BaseButton.vue'

const props = defineProps({ pkg: { type: Object, required: true } })
defineEmits(['select'])
const L = useL()
const fmt = (n) => Number(n).toLocaleString()

// Inclusions arrive as an array; older rows may hold a JSON string or a
// comma/new-line separated string. Always show a clean bullet list.
const inclusions = computed(() => {
  let value = props.pkg.inclusions
  if (typeof value === 'string') {
    try { value = JSON.parse(value) } catch { value = value.split(/\r?\n|,/) }
  }
  return (Array.isArray(value) ? value : []).map((item) => String(item).trim()).filter(Boolean)
})
const slotLabel = computed(() => ({
  daytime: L('Daytime', 'نهاري'),
  evening: L('Evening', 'مسائي'),
  full_day: L('Full day', 'اليوم كله'),
}[props.pkg.time_slot] || null))
const priceSuffix = computed(() => ({
  per_person: L('/ person', '/ للفرد'),
  per_hour: L('/ hour', '/ للساعة'),
  starting_at: L('starting price', 'سعر يبدأ من'),
}[props.pkg.price_type] || ''))
</script>

<template>
  <div class="flex flex-col rounded-md border border-line-200 bg-surface-100 p-5 shadow-1">
    <h4 class="text-h4 font-semibold text-ink-900">{{ pkg.name }}</h4>
    <p class="mt-1 text-h3 font-bold text-primary-700">{{ L('EGP', 'ج.م') }} {{ fmt(pkg.price) }} <span v-if="priceSuffix" class="text-[13px] font-semibold text-ink-500">{{ priceSuffix }}</span></p>
    <div class="mt-3 flex flex-wrap gap-2">
      <span v-if="slotLabel" class="inline-block w-fit rounded-pill bg-primary-100 px-3 py-1 text-[13px] font-semibold text-primary-700">{{ slotLabel }}</span>
      <span v-if="pkg.capacity_included" class="inline-block w-fit rounded-pill bg-primary-050 px-3 py-1 text-[13px] font-semibold text-ink-700">{{ L('Up to', 'لحد') }} {{ fmt(pkg.capacity_included) }} {{ L('guests', 'معزوم') }}</span>
      <span v-if="pkg.duration_hours" class="inline-block w-fit rounded-pill bg-primary-050 px-3 py-1 text-[13px] font-semibold text-ink-700">{{ Number(pkg.duration_hours) }} {{ L('hours', 'ساعات') }}</span>
    </div>
    <p v-if="pkg.description" class="mt-3 text-[13px] text-ink-700">{{ pkg.description }}</p>
    <ul v-if="inclusions.length" class="mt-3 flex-1 list-disc space-y-1 ps-5 text-[13px] text-ink-500">
      <li v-for="item in inclusions" :key="item">{{ item }}</li>
    </ul>
    <div v-else class="flex-1" />
    <BaseButton variant="secondary" block class="mt-4" @click="$emit('select', pkg)">{{ L('Request this package', 'اطلبي الباقة دي') }}</BaseButton>
  </div>
</template>
