<script setup>
import { onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useDiscoveryStore } from '@/stores/discovery'
import FilterBar from '@/components/discovery/FilterBar.vue'
import MapPanel from '@/components/discovery/MapPanel.vue'
import VendorCard from '@/components/vendor/VendorCard.vue'
import { track } from '@/lib/analytics'

const route = useRoute()
const store = useDiscoveryStore()
const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)

const ROUTE_CAT = { halls: 'hall', makeup: 'makeup', photographers: 'photography', 'dress-stores': 'dress' }
const labels = {
  hall: ['wedding halls', 'قاعات الأفراح'],
  makeup: ['makeup artists', 'خبيرات التجميل'],
  photography: ['photographers', 'المصوّرين'],
  dress: ['dress stores', 'محلات الفساتين'],
}
const sync = () => {
  if (route.name !== 'category') return
  store.category = ROUTE_CAT[route.params.category] || 'hall'
  store.fromQuery(route.query)
  store.load()
  track('discovery_view', { category: store.category, q: store.q })
}

// Switching grid/map only changes ?view, so it must not refetch the results.
const searchKey = () => {
  const rest = { ...route.query }
  delete rest.view
  return JSON.stringify([route.params.category, rest])
}
onMounted(sync)
watch(searchKey, sync)
watch(() => route.query.view, (view) => { store.view = view === 'map' ? 'map' : 'grid' })
</script>

<template>
  <section class="pt-2">
    <FilterBar />

    <div v-if="store.error" class="mt-5 rounded-md border border-danger/30 bg-danger/5 px-4 py-3 text-[14px] text-danger" role="alert">
      {{ store.error }}
    </div>

    <!-- loading -->
    <div v-if="store.loading" class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="i in 6" :key="i" class="h-80 animate-pulse rounded-lg bg-primary-050" />
    </div>

    <!-- empty -->
    <div v-else-if="!store.results.length" class="py-20 text-center">
      <div class="mx-auto grid h-20 w-20 place-items-center rounded-pill bg-primary-050 text-primary-500">
        <svg viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.2-3.2" /></svg>
      </div>
      <h3 class="mt-4 font-display text-h3 font-semibold text-ink-900">{{ L('No matches', 'لا توجد نتائج') }}</h3>
      <p class="mt-1 text-ink-500">{{ L('Try another district or category, or clear the filters.', 'جرّبي حي أو فئة تانية، أو امسحي الفلاتر.') }}</p>
    </div>

    <!-- map view -->
    <div v-else-if="store.view === 'map'" class="mt-5 grid grid-cols-1 gap-6 lg:grid-cols-2">
      <div class="flex flex-col gap-4">
        <RouterLink v-for="v in store.results" :key="v.id" :to="`/vendor/${v.slug}`">
          <VendorCard :vendor="v" />
        </RouterLink>
      </div>
      <div class="lg:sticky lg:top-[124px] lg:self-start">
        <MapPanel :vendors="store.results" />
      </div>
    </div>

    <!-- grid view -->
    <div v-else class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
      <RouterLink v-for="v in store.results" :key="v.id" :to="`/vendor/${v.slug}`">
        <VendorCard :vendor="v" />
      </RouterLink>
    </div>
  </section>
</template>
