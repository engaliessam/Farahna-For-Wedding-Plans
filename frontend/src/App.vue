<script setup>
import { useRoute } from 'vue-router'
import TheNav from '@/components/layout/TheNav.vue'
import TheFooter from '@/components/layout/TheFooter.vue'
import CompareBar from '@/components/compare/CompareBar.vue'
import ToastHost from '@/components/ui/ToastHost.vue'
import { useCompareStore } from '@/stores/compare'

const route = useRoute()
const compare = useCompareStore()
</script>

<template>
  <!-- Dashboards use their own full-screen shell -->
  <RouterView v-if="route.meta.bare" />

  <div v-else class="flex min-h-screen flex-col overflow-x-clip">
    <TheNav />
    <main class="mx-auto w-full min-w-0 max-w-[1240px] flex-1 px-4 py-6 sm:px-5"
      :class="compare.count && route.path !== '/compare' ? 'pb-28' : ''">
      <RouterView />
    </main>
    <TheFooter />
    <CompareBar />
  </div>

  <ToastHost />
</template>
