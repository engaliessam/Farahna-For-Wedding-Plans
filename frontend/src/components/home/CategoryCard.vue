<script setup>
import { computed } from 'vue'
const props = defineProps({ category: { type: Object, required: true } })
const link = computed(() => {
  const m = { hall: 'halls', makeup: 'makeup', photography: 'photographers', dress: 'dress-stores' }
  return '/' + (m[props.category.slug] || 'halls')
})
const onErr = (e) => { e.target.src = '/img/cat-hall.jpg' }
</script>

<template>
  <RouterLink :to="link" class="group block overflow-hidden rounded-md shadow-1 transition hover:shadow-2">
    <div class="aspect-[4/3] overflow-hidden">
      <img :src="`/img/cat-${category.slug}.jpg`" :alt="category.label" @error="onErr" loading="lazy"
           class="h-full w-full object-cover transition duration-300 group-hover:scale-105" />
    </div>
    <div class="bg-surface-100 px-4 py-3">
      <h3 class="text-h4 font-semibold text-ink-900">{{ category.label }}</h3>
      <p class="text-[13px] text-ink-500">{{ category.count }} listings</p>
    </div>
  </RouterLink>
</template>
