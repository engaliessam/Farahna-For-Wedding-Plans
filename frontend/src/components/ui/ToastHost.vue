<script setup>
import { toastState } from '@/lib/toast'
</script>

<template>
  <div class="pointer-events-none fixed inset-x-0 bottom-5 z-[60] flex flex-col items-center gap-2 px-4">
    <transition-group name="toast">
      <div v-for="t in toastState.items" :key="t.id"
        class="pointer-events-auto rounded-pill bg-ink-900 px-4 py-2 text-[13px] font-semibold text-white shadow-3">
        {{ t.message }}
      </div>
    </transition-group>
  </div>
</template>

<style scoped>
.toast-enter-active, .toast-leave-active { transition: opacity .2s ease, transform .2s ease; }
.toast-enter-from, .toast-leave-to { opacity: 0; transform: translateY(8px); }
</style>
