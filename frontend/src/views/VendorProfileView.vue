<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import BaseButton from '@/components/ui/BaseButton.vue'
import RatingStars from '@/components/ui/RatingStars.vue'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import PackageCard from '@/components/vendor/PackageCard.vue'
import InquiryFlow from '@/components/inquiry/InquiryFlow.vue'
import { getVendorBySlug } from '@/data/mock'
import { getVendor, getVendorContact } from '@/services/data'
import { coverFor } from '@/data/images'
import { whatsappUrl } from '@/lib/contact'
import { useFavouritesStore } from '@/stores/favourites'
import { toast } from '@/lib/toast'
import { track } from '@/lib/analytics'
import { absoluteUrl, copyText, whatsappShare, nativeShare } from '@/lib/share'

const route = useRoute()
const favourites = useFavouritesStore()
// Mock for instant paint, then hydrate from the API (`GET /vendors/:slug`).
const v = ref(getVendorBySlug(route.params.slug))
async function load(slug) {
  v.value = (await getVendor(slug)).data
  track('vendor_view', { vendor_id: v.value?.id, slug })
}
onMounted(() => load(route.params.slug))
watch(() => route.params.slug, load)

const showInquiry = ref(false)
const selectedPackage = ref(null)
function openInquiry(pkg = null) {
  selectedPackage.value = pkg ? pkg.id : null
  showInquiry.value = true
  track('inquiry_started', { vendor_id: v.value?.id })
}

const saved = computed(() => favourites.has(v.value?.slug || route.params.slug))
function toggleSave() {
  favourites.toggle(v.value?.slug || route.params.slug)
  toast(saved.value ? 'Saved to favourites' : 'Removed from favourites')
}
async function openWhatsapp() {
  try {
    const contact = await getVendorContact(v.value.id)
    const url = whatsappUrl(contact, `Hi ${v.value?.business_name}, I found you on Farahna and I'd like to ask about my wedding.`)
    if (url) window.open(url, '_blank', 'noopener')
    else toast('No WhatsApp number listed for this vendor')
  } catch {
    toast('WhatsApp unlocks after you accept a quote or make a protected payment')
  }
}
async function shareVendor() {
  const url = absoluteUrl(`/vendor/${v.value?.slug || route.params.slug}`)
  const text = `Check out ${v.value?.business_name} on Farahna`
  if (await nativeShare({ title: v.value?.business_name, text, url })) return
  await copyText(url)
  whatsappShare(text, url)
  toast('Link copied — share it with family')
}

const fmt = (n) => Number(n).toLocaleString()
const specs = computed(() => {
  const d = v.value.venue
  if (!d) return []
  return [
    ['Area', `${fmt(d.total_area_sqm)} m²`],
    ['Seated', `${d.seated_capacity} guests`],
    ['Setting', d.setting_type],
    ['Availability', d.daytime_available && d.evening_available ? 'Day & Evening' : d.evening_available ? 'Evening' : 'Daytime'],
    ['Parking', `${d.parking_capacity}${d.valet_parking ? ' + valet' : ''}`],
  ]
})
</script>

<template>
  <article class="space-y-10">
    <!-- cover -->
    <div class="relative h-72 overflow-hidden rounded-lg bg-primary-50">
      <img :src="coverFor(v)" :alt="v.business_name" class="h-full w-full object-cover" />
      <div class="absolute left-4 top-4 flex gap-2">
        <span v-if="v.is_featured" class="rounded-pill bg-secondary-500 px-3 py-1 text-[12px] font-semibold text-white">★ Featured</span>
        <span v-if="v.is_verified" class="rounded-pill bg-surface-100 px-3 py-1 text-[12px] font-semibold text-info">✔ Verified</span>
      </div>
    </div>

    <!-- header -->
    <header class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="font-display text-[34px] font-bold text-ink-900">{{ v.business_name }}</h1>
        <p class="mt-1 text-[15px] text-ink-500">{{ v.area }}<span v-if="v.governorate"> · {{ v.governorate }}</span></p>
        <div class="mt-2"><RatingStars :value="Number(v.rating)" :count="v.reviews_count" /></div>
      </div>
      <div class="flex gap-2">
        <BaseButton @click="openInquiry()">Inquire now</BaseButton>
        <BaseButton variant="secondary" @click="openWhatsapp">Unlock WhatsApp</BaseButton>
        <BaseButton variant="ghost" @click="toggleSave">{{ saved ? 'Saved ✓' : 'Save' }}</BaseButton>
        <BaseButton variant="ghost" @click="shareVendor">Share</BaseButton>
      </div>
    </header>

    <!-- trust strip -->
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
      <div class="flex items-start gap-3 rounded-md border border-line-200 bg-surface-100 p-4">
        <SvgIcon name="check" :size="20" class="mt-0.5 shrink-0 text-info" />
        <div><p class="text-[14px] font-semibold text-ink-900">Verified vendor</p><p class="text-[13px] text-ink-500">ID &amp; business details checked by Farahna.</p></div>
      </div>
      <div class="flex items-start gap-3 rounded-md border border-line-200 bg-surface-100 p-4">
        <SvgIcon name="shield" :size="20" class="mt-0.5 shrink-0 text-primary-700" />
        <div><p class="text-[14px] font-semibold text-ink-900">Deposit protection</p><p class="text-[13px] text-ink-500">Your deposit is held safely until your event day.</p></div>
      </div>
      <div class="flex items-start gap-3 rounded-md border border-line-200 bg-surface-100 p-4">
        <SvgIcon name="star" :size="20" class="mt-0.5 shrink-0 text-secondary-500" />
        <div><p class="text-[14px] font-semibold text-ink-900">Real reviews</p><p class="text-[13px] text-ink-500">Only from couples with a completed booking.</p></div>
      </div>
    </div>

    <!-- key specs (halls) -->
    <div v-if="specs.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
      <div v-for="s in specs" :key="s[0]" class="rounded-md border border-line-200 bg-surface-100 p-4">
        <p class="text-[11px] font-semibold uppercase tracking-wide text-warning">{{ s[0] }}</p>
        <p class="mt-1 text-h4 font-semibold text-ink-900">{{ s[1] }}</p>
      </div>
    </div>

    <!-- spaces & setting (halls only) -->
    <section v-if="v.venue">
      <h2 class="text-h2 font-semibold text-ink-900">Spaces &amp; setting</h2>
      <p class="mt-3 max-w-3xl text-[15px] text-ink-700">{{ v.description }}</p>
      <p class="mt-5 text-[12px] font-semibold uppercase tracking-wide text-ink-500">Furniture</p>
      <p class="mt-1 text-[15px] text-ink-700">{{ v.venue.chairs_count }} chairs · {{ v.venue.tables_count }} tables · {{ v.venue.furniture_style }}</p>
      <p class="mt-4 text-[12px] font-semibold uppercase tracking-wide text-ink-500">Lighting</p>
      <div class="mt-2 flex flex-wrap gap-2">
        <span v-for="l in v.lighting" :key="l" class="rounded-pill bg-primary-100 px-3 py-1.5 text-[13px] font-semibold text-primary-700">{{ l }}</span>
      </div>
      <p class="mt-4 text-[12px] font-semibold uppercase tracking-wide text-ink-500">Amenities</p>
      <div class="mt-2 flex flex-wrap gap-2">
        <span v-for="a in v.amenities" :key="a" class="rounded-pill border border-line-200 px-3 py-1.5 text-[13px] text-ink-700">{{ a }}</span>
      </div>
    </section>

    <!-- services & pricing (makeup / photography / dress) -->
    <section v-if="v.services && v.services.length">
      <h2 class="text-h2 font-semibold text-ink-900">Services &amp; pricing</h2>
      <p v-if="v.experience" class="mt-1 text-[14px] text-ink-500">{{ v.experience }}</p>
      <p v-if="v.description" class="mt-3 max-w-3xl text-[15px] text-ink-700">{{ v.description }}</p>
      <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div v-for="s in v.services" :key="s.id" class="flex items-center justify-between rounded-md border border-line-200 bg-surface-100 p-4">
          <span class="font-medium text-ink-900">{{ s.name }}</span>
          <span class="font-semibold text-primary-700">EGP {{ fmt(s.base_price) }}</span>
        </div>
      </div>
    </section>

    <!-- reservation tiers (halls) -->
    <section v-if="v.packages.length">
      <h2 class="text-h2 font-semibold text-ink-900">Reservation tiers &amp; pricing</h2>
      <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <PackageCard v-for="p in v.packages" :key="p.id" :pkg="p" @select="openInquiry" />
      </div>
    </section>

    <!-- F&B -->
    <section v-if="v.fnb.length">
      <h2 class="text-h2 font-semibold text-ink-900">Food &amp; beverage</h2>
      <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-2">
        <div v-for="f in v.fnb" :key="f.id" class="rounded-md border border-line-200 bg-surface-100 p-5">
          <h4 class="text-h4 font-semibold text-ink-900">{{ f.name }}</h4>
          <p class="mt-1 text-h4 font-bold text-primary-700">EGP {{ fmt(f.price_per_person) }} / person</p>
          <p class="mt-2 text-[13px] text-ink-500">{{ f.detail }}</p>
        </div>
      </div>
    </section>

    <!-- reviews -->
    <section v-if="v.reviews.length">
      <h2 class="text-h2 font-semibold text-ink-900">Reviews</h2>
      <div class="mt-3 flex items-center gap-3">
        <span class="font-display text-[40px] font-bold text-secondary-500">{{ v.rating }}</span>
        <RatingStars :value="Number(v.rating)" :count="v.reviews_count" />
      </div>
      <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-2">
        <div v-for="r in v.reviews" :key="r.id" class="rounded-md border border-line-200 bg-surface-100 p-5">
          <div class="flex items-center justify-between">
            <span class="font-semibold text-ink-900">{{ r.name }}</span>
            <RatingStars :value="r.rating" size="sm" />
          </div>
          <span v-if="r.is_verified" class="mt-1 inline-flex items-center gap-1 rounded-pill px-2 py-0.5 text-[11px] font-semibold"
            :style="{ color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' }">
            <SvgIcon name="check" :size="11" />Verified booking
          </span>
          <p class="mt-2 font-semibold text-primary-700">{{ r.title }}</p>
          <p class="mt-1 text-[14px] text-ink-500">{{ r.comment }}</p>
        </div>
      </div>
    </section>

    <InquiryFlow v-if="showInquiry" :vendor="v" :packages="v.packages" :initial-package-id="selectedPackage" @close="showInquiry = false" />
  </article>
</template>
