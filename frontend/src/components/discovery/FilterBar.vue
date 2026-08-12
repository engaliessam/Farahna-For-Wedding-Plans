<script setup>
import { useDiscoveryStore } from '@/stores/discovery'
import { useI18n } from 'vue-i18n'
import SvgIcon from '@/components/ui/SvgIcon.vue'

const store = useDiscoveryStore()
const { locale } = useI18n()

const cats = [
  ['hall', 'Halls', 'قاعات', '/halls', 'hall'],
  ['photography', 'Photographers', 'مصوّرون', '/photographers', 'camera'],
  ['dress', 'Dresses', 'فساتين', '/dress-stores', 'dress'],
  ['makeup', 'Makeup', 'مكياج', '/makeup', 'makeup'],
]
const sorts = [
  ['recommended', 'Recommended', 'موصى به'],
  ['rating', 'Top rated', 'الأعلى تقييماً'],
  ['price', 'Price: low to high', 'السعر: تصاعدي'],
  ['-price', 'Price: high to low', 'السعر: تنازلي'],
  ['newest', 'Newest', 'الأحدث'],
]
const onSort = (e) => { store.sort = e.target.value; store.load() }
const onSearch = () => store.load()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
</script>

<template>
  <div>
    <!-- category tabs -->
    <div class="flex flex-wrap gap-2.5">
      <RouterLink v-for="c in cats" :key="c[0]" :to="c[3]"
        :class="['inline-flex items-center gap-2 rounded-pill border px-4 py-2.5 text-[14px] font-semibold transition',
                 store.category === c[0]
                   ? 'border-primary-500 bg-primary-500 text-white shadow-1'
                   : 'border-line-200 bg-surface-100 text-ink-500 hover:-translate-y-0.5 hover:border-primary-500 hover:text-primary-700']">
        <SvgIcon :name="c[4]" :size="17" />{{ L(c[1], c[2]) }}
      </RouterLink>
    </div>

    <!-- toolbar -->
    <div class="sticky top-[64px] z-30 mt-3 flex flex-wrap items-center justify-between gap-3 border-b border-line-200 bg-surface-050/85 py-3 backdrop-blur">
      <div class="flex items-center gap-3">
        <div class="relative">
          <SvgIcon name="search" :size="15" class="pointer-events-none absolute top-1/2 -translate-y-1/2 text-ink-300" style="inset-inline-start: 12px;" />
          <input v-model="store.q" @keyup.enter="onSearch" @search="onSearch" type="search"
            :placeholder="L('Search by name or area…', 'ابحثي بالاسم أو المنطقة…')"
            class="w-48 rounded-pill border border-line-200 bg-surface-100 py-2 pe-3 ps-9 text-[13px] text-ink-900 sm:w-56" />
        </div>
        <span class="text-[14px] text-ink-500">
          <template v-if="!store.loading">
            <b class="text-ink-900">{{ store.total }}</b> {{ L('results', 'نتيجة') }}<span v-if="!store.live" class="text-ink-300"> · {{ L('demo data', 'بيانات تجريبية') }}</span>
          </template>
        </span>
      </div>
      <div class="flex items-center gap-3">
        <div class="relative">
          <select :value="store.sort" @change="onSort"
            class="appearance-none rounded-pill border border-line-200 bg-surface-100 py-2 pe-9 ps-4 text-[13px] font-semibold text-ink-900">
            <option v-for="s in sorts" :key="s[0]" :value="s[0]">{{ L(s[1], s[2]) }}</option>
          </select>
          <SvgIcon name="chevD" :size="14" class="pointer-events-none absolute top-1/2 -translate-y-1/2 text-ink-300" style="inset-inline-end: 12px;" />
        </div>
        <div class="flex rounded-pill bg-primary-050 p-1">
          <button @click="store.view = 'grid'"
            :class="['flex items-center gap-1.5 rounded-pill px-3 py-1.5 text-[13px] font-semibold transition', store.view === 'grid' ? 'bg-surface-100 text-primary-700 shadow-1' : 'text-ink-500']">
            <SvgIcon name="grid" :size="16" />{{ L('Grid', 'شبكة') }}
          </button>
          <button @click="store.view = 'map'"
            :class="['flex items-center gap-1.5 rounded-pill px-3 py-1.5 text-[13px] font-semibold transition', store.view === 'map' ? 'bg-surface-100 text-primary-700 shadow-1' : 'text-ink-500']">
            <SvgIcon name="map" :size="16" />{{ L('Map', 'خريطة') }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
