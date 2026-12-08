<script setup>
import { onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useDiscoveryStore } from '@/stores/discovery'
import { arabicCount } from '@/i18n'
import api from '@/services/api'
import SvgIcon from '@/components/ui/SvgIcon.vue'

const store = useDiscoveryStore()
const route = useRoute()
const router = useRouter()
const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)

const cats = [
  ['hall', 'Halls', 'قاعات', '/halls', 'hall'],
  ['photography', 'Photographers', 'مصوّرون', '/photographers', 'camera'],
  ['dress', 'Dresses', 'فساتين', '/dress-stores', 'dress'],
  ['makeup', 'Makeup', 'مكياج', '/makeup', 'makeup'],
]
const sorts = [
  ['recommended', 'Recommended', 'المقترح'],
  ['rating', 'Top rated', 'الأعلى تقييماً'],
  ['price', 'Price: low to high', 'السعر: من الأقل'],
  ['-price', 'Price: high to low', 'السعر: من الأعلى'],
  ['newest', 'Newest', 'الأحدث'],
]
const budgets = [10000, 25000, 50000, 100000, 200000]
const guestOptions = [100, 200, 300, 500, 800]
const areas = ref([])
const showFilters = ref(false)
const today = new Date().toISOString().slice(0, 10)

onMounted(async () => {
  try {
    const { data } = await api.get('/geo/areas')
    areas.value = data.data || []
  } catch {
    areas.value = []
  }
})

// Every change goes through the URL; DiscoveryView reloads results from it.
function apply() {
  router.replace({ path: route.path, query: store.toQuery() })
}
let timer = null
const searchText = ref(store.q)
watch(() => store.q, (value) => { if (value !== searchText.value) searchText.value = value })
watch(searchText, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    if (value === store.q) return
    store.q = value
    apply()
  }, 400)
})
function searchNow() {
  clearTimeout(timer)
  store.q = searchText.value
  apply()
}
function clearFilters() {
  store.area_id = ''
  store.price_max = ''
  store.guests = ''
  store.available_on = ''
  apply()
}
const areaName = (a) => (locale.value === 'ar' ? a.name_ar : a.name_en)
const money = (n) => Number(n).toLocaleString(locale.value === 'ar' ? 'ar-EG' : 'en-US')
const resultWord = (n) => (locale.value === 'ar' ? arabicCount(n, 'نتيجة', 'نتيجتان', 'نتائج', 'نتيجة') : (Number(n) === 1 ? 'result' : 'results'))
</script>

<template>
  <div>
    <!-- category tabs -->
    <div class="flex gap-2 overflow-x-auto pb-1 sm:flex-wrap sm:gap-2.5">
      <RouterLink v-for="c in cats" :key="c[0]" :to="{ path: c[3], query: store.q ? { q: store.q } : {} }"
        :class="['inline-flex shrink-0 items-center gap-2 rounded-pill border px-4 py-2.5 text-[14px] font-semibold transition',
                 store.category === c[0]
                   ? 'border-primary-500 bg-primary-500 text-white shadow-1'
                   : 'border-line-200 bg-surface-100 text-ink-500 hover:-translate-y-0.5 hover:border-primary-500 hover:text-primary-700']">
        <SvgIcon :name="c[4]" :size="17" />{{ L(c[1], c[2]) }}
      </RouterLink>
    </div>

    <!-- toolbar -->
    <div class="sticky top-[60px] z-30 mt-3 border-b border-line-200 bg-surface-050/90 py-3 backdrop-blur sm:top-[64px]">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex w-full min-w-0 items-center gap-3 sm:w-auto sm:flex-1">
          <form class="relative min-w-0 flex-1 sm:max-w-[16rem]" role="search" @submit.prevent="searchNow">
            <SvgIcon name="search" :size="15" class="pointer-events-none absolute top-1/2 -translate-y-1/2 text-ink-300" style="inset-inline-start: 12px;" />
            <input v-model="searchText" type="search" enterkeyhint="search"
              :aria-label="L('Search by name or district', 'ابحثي بالاسم أو الحي')"
              :placeholder="L('Search by name or district…', 'ابحثي بالاسم أو الحي…')"
              class="w-full rounded-pill border border-line-200 bg-surface-100 py-2 pe-3 ps-9 text-[13px] text-ink-900" />
          </form>
          <span class="shrink-0 text-[14px] text-ink-500" aria-live="polite">
            <template v-if="!store.loading">
              <b class="text-ink-900">{{ store.total }}</b> {{ resultWord(store.total) }}
            </template>
          </span>
        </div>
        <div class="flex items-center gap-2">
          <button type="button" @click="showFilters = !showFilters" :aria-expanded="showFilters"
            class="inline-flex items-center gap-1.5 rounded-pill border px-3 py-2 text-[13px] font-semibold"
            :class="store.activeFilterCount ? 'border-primary-500 bg-primary-050 text-primary-700' : 'border-line-200 bg-surface-100 text-ink-700'">
            <SvgIcon name="sliders" :size="15" />{{ L('Filters', 'فلاتر') }}<span v-if="store.activeFilterCount"> ({{ store.activeFilterCount }})</span>
          </button>
          <div class="relative">
            <select v-model="store.sort" @change="apply" :aria-label="L('Sort', 'الترتيب')"
              class="appearance-none rounded-pill border border-line-200 bg-surface-100 py-2 pe-8 ps-3 text-[13px] font-semibold text-ink-900">
              <option v-for="s in sorts" :key="s[0]" :value="s[0]">{{ L(s[1], s[2]) }}</option>
            </select>
            <SvgIcon name="chevD" :size="14" class="pointer-events-none absolute top-1/2 -translate-y-1/2 text-ink-300" style="inset-inline-end: 10px;" />
          </div>
          <div class="flex rounded-pill bg-primary-050 p-1">
            <button @click="store.view = 'grid'; apply()" :aria-label="L('Grid', 'شبكة')"
              :class="['flex items-center gap-1.5 rounded-pill px-2.5 py-1.5 text-[13px] font-semibold transition', store.view === 'grid' ? 'bg-surface-100 text-primary-700 shadow-1' : 'text-ink-500']">
              <SvgIcon name="grid" :size="16" /><span class="hidden sm:inline">{{ L('Grid', 'شبكة') }}</span>
            </button>
            <button @click="store.view = 'map'; apply()" :aria-label="L('Map', 'خريطة')"
              :class="['flex items-center gap-1.5 rounded-pill px-2.5 py-1.5 text-[13px] font-semibold transition', store.view === 'map' ? 'bg-surface-100 text-primary-700 shadow-1' : 'text-ink-500']">
              <SvgIcon name="map" :size="16" /><span class="hidden sm:inline">{{ L('Map', 'خريطة') }}</span>
            </button>
          </div>
        </div>
      </div>

      <!-- filters -->
      <div v-if="showFilters || store.activeFilterCount" class="mt-3 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-end">
        <label class="block text-[12px] font-semibold text-ink-500">{{ L('District', 'الحي') }}
          <select v-model="store.area_id" @change="apply" class="mt-1 block w-full rounded-pill border border-line-200 bg-surface-100 px-3 py-2 text-[13px] text-ink-900 sm:w-40">
            <option value="">{{ L('All of Mansoura', 'كل المنصورة') }}</option>
            <option v-for="a in areas" :key="a.id" :value="String(a.id)">{{ areaName(a) }}</option>
          </select>
        </label>
        <label class="block text-[12px] font-semibold text-ink-500">{{ L('Budget up to', 'الميزانية لحد') }}
          <select v-model="store.price_max" @change="apply" class="mt-1 block w-full rounded-pill border border-line-200 bg-surface-100 px-3 py-2 text-[13px] text-ink-900 sm:w-40">
            <option value="">{{ L('Any budget', 'أي ميزانية') }}</option>
            <option v-for="b in budgets" :key="b" :value="String(b)">{{ L('EGP', 'ج.م') }} {{ money(b) }}</option>
          </select>
        </label>
        <label v-if="store.category === 'hall'" class="block text-[12px] font-semibold text-ink-500">{{ L('Guests', 'عدد المعازيم') }}
          <select v-model="store.guests" @change="apply" class="mt-1 block w-full rounded-pill border border-line-200 bg-surface-100 px-3 py-2 text-[13px] text-ink-900 sm:w-36">
            <option value="">{{ L('Any size', 'أي عدد') }}</option>
            <option v-for="g in guestOptions" :key="g" :value="String(g)">{{ money(g) }}+</option>
          </select>
        </label>
        <label class="block text-[12px] font-semibold text-ink-500">{{ L('Free on', 'متاح يوم') }}
          <input v-model="store.available_on" @change="apply" type="date" :min="today" class="mt-1 block w-full rounded-pill border border-line-200 bg-surface-100 px-3 py-1.5 text-[13px] text-ink-900 sm:w-40" />
        </label>
        <button v-if="store.activeFilterCount" type="button" @click="clearFilters" class="col-span-2 rounded-pill px-3 py-2 text-[13px] font-semibold text-ink-500 hover:text-danger sm:col-span-1">{{ L('Clear filters', 'مسح الفلاتر') }}</button>
      </div>
    </div>
  </div>
</template>
