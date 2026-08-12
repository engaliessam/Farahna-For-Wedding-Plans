<script setup>
import { useRoute } from 'vue-router'
import TheNav from '@/components/layout/TheNav.vue'
import TheFooter from '@/components/layout/TheFooter.vue'
import CompareBar from '@/components/compare/CompareBar.vue'
import ToastHost from '@/components/ui/ToastHost.vue'

const route = useRoute()
</script>

<template>
  <!-- Dashboards use their own full-screen shell -->
  <RouterView v-if="route.meta.bare" />

  <div v-else class="flex min-h-screen flex-col">
    <TheNav />
    <main class="mx-auto w-full max-w-[1240px] flex-1 px-5 py-6">
      <RouterView />
    </main>
    <TheFooter />
    <CompareBar />
  </div>

  <ToastHost />
</template>
