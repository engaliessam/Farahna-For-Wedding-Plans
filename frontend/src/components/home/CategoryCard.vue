<script setup>
import { computed } from 'vue'
import { img } from '@/data/images'
import { useI18n } from 'vue-i18n'
import { arabicCount } from '@/i18n'
const props = defineProps({ category: { type: Object, required: true } })
const link = computed(() => {
  const m = { hall: 'halls', makeup: 'makeup', photography: 'photographers', dress: 'dress-stores' }
  return '/' + (m[props.category.slug] || 'halls')
})
const { locale } = useI18n()
const countLabel = computed(() => {
  const n = Number(props.category.count) || 0
  return locale.value === 'ar' ? `${n} ${arabicCount(n, 'مورّد', 'مورّدان', 'موردين', 'مورّد')}` : `${n} ${n === 1 ? 'listing' : 'listings'}`
})
const fallback = img('cat-hall')
const onErr = (e) => { if (!e.target.src.endsWith(fallback)) e.target.src = fallback }
</script>

<template>
  <RouterLink :to="link" class="group block overflow-hidden rounded-md shadow-1 transition hover:shadow-2">
    <div class="aspect-[4/3] overflow-hidden">
      <img :src="img(`cat-${category.slug}`)" :alt="category.label" @error="onErr" loading="lazy"
           class="h-full w-full object-cover transition duration-300 group-hover:scale-105" />
    </div>
    <div class="bg-surface-100 px-3 py-3 sm:px-4">
      <h3 class="text-h4 font-semibold text-ink-900">{{ category.label }}</h3>
      <p class="text-[13px] text-ink-500">{{ countLabel }}</p>
    </div>
  </RouterLink>
</template>
