<script setup>
import { computed } from 'vue'
/* RatingStars — maps to Figma Rating/Stars (display). Half-star supported. */
const props = defineProps({
  value: { type: Number, default: 0 },
  count: { type: Number, default: null },
  size: { type: String, default: 'md' }, // sm | md | lg
})
const px = { sm: 14, md: 18, lg: 22 }
const full = computed(() => Math.floor(props.value))
const half = computed(() => props.value - full.value >= 0.5)
</script>

<template>
  <span class="inline-flex items-center gap-1" :aria-label="`${value} out of 5`">
    <span class="inline-flex" :style="{ fontSize: px[size] + 'px', color: 'var(--color-secondary-500)' }">
      <template v-for="i in 5" :key="i">
        <span v-if="i <= full">★</span>
        <span v-else-if="i === full + 1 && half">⯨</span>
        <span v-else style="color: var(--color-ink-300)">★</span>
      </template>
    </span>
    <span class="text-ink-500 text-[13px]">
      {{ value.toFixed(1) }}<span v-if="count !== null"> ({{ count }})</span>
    </span>
  </span>
</template>
