<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import { coverFor, categoryImage } from '@/data/images'
import { useCompareStore } from '@/stores/compare'
import { hasReliableRating } from '@/lib/rating'
import { arabicCount } from '@/i18n'

const props = defineProps({
  vendor: { type: Object, required: true },
  featured: { type: Boolean, default: false },
})
const { locale } = useI18n()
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

const type = computed(() => props.vendor.type || props.vendor.category?.slug || 'hall')
const catLabel = computed(() => (CAT[type.value] || CAT.hall)[locale.value])
const unit = computed(() => (UNIT[type.value] || UNIT.hall)[locale.value])
const cover = computed(() => coverFor(props.vendor))
const onErr = (e) => {
  const fallback = categoryImage(props.vendor)
  if (!e.target.src.endsWith(fallback)) e.target.src = fallback
}

const availability = computed(() => props.vendor?.venue?.availability_status)
const availClass = computed(() => ({
  available: 'text-[color:var(--avail-available-fg)] bg-[color:var(--avail-available-bg)]',
  limited: 'text-[color:var(--avail-limited-fg)] bg-[color:var(--avail-limited-bg)]',
  booked: 'text-[color:var(--avail-booked-fg)] bg-[color:var(--avail-booked-bg)]',
}[availability.value]))

const availabilityLabel = computed(() => ({ available: L('Available', 'متاح'), limited: L('Limited', 'محدود'), booked: L('Booked', 'محجوز') }[availability.value] || ''))
const ratingNum = computed(() => Number(props.vendor.rating) || 0)
const showRating = computed(() => hasReliableRating(props.vendor))
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
const areaLabel = computed(() => (locale.value === 'ar' && props.vendor.area_ar) || props.vendor.area)
const reviewsLabel = computed(() => {
  const n = Number(props.vendor.reviews_count) || 0
  return locale.value === 'ar' ? `${n} ${arabicCount(n, 'تقييم', 'تقييمان', 'تقييمات', 'تقييم')}` : `${n} ${n === 1 ? 'review' : 'reviews'}`
})
const price = computed(() => Number(props.vendor.price_from) || 0)
const inCompare = computed(() => compare.has(props.vendor.slug))
const toggleCompare = () => compare.toggle(props.vendor)
</script>

<template>
  <article
    class="group relative overflow-hidden rounded-lg border border-line-200 bg-surface-100 shadow-1 transition hover:-translate-y-0.5 hover:shadow-2"
    :class="inCompare && 'ring-1 ring-primary-500'">
    <div class="relative aspect-[4/3] overflow-hidden">
      <img :src="cover" :alt="vendor.business_name" @error="onErr" loading="lazy"
        class="h-full w-full object-cover transition duration-300 group-hover:scale-105" />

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
        :title="inCompare ? L('Added to compare', 'مضاف للمقارنة') : L('Add to compare', 'أضيفي للمقارنة')" :aria-label="inCompare ? L('Remove from compare', 'شيلي من المقارنة') : L('Add to compare', 'أضيفي للمقارنة')">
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

      <div v-if="showRating" class="mt-1.5 flex items-center gap-1.5 text-[13px]">
        <span class="inline-flex items-center gap-1 font-bold text-secondary-500"><SvgIcon name="star" :size="13" />{{ ratingNum.toFixed(1) }}</span>
        <span class="text-ink-300">·</span>
        <span class="text-ink-500">{{ reviewsLabel }}</span>
      </div>
      <div v-else class="mt-1.5 text-[13px] text-ink-300">{{ locale === 'ar' ? 'جديد' : 'New' }}</div>

      <div class="mt-1 flex items-center gap-1.5 text-[13px] text-ink-500">
        <SvgIcon name="pin" :size="13" /> {{ areaLabel }}
      </div>

      <div class="mt-3 flex items-end justify-between gap-2">
        <div class="flex flex-col leading-tight">
          <span class="text-[11px] text-ink-300">{{ L('from', 'يبدأ من') }}</span>
          <b class="text-[1.05rem] font-bold text-ink-900">{{ L('EGP', 'ج.م') }} {{ price.toLocaleString() }}</b>
          <span class="text-[11px] text-ink-300">{{ unit }}</span>
        </div>
        <span v-if="availability" :class="['rounded-pill px-2.5 py-1 text-[11px] font-semibold', availClass]">{{ availabilityLabel }}</span>
      </div>
    </div>
  </article>
</template>
