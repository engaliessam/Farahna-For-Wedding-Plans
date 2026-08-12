<script setup>
import { ref, computed, onMounted } from 'vue'
import HeroSearch from '@/components/home/HeroSearch.vue'
import CategoryCard from '@/components/home/CategoryCard.vue'
import HowItWorks from '@/components/home/HowItWorks.vue'
import VendorCard from '@/components/vendor/VendorCard.vue'
import { categories as mockCats, vendors as mockVendors, popularAreas } from '@/data/mock'
import { demoDataEnabled, getCategories, getVendors } from '@/services/data'

// Render instantly from mock, then hydrate from the API if it's available.
const categories = ref(demoDataEnabled ? mockCats : [])
const vendors = ref(demoDataEnabled ? mockVendors : [])
const loadError = ref('')
onMounted(async () => {
  try {
    const [categoryResponse, vendorResponse] = await Promise.all([
      getCategories(),
      getVendors({ category: 'hall', featured: true }),
    ])
    categories.value = categoryResponse.data
    vendors.value = vendorResponse.data
  } catch (error) {
    loadError.value = error.response?.data?.message || 'Marketplace data is temporarily unavailable.'
  }
})
const featured = computed(() => vendors.value.filter((v) => v.is_featured).slice(0, 3))
</script>

<template>
  <div class="space-y-14">
    <HeroSearch />

    <div v-if="loadError" class="rounded-md border border-danger/30 bg-danger/5 px-4 py-3 text-[14px] text-danger" role="alert">
      {{ loadError }}
    </div>

    <section>
      <h2 class="text-h2 font-semibold text-ink-900">Browse by category</h2>
      <div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <CategoryCard v-for="c in categories" :key="c.slug" :category="c" />
      </div>
    </section>

    <section>
      <h2 class="text-h2 font-semibold text-ink-900">Featured this season</h2>
      <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <RouterLink v-for="v in featured" :key="v.id" :to="`/vendor/${v.slug}`">
          <VendorCard :vendor="v" />
        </RouterLink>
      </div>
    </section>

    <section>
      <h2 class="text-h2 font-semibold text-ink-900">Popular areas</h2>
      <div class="mt-5 flex flex-wrap gap-2">
        <RouterLink v-for="a in popularAreas" :key="a" to="/halls"
          class="rounded-pill bg-primary-100 px-4 py-2 text-[14px] font-semibold text-primary-700 hover:bg-primary-50">{{ a }}</RouterLink>
      </div>
    </section>

    <HowItWorks />
  </div>
</template>
