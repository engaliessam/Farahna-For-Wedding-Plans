<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useCompareStore } from '@/stores/compare'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import { coverFor, categoryImage } from '@/data/images'
import { getVendor } from '@/services/data'
import { absoluteUrl, copyText, whatsappShare, nativeShare } from '@/lib/share'
import { toast } from '@/lib/toast'
import { hasReliableRating } from '@/lib/rating'

const compare = useCompareStore()
const route = useRoute()
const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
const loadError = ref('')

// A shared shortlist link (/compare?v=slug1,slug2) hydrates the comparison.
onMounted(async () => {
  const slugs = String(route.query.v || '').split(',').map((s) => s.trim()).filter(Boolean).slice(0, 4)
  if (slugs.length) {
    const responses = await Promise.allSettled(slugs.map((slug) => getVendor(slug)))
    const list = responses.filter((response) => response.status === 'fulfilled').map((response) => response.value)
    if (list.length) compare.replace(list)
    if (list.length !== slugs.length) loadError.value = L('Some shared vendors are no longer available.', 'بعض مقدمي الخدمات في الرابط لم يعودوا متاحين.')
    return
  }
  // Saved selections hold list-card data only; refresh them for capacity and packages.
  if (compare.items.length) {
    const responses = await Promise.allSettled(compare.items.map((item) => getVendor(item.slug)))
    const fresh = responses.filter((response) => response.status === 'fulfilled').map((response) => response.value)
    if (fresh.length) compare.replace(fresh)
  }
})

async function shareShortlist() {
  const slugs = compare.items.map((v) => v.slug).join(',')
  const url = absoluteUrl(`/compare?v=${slugs}`)
  const text = L(`My Farahna shortlist (${compare.count} vendors)`, `قائمتي على فرحنا (${compare.count})`)
  if (await nativeShare({ title: 'Farahna shortlist', text, url })) return
  await copyText(url)
  whatsappShare(text, url)
  toast(L('Link copied — share it with family', 'تم نسخ الرابط'))
}

const CAT = {
  hall: { en: 'Wedding Halls', ar: 'قاعات أفراح' },
  makeup: { en: 'Makeup Artists', ar: 'خبيرات تجميل' },
  photography: { en: 'Photographers', ar: 'مصوّرون' },
  dress: { en: 'Wedding Dresses', ar: 'فساتين زفاف' },
}
const typeOf = (v) => v.type || v.category?.slug || 'hall'
const catLabel = (v) => (CAT[typeOf(v)] || CAT.hall)[locale.value]
const money = (p) => L('EGP ', 'ج.م ') + (Number(p) || 0).toLocaleString()
const onErr = (e, v) => { e.target.src = categoryImage(v) }

const cheapest = computed(() => {
  let best = null
  for (const v of compare.items) if (best === null || Number(v.price_from) < Number(best.price_from)) best = v
  return best?.slug
})
const topRated = computed(() => {
  let best = null
  for (const v of compare.items) if (hasReliableRating(v) && (best === null || Number(v.rating) > Number(best.rating))) best = v
  return best?.slug
})

const cols = computed(() => `160px repeat(${compare.count}, minmax(190px, 1fr))`)
const rows = [
  { key: 'price', label: ['Starting price', 'السعر يبدأ من'], val: (v) => money(v.price_from), best: (v) => v.slug === cheapest.value },
  { key: 'rating', label: ['Rating', 'التقييم'], val: (v) => (hasReliableRating(v) ? Number(v.rating).toFixed(1) + ' ★' : L('New', 'جديد')), best: (v) => v.slug === topRated.value },
  { key: 'reviews', label: ['Reviews', 'التقييمات'], val: (v) => v.reviews_count ?? 0 },
  { key: 'capacity', label: ['Seated guests', 'عدد الجلوس'], val: (v) => (Number(v.venue?.seated_capacity) ? Number(v.venue.seated_capacity).toLocaleString() : '—') },
  { key: 'packages', label: ['Packages', 'الباقات'], val: (v) => (Array.isArray(v.packages) && v.packages.length ? v.packages.length : '—') },
  { key: 'area', label: ['District', 'الحي'], val: (v) => (locale.value === 'ar' && v.area_ar) || v.area || '—' },
  { key: 'verified', label: ['Verified', 'موثّق'], val: (v) => (v.is_verified ? '✓' : '—') },
]
</script>

<template>
  <section class="py-2">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 class="font-display text-h1 font-semibold text-ink-900">{{ L('Side by side', 'مقارنة جنباً إلى جنب') }}</h1>
        <p class="mt-1 text-ink-500">{{ L('Pick winners across what matters most', 'اختاري الأفضل في ما يهمّك') }}</p>
      </div>
      <button v-if="compare.count >= 2" @click="shareShortlist"
        class="inline-flex items-center gap-2 rounded-pill bg-primary-700 px-4 py-2 text-[14px] font-semibold text-white transition hover:bg-primary-900">
        <SvgIcon name="share" :size="16" />{{ L('Share shortlist', 'مشاركة القائمة') }}
      </button>
    </div>

    <div v-if="loadError" class="mb-5 rounded-md border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">
      {{ loadError }}
    </div>

    <!-- empty -->
    <div v-if="compare.count === 0" class="py-20 text-center">
      <div class="mx-auto grid h-20 w-20 place-items-center rounded-pill bg-primary-050 text-primary-500">
        <SvgIcon name="plus" :size="30" />
      </div>
      <h3 class="mt-4 font-display text-h3 font-semibold text-ink-900">{{ L('Nothing to compare yet', 'لا يوجد ما تقارنينه بعد') }}</h3>
      <p class="mt-1 text-ink-500">{{ L('Add 2–4 vendors from Discover to see them side by side.', 'أضيفي ٢ إلى ٤ من صفحة الاكتشاف لمقارنتهم.') }}</p>
      <RouterLink to="/halls" class="mt-5 inline-block rounded-pill bg-primary-700 px-6 py-2.5 font-semibold text-white transition hover:bg-primary-900">
        {{ L('Browse vendors', 'تصفّحي') }}
      </RouterLink>
    </div>

    <!-- table -->
    <div v-else class="overflow-x-auto pb-4">
      <div class="min-w-[640px]" :style="{ display: 'grid', gridTemplateColumns: cols }">
        <!-- header: vendor columns -->
        <div></div>
        <div v-for="v in compare.items" :key="v.slug" class="border-b border-line-200 p-3">
          <div class="relative overflow-hidden rounded-md">
            <img :src="coverFor(v)" :alt="v.business_name" @error="(e) => onErr(e, v)" class="aspect-[4/3] w-full object-cover" />
            <button @click="compare.remove(v.slug)"
              class="absolute top-2 grid h-7 w-7 place-items-center rounded-pill bg-surface-100/90 text-ink-700 shadow-1 hover:text-danger"
              style="inset-inline-end: 8px;"><SvgIcon name="x" :size="14" /></button>
          </div>
          <div class="mt-2 text-[11px] font-bold uppercase tracking-wider text-primary-700">{{ catLabel(v) }}</div>
          <h3 class="font-display text-[1.15rem] font-semibold leading-tight text-ink-900">{{ v.business_name }}</h3>
          <RouterLink :to="`/vendor/${v.slug}`"
            class="mt-2 inline-block rounded-pill border border-line-200 px-3 py-1.5 text-[12px] font-semibold text-primary-700 hover:border-primary-500">
            {{ L('View profile', 'عرض الملف') }}
          </RouterLink>
        </div>

        <!-- comparison rows -->
        <template v-for="row in rows" :key="row.key">
          <div class="flex items-center border-b border-line-200 p-3 text-[13px] font-semibold uppercase tracking-wide text-ink-500">{{ L(row.label[0], row.label[1]) }}</div>
          <div v-for="v in compare.items" :key="v.slug + row.key"
            class="flex items-center gap-2 border-b border-line-200 p-3 text-[15px] text-ink-900">
            <span :class="row.best && row.best(v) ? 'font-bold text-primary-700' : ''">{{ row.val(v) }}</span>
            <span v-if="row.best && row.best(v)" class="badge badge-popular"><SvgIcon name="spark" :size="11" />{{ L('Best', 'الأفضل') }}</span>
          </div>
        </template>
      </div>
    </div>
  </section>
</template>
