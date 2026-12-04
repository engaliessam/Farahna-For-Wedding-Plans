<script setup>
import { onMounted, ref, watch } from 'vue'
import { getPublicAvailability } from '@/services/data'
import { useI18n } from 'vue-i18n'

const props = defineProps({ vendorSlug: { type: String, required: true } })
const emit = defineEmits(['select'])
const slots = ref([])
const loading = ref(true)
const selected = ref(null)
const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
const label = (slot) => ({ daytime: L('Daytime', 'نهاري'), evening: L('Evening', 'مسائي'), full_day: L('Full day', 'اليوم كله') }[slot] || slot)
const prettyDate = (date) => new Date(`${date}T12:00:00`).toLocaleDateString(locale.value === 'ar' ? 'ar-EG' : 'en-EG', { weekday: 'short', day: 'numeric', month: 'short' })
async function load() {
  loading.value = true
  try { slots.value = (await getPublicAvailability(props.vendorSlug)).slots || [] }
  catch { slots.value = [] }
  finally { loading.value = false }
}
function choose(slot) { selected.value = slot.id; emit('select', slot) }
onMounted(load)
watch(() => props.vendorSlug, load)
</script>

<template>
  <section class="rounded-lg border border-primary-100 bg-primary-050 p-5">
    <div class="flex flex-wrap items-end justify-between gap-2">
      <div><p class="text-[11px] font-semibold uppercase tracking-wide text-primary-700">{{ L('Live vendor calendar', 'مواعيد المورّد') }}</p><h2 class="mt-1 text-h2 font-semibold text-ink-900">{{ L('Pick an available time', 'اختاري ميعاد متاح') }}</h2></div>
      <span class="rounded-pill bg-surface-100 px-3 py-1 text-[12px] font-semibold text-success">{{ L('Updated by the vendor', 'بيحدّثها المورّد') }}</span>
    </div>
    <p v-if="loading" class="mt-4 text-[14px] text-ink-500">{{ L('Checking free times…', 'بنشوف المواعيد الفاضية…') }}</p>
    <div v-else-if="slots.length" class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
      <button v-for="slot in slots.slice(0, 16)" :key="slot.id" class="rounded-md border bg-surface-100 p-3 text-start transition" :class="selected === slot.id ? 'border-primary-700 ring-2 ring-primary-100' : 'border-line-200 hover:border-primary-300'" @click="choose(slot)">
        <span class="block text-[13px] font-semibold text-ink-900">{{ prettyDate(slot.date) }}</span>
        <span class="mt-1 block text-[12px] text-primary-700">{{ label(slot.time_slot) }} · <span dir="ltr">{{ slot.starts_at }}–{{ slot.ends_at }}</span></span>
        <span v-if="slot.price_override" class="mt-1 block text-[11px] text-ink-500">{{ L('EGP', 'ج.م') }} {{ Number(slot.price_override).toLocaleString() }}</span>
      </button>
    </div>
    <p v-else class="mt-4 rounded-md bg-surface-100 p-4 text-[14px] text-ink-500">{{ L('No public times have been published yet. You can still send an inquiry with your date.', 'المورّد لسه منزّلش مواعيد. تقدري برضه تبعتي استفسار بالتاريخ اللي عايزاه.') }}</p>
  </section>
</template>
