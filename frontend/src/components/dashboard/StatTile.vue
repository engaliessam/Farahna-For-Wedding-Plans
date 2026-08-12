<script setup>
defineProps({
  label: String,
  value: [String, Number],
  delta: { type: String, default: '' },
  sub: { type: String, default: '' },
})
</script>

<template>
  <div class="rounded-md border border-line-200 bg-surface-100 p-4">
    <p class="text-[12px] font-semibold uppercase tracking-wide text-ink-500">{{ label }}</p>
    <p class="mt-1 font-display text-h2 font-bold text-ink-900">{{ value }}</p>
    <p v-if="delta" class="mt-1 text-[13px] font-semibold text-success">{{ delta }}</p>
    <p v-else-if="sub" class="mt-1 text-[13px] text-ink-500">{{ sub }}</p>
  </div>
</template>
