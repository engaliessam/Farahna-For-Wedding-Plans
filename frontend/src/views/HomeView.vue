<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import HeroSearch from '@/components/home/HeroSearch.vue'
import CategoryCard from '@/components/home/CategoryCard.vue'
import HowItWorks from '@/components/home/HowItWorks.vue'
import VendorCard from '@/components/vendor/VendorCard.vue'
import api from '@/services/api'
import { getCategories, getVendors } from '@/services/data'

const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
const categories = ref([])
const vendors = ref([])
const areas = ref([])
const loadError = ref('')
onMounted(async () => {
  try {
    const [categoryResponse, vendorResponse] = await Promise.all([
      getCategories(),
      getVendors({ featured: 1, sort: 'recommended' }),
    ])
    categories.value = categoryResponse
    vendors.value = vendorResponse
  } catch (error) {
    loadError.value = error.response?.data?.message || L('Marketplace data is temporarily unavailable.', 'بيانات الموقع مش متاحة دلوقتي.')
  }
  try {
    const { data } = await api.get('/geo/areas')
    areas.value = data.data || []
  } catch {
    areas.value = []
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
      <h2 class="text-h2 font-semibold text-ink-900">{{ L('Browse by category', 'تصفّحي حسب الفئة') }}</h2>
      <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <CategoryCard v-for="c in categories" :key="c.slug" :category="c" />
      </div>
    </section>

    <section v-if="featured.length">
      <h2 class="text-h2 font-semibold text-ink-900">{{ L('Featured this season', 'مميّزين الموسم ده') }}</h2>
      <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <RouterLink v-for="v in featured" :key="v.id" :to="`/vendor/${v.slug}`">
          <VendorCard :vendor="v" />
        </RouterLink>
      </div>
    </section>

    <section v-if="areas.length">
      <h2 class="text-h2 font-semibold text-ink-900">{{ L('Mansoura districts', 'أحياء المنصورة') }}</h2>
      <div class="mt-5 flex flex-wrap gap-2">
        <RouterLink v-for="a in areas" :key="a.id" :to="{ path: '/halls', query: { area_id: String(a.id) } }"
          class="rounded-pill bg-primary-100 px-4 py-2 text-[14px] font-semibold text-primary-700 hover:bg-primary-50">{{ L(a.name_en, a.name_ar) }}</RouterLink>
      </div>
    </section>

    <HowItWorks />
  </div>
</template>
