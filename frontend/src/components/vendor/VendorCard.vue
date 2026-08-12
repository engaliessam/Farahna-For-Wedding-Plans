<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import { coverFor, categoryImage } from '@/data/images'
import { useCompareStore } from '@/stores/compare'

const props = defineProps({
  vendor: { type: Object, required: true },
  featured: { type: Boolean, default: false },
})
const { t, locale } = useI18n()
const compare = useCompareStore()

const CAT = {
  hall: { en: 'Wedding Halls', ar: 'قاعات أفراح' },
  makeup: { en: 'Makeup Artists', ar: 'خبيرات تجميل' },
  photography: { en: 'Photographers', ar: 'مصوّرون' },
  dress: { en: 'Wedding Dresses', ar: 'فساتين زفاف' },
}
const UNIT = {
  hall: { en: '/ event', ar: '/ مناسبة' },
  makeup: { en: '/ look', ar: '/ إطلالة' },
  photography: { en: '/ day', ar: '/ يوم' },
  dress: { en: '/ rental', ar: '/ إيجار' },
}
const TINTS = ['blush', 'sand', 'mauve', 'sage', 'rose']
const CAP = { hall: 'venue', photography: 'portfolio', dress: 'gown', makeup: 'look' }

const type = computed(() => props.vendor.type || props.vendor.category?.slug || 'hall')
const catLabel = computed(() => (CAT[type.value] || CAT.hall)[locale.value])
const unit = computed(() => (UNIT[type.value] || UNIT.hall)[locale.value])
const cover = computed(() => coverFor(props.vendor))
const isFallback = computed(() => cover.value.includes('/img/cat-'))
const tint = computed(() => TINTS[Math.abs(Number(props.vendor.id) || 0) % TINTS.length])
const cap = computed(() => CAP[type.value] || 'look')
const onErr = (e) => { e.target.src = categoryImage(props.vendor) }

const availability = computed(() => props.vendor?.venue?.availability_status)
const availClass = computed(() => ({
  available: 'text-[color:var(--avail-available-fg)] bg-[color:var(--avail-available-bg)]',
  limited: 'text-[color:var(--avail-limited-fg)] bg-[color:var(--avail-limited-bg)]',
  booked: 'text-[color:var(--avail-booked-fg)] bg-[color:var(--avail-booked-bg)]',
}[availability.value]))

const ratingNum = computed(() => Number(props.vendor.rating) || 0)
const price = computed(() => Number(props.vendor.price_from) || 0)
const inCompare = computed(() => compare.has(props.vendor.slug))
const toggleCompare = () => compare.toggle(props.vendor)
</script>

<template>
  <article
    class="group relative overflow-hidden rounded-lg border border-line-200 bg-surface-100 shadow-1 transition hover:-translate-y-0.5 hover:shadow-2"
    :class="inCompare && 'ring-1 ring-primary-500'">
    <div class="relative aspect-[4/3] overflow-hidden">
      <img v-if="!isFallback" :src="cover" :alt="vendor.business_name" @error="onErr" loading="lazy"
        class="h-full w-full object-cover transition duration-300 group-hover:scale-105" />
      <div v-else :class="['ph h-full w-full', 'tint-' + tint]"><span class="ph-cap">{{ cap }} · 01</span></div>

      <div class="absolute top-3" style="inset-inline-start: 12px;">
        <span v-if="vendor.is_sponsored" class="badge bg-ink-900 text-white">
          {{ vendor.sponsorship_label || 'Sponsored' }}
        </span>
        <span v-if="vendor.is_featured || featured" class="badge badge-popular">
          <SvgIcon name="spark" :size="12" />{{ locale === 'ar' ? 'الأكثر طلباً' : 'Popular' }}
        </span>
      </div>

      <button class="cmp-toggle absolute top-2.5" style="inset-inline-end: 10px;"
        :class="inCompare && 'on'" @click.stop.prevent="toggleCompare" :aria-pressed="inCompare"
        :title="inCompare ? 'Added to compare' : 'Add to compare'">
        <SvgIcon :name="inCompare ? 'check' : 'plus'" :size="15" />
      </button>
    </div>

    <div class="p-4">
      <div class="text-[11px] font-bold uppercase tracking-wider text-primary-700">{{ catLabel }}</div>
      <div class="flex items-start justify-between gap-2">
        <h3 class="font-display text-[1.3rem] font-semibold leading-tight text-ink-900">{{ vendor.business_name }}</h3>
        <span v-if="vendor.is_verified" class="badge badge-verified mt-1 shrink-0">
          <SvgIcon name="check" :size="11" />{{ locale === 'ar' ? 'موثّق' : 'Verified' }}
        </span>
      </div>

      <div v-if="ratingNum > 0" class="mt-1.5 flex items-center gap-1.5 text-[13px]">
        <span class="inline-flex items-center gap-1 font-bold text-secondary-500"><SvgIcon name="star" :size="13" />{{ ratingNum.toFixed(1) }}</span>
        <span class="text-ink-300">·</span>
        <span class="text-ink-500">{{ vendor.reviews_count }} {{ t('vendor.reviews') }}</span>
      </div>
      <div v-else class="mt-1.5 text-[13px] text-ink-300">{{ locale === 'ar' ? 'جديد' : 'New' }}</div>

      <div class="mt-1 flex items-center gap-1.5 text-[13px] text-ink-500">
        <SvgIcon name="pin" :size="13" /> {{ vendor.area }}
      </div>

      <div class="mt-3 flex items-end justify-between gap-2">
        <div class="flex flex-col leading-tight">
          <span class="text-[11px] text-ink-300">{{ t('vendor.from') }}</span>
          <b class="text-[1.05rem] font-bold text-ink-900">EGP {{ price.toLocaleString() }}</b>
          <span class="text-[11px] text-ink-300">{{ unit }}</span>
        </div>
        <span v-if="availability" :class="['rounded-pill px-2.5 py-1 text-[11px] font-semibold', availClass]">{{ t(`availability.${availability}`) }}</span>
      </div>
    </div>
  </article>
</template>
