<script setup>
import BaseButton from '@/components/ui/BaseButton.vue'
defineProps({ pkg: { type: Object, required: true } })
defineEmits(['select'])
const fmt = (n) => Number(n).toLocaleString()
</script>

<template>
  <div class="flex flex-col rounded-md border border-line-200 bg-surface-100 p-5 shadow-1">
    <h4 class="text-h4 font-semibold text-ink-900">{{ pkg.name }}</h4>
    <p class="mt-1 text-h3 font-bold text-primary-700">EGP {{ fmt(pkg.price) }}</p>
    <span class="mt-3 inline-block w-fit rounded-pill bg-primary-100 px-3 py-1 text-[13px] font-semibold text-primary-700">{{ pkg.slot }}</span>
    <p class="mt-3 flex-1 text-[13px] text-ink-500">{{ pkg.inclusions }}</p>
    <BaseButton variant="secondary" block class="mt-4" @click="$emit('select', pkg)">Request this tier</BaseButton>
  </div>
</template>
