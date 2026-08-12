<script setup>
/* BaseButton — maps to Figma Button/* (Deliverable 1 §4.1, Code Connect §10.4). */
defineProps({
  variant: { type: String, default: 'primary' }, // primary | secondary | ghost | danger
  size: { type: String, default: 'md' },          // sm | md | lg
  block: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
})
const variants = {
  primary: 'bg-primary-700 text-white hover:bg-primary-500',
  secondary: 'bg-primary-100 text-primary-700 hover:bg-primary-50',
  ghost: 'bg-transparent text-primary-700 hover:bg-primary-50',
  danger: 'bg-danger text-white hover:opacity-90',
}
const sizes = { sm: 'h-8 px-3 text-[13px]', md: 'h-10 px-4 text-sm', lg: 'h-12 px-6 text-base' }
</script>

<template>
  <button
    :class="[
      'inline-flex items-center justify-center gap-2 rounded-pill font-semibold transition',
      variants[variant], sizes[size], block && 'w-full',
      (disabled || loading) && 'opacity-50 cursor-not-allowed',
    ]"
    :disabled="disabled || loading"
  >
    <span v-if="loading" class="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" />
    <slot />
  </button>
</template>
