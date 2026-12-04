<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BaseButton from '@/components/ui/BaseButton.vue'
import RatingStars from '@/components/ui/RatingStars.vue'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import PackageCard from '@/components/vendor/PackageCard.vue'
import AvailabilityPicker from '@/components/vendor/AvailabilityPicker.vue'
import InquiryFlow from '@/components/inquiry/InquiryFlow.vue'
import ReviewSummary from '@/components/ai/ReviewSummary.vue'
import TryOnModal from '@/components/ai/TryOnModal.vue'
import { getAiStatus } from '@/services/ai'
import { getVendor, getVendorContact } from '@/services/data'
import { coverFor } from '@/data/images'
import { whatsappUrl } from '@/lib/contact'
import { useFavouritesStore } from '@/stores/favourites'
import { toast } from '@/lib/toast'
import { track } from '@/lib/analytics'
import { absoluteUrl, copyText, whatsappShare, nativeShare } from '@/lib/share'
import { useAuthStore } from '@/stores/auth'
import { useI18n } from 'vue-i18n'
import { arabicCount } from '@/i18n'
import { hasReliableRating } from '@/lib/rating'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const favourites = useFavouritesStore()
const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
const emptyVendor = () => ({
  id: null, business_name: '', slug: '', area: '', governorate: '', rating: 0,
  reviews_count: 0, packages: [], services: [], fnb: [], reviews: [], media: [], venue: null,
})
const v = ref(emptyVendor())
const loading = ref(true)
const loadError = ref('')
async function load(slug) {
  loading.value = true
  loadError.value = ''
  try {
    v.value = await getVendor(slug)
    track('vendor_view', { vendor_id: v.value?.id, slug })
  } catch (exception) {
    v.value = emptyVendor()
    loadError.value = exception.response?.status === 404 ? 'not-found' : 'failed'
  } finally {
    loading.value = false
  }
}
onMounted(() => {
  load(route.params.slug)
  if (auth.isAuthenticated && auth.role === 'customer') favourites.hydrate().catch(() => {})
})
watch(() => route.params.slug, load)

const showInquiry = ref(false)
const unlockingContact = ref(false)
const selectedPackage = ref(null)
const selectedDate = ref('')
const selectedTimeSlot = ref('evening')
function openInquiry(pkg = null) {
  if (!auth.isAuthenticated) {
    router.push({ name: 'login', query: { redirect: route.fullPath } })
    return
  }
  if (auth.role !== 'customer') {
    toast(L('Only customer accounts can send inquiries.', 'الاستفسارات متاحة لحسابات العرسان بس.'), 'error')
    return
  }
  if (!auth.user?.phone_verified) {
    toast(L('Verify your phone number before sending an inquiry.', 'أكّدي رقم موبايلك الأول قبل ما تبعتي استفسار.'), 'error')
    return
  }
  selectedPackage.value = pkg ? pkg.id : null
  showInquiry.value = true
  track('inquiry_started', { vendor_id: v.value?.id })
}
function selectAvailability(slot) {
  selectedDate.value = slot.date
  selectedTimeSlot.value = slot.time_slot
  openInquiry()
}

const saved = computed(() => favourites.has(v.value))
async function toggleSave() {
  if (!auth.isAuthenticated) {
    await router.push({ name: 'login', query: { redirect: route.fullPath } })
    return
  }
  if (auth.role !== 'customer') {
    toast(L('Only customer accounts can save vendors.', 'الحفظ متاح لحسابات العرسان بس.'), 'error')
    return
  }

  try {
    const nowSaved = await favourites.toggle(v.value)
    toast(nowSaved ? L('Saved to favourites', 'اتحفظ في المفضّلة') : L('Removed from favourites', 'اتشال من المفضّلة'))
  } catch (exception) {
    toast(exception.response?.data?.message || exception.message || 'Favourites could not be updated.', 'error')
  }
}
async function openWhatsapp() {
  if (unlockingContact.value) return
  unlockingContact.value = true
  try {
    const contact = await getVendorContact(v.value.id, 'whatsapp')
    const url = whatsappUrl(contact, `Hi ${v.value?.business_name}, I found you on Farahna and I'd like to ask about my wedding.`)
    if (url) window.open(url, '_blank', 'noopener')
    else toast('No WhatsApp number is configured for this vendor.', 'error')
  } catch (exception) {
    const validation = Object.values(exception.response?.data?.errors || {}).flat().find(Boolean)
    const message = validation
      || (exception.response?.status === 429 ? 'Too many contact requests. Please wait a moment and retry.' : null)
      || (!exception.response ? 'Farahna could not be reached. Check your connection and try again.' : null)
      || exception.response?.data?.message
      || 'WhatsApp contact could not be unlocked. Please try again.'
    toast(message, 'error')
  } finally {
    unlockingContact.value = false
  }
}
async function shareVendor() {
  const url = absoluteUrl(`/vendor/${v.value?.slug || route.params.slug}`)
  const text = `Check out ${v.value?.business_name} on Farahna`
  if (await nativeShare({ title: v.value?.business_name, text, url })) return
  await copyText(url)
  whatsappShare(text, url)
  toast(L('Link copied. Share it with family', 'الرابط اتنسخ. ابعتيه للعيلة'))
}

const fmt = (n) => Number(n).toLocaleString()
const present = (value) => value !== null && value !== undefined && value !== '' && Number(value) > 0
const SETTING = {
  beachfront: ['Beachfront', 'على البحر'],
  garden: ['Garden', 'حديقة'],
  indoor_ballroom: ['Indoor ballroom', 'قاعة مغلقة'],
  rooftop: ['Rooftop', 'روف'],
  nile_view: ['Nile view', 'على النيل'],
  desert: ['Desert', 'صحراوي'],
  hotel: ['Hotel', 'فندق'],
  poolside: ['Poolside', 'جنب البيسين'],
}
const humanize = (value) => String(value || '').replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase())
const settingLabel = (value) => (SETTING[value] ? L(SETTING[value][0], SETTING[value][1]) : humanize(value))
const areaLabel = computed(() => (locale.value === 'ar' && v.value.area_ar) || v.value.area)
const governorateLabel = computed(() => (locale.value === 'ar' && v.value.governorate_ar) || v.value.governorate)
const showRating = computed(() => hasReliableRating(v.value))
const reviewsLabel = computed(() => {
  const n = Number(v.value.reviews_count) || 0
  return locale.value === 'ar' ? `${n} ${arabicCount(n, 'تقييم', 'تقييمان', 'تقييمات', 'تقييم')}` : `${n} ${n === 1 ? 'review' : 'reviews'}`
})
const gallery = computed(() => (v.value.media || []).filter((m) => m.content_url).slice(0, 8))

// Dress virtual try-on (AI_FEATURES.md #3): only for dress shops, only when the provider key is set.
const tryOnAvailable = ref(false)
const showTryOn = ref(false)
getAiStatus().then((s) => { tryOnAvailable.value = !!s.try_on }).catch(() => {})
const dressPhotos = computed(() => (v.value.media || []).filter((m) => m.type === 'image' && m.content_url))
const canTryOn = computed(() => tryOnAvailable.value && v.value.type === 'dress' && dressPhotos.value.length > 0)
function openTryOn() {
  if (!auth.isAuthenticated) {
    router.push({ name: 'login', query: { redirect: route.fullPath } })
    return
  }
  if (auth.role !== 'customer') {
    toast(L('Try-on is for customer accounts.', 'التجربة متاحة لحسابات العرسان بس.'), 'error')
    return
  }
  showTryOn.value = true
  track('try_on_opened', { vendor_id: v.value?.id })
}

// Only facts the venue actually filled in are shown; empty or zero values are hidden.
const specs = computed(() => {
  const d = v.value.venue
  if (!d) return []
  const rows = []
  if (present(d.seated_capacity)) rows.push([L('Seated', 'جلوس'), `${fmt(d.seated_capacity)} ${L('guests', 'معزوم')}`])
  if (present(d.standing_capacity)) rows.push([L('Standing', 'وقوف'), `${fmt(d.standing_capacity)} ${L('guests', 'معزوم')}`])
  if (present(d.total_area_sqm)) rows.push([L('Area', 'المساحة'), `${fmt(d.total_area_sqm)} ${L('m²', 'م²')}`])
  if (d.setting_type) rows.push([L('Setting', 'النوع'), settingLabel(d.setting_type)])
  if (d.daytime_available || d.evening_available) {
    rows.push([L('Times', 'المواعيد'), d.daytime_available && d.evening_available ? L('Day & evening', 'نهاري ومسائي') : d.evening_available ? L('Evening', 'مسائي') : L('Daytime', 'نهاري')])
  }
  if (present(d.parking_capacity)) rows.push([L('Parking', 'الجراج'), `${fmt(d.parking_capacity)} ${L('cars', 'عربية')}${d.valet_parking ? L(' + valet', ' + فاليه') : ''}`])
  else if (d.valet_parking) rows.push([L('Parking', 'الجراج'), L('Valet', 'فاليه')])
  return rows
})
const furniture = computed(() => {
  const d = v.value.venue
  if (!d) return ''
  return [
    present(d.chairs_count) ? `${fmt(d.chairs_count)} ${L('chairs', 'كرسي')}` : '',
    present(d.tables_count) ? `${fmt(d.tables_count)} ${L('tables', 'ترابيزة')}` : '',
    d.furniture_style ? humanize(d.furniture_style) : '',
  ].filter(Boolean).join(' · ')
})
const lighting = computed(() => (v.value.venue?.lighting_options || []).map((item) => String(item).trim()).filter(Boolean).map(humanize))
const amenities = computed(() => (v.value.venue?.amenities || []).filter((a) => a && (a.name_en || a.name_ar)))
const features = computed(() => {
  const d = v.value.venue
  if (!d) return []
  return [
    [d.air_conditioned, L('Air conditioned', 'تكييف')],
    [d.has_stage, L('Stage', 'مسرح')],
    [d.has_sound_system, L('Sound system', 'ساوند سيستم')],
    [d.has_bridal_suite, L('Bridal room', 'غرفة للعروسة')],
    [d.generator_backup, L('Backup generator', 'مولّد كهربا')],
    [d.has_outdoor, L('Outdoor space', 'مكان مفتوح')],
  ].filter(([on]) => on).map(([, label]) => label)
})
const hasSpacesSection = computed(() => Boolean(v.value.description || furniture.value || lighting.value.length || amenities.value.length || features.value.length))
</script>

<template>
  <p v-if="loading" class="rounded-md border border-line-200 bg-white p-10 text-center text-sm text-ink-500">{{ L('Loading vendor profile…', 'بنحمّل صفحة المورّد…') }}</p>
  <div v-else-if="loadError" class="mx-auto max-w-lg py-12 text-center" role="alert">
    <h1 class="font-display text-h2 font-semibold text-ink-900">{{ loadError === 'not-found' ? L('This vendor isn’t available', 'المورّد ده مش متاح') : L('The vendor profile could not be loaded', 'مقدرناش نحمّل صفحة المورّد') }}</h1>
    <p class="mt-2 text-ink-500">{{ loadError === 'not-found' ? L('The link may be old, or the vendor is no longer listed.', 'ممكن الرابط قديم أو المورّد مبقاش موجود.') : L('Check your connection and try again.', 'اتأكدي من النت وجرّبي تاني.') }}</p>
    <RouterLink to="/halls" class="mt-5 inline-block rounded-pill bg-primary-700 px-6 py-2.5 font-semibold text-white hover:bg-primary-900">{{ L('Browse vendors', 'تصفّحي الموردين') }}</RouterLink>
  </div>
  <article v-else class="space-y-8 pb-20 sm:space-y-10 sm:pb-0">
    <!-- cover -->
    <div class="relative h-56 overflow-hidden rounded-lg bg-primary-50 sm:h-72">
      <img :src="coverFor(v)" :alt="v.business_name" class="h-full w-full object-cover" />
      <div class="absolute top-4 flex gap-2" style="inset-inline-start: 16px;">
        <span v-if="v.is_featured" class="rounded-pill bg-secondary-500 px-3 py-1 text-[12px] font-semibold text-white">★ {{ L('Featured', 'مميّز') }}</span>
        <span v-if="v.is_verified" class="rounded-pill bg-surface-100 px-3 py-1 text-[12px] font-semibold text-info">✔ {{ L('Verified', 'موثّق') }}</span>
      </div>
    </div>

    <!-- gallery -->
    <div v-if="gallery.length > 1" class="flex gap-3 overflow-x-auto pb-1">
      <img v-for="m in gallery" :key="m.id" :src="m.thumbnail_url || m.content_url" :alt="m.alt_text || v.business_name" loading="lazy" class="h-28 w-40 shrink-0 rounded-md object-cover sm:h-36 sm:w-52" />
    </div>
    <div v-if="canTryOn" class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-primary-100 bg-primary-050 p-4">
      <span class="text-[14px] text-ink-700">{{ L('See how these dresses look on you before you visit.', 'شوفي الفساتين دي عليكي قبل ما تروحي المحل.') }}</span>
      <button type="button" class="rounded-pill bg-primary-700 px-4 py-1.5 text-[13px] font-semibold text-white" @click="openTryOn">✦ {{ L('Try it on', 'جرّبيه عليكي') }}</button>
    </div>
    <TryOnModal v-if="showTryOn" :dresses="dressPhotos" :vendor-name="v.business_name" @close="showTryOn = false" />

    <!-- header -->
    <header class="flex flex-wrap items-start justify-between gap-4">
      <div class="min-w-0">
        <h1 class="font-display text-[28px] font-bold leading-tight text-ink-900 sm:text-[34px]">{{ v.business_name }}</h1>
        <p class="mt-1 text-[15px] text-ink-500">{{ areaLabel }}<span v-if="governorateLabel"> · {{ governorateLabel }}</span></p>
        <div class="mt-2">
          <RatingStars v-if="showRating" :value="Number(v.rating)" :count="v.reviews_count" />
          <span v-else class="inline-block rounded-pill bg-primary-050 px-3 py-1 text-[13px] font-semibold text-primary-700">{{ L('New on Farahna', 'جديد على فرحنا') }}</span>
        </div>
      </div>
      <div class="flex w-full flex-wrap gap-2 sm:w-auto">
        <BaseButton class="hidden sm:inline-flex" @click="openInquiry()">{{ L('Inquire now', 'استفسري الآن') }}</BaseButton>
        <BaseButton variant="secondary" :disabled="unlockingContact" @click="openWhatsapp">{{ unlockingContact ? L('Unlocking…', 'لحظة…') : L('WhatsApp', 'واتساب') }}</BaseButton>
        <BaseButton variant="ghost" :loading="favourites.isPending(v.id)" @click="toggleSave">{{ saved ? L('Saved ✓', 'محفوظ ✓') : L('Save', 'حفظ') }}</BaseButton>
        <BaseButton variant="ghost" @click="shareVendor">{{ L('Share', 'مشاركة') }}</BaseButton>
      </div>
    </header>

    <!-- trust strip -->
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
      <div v-if="v.is_verified" class="flex items-start gap-3 rounded-md border border-line-200 bg-surface-100 p-4">
        <SvgIcon name="check" :size="20" class="mt-0.5 shrink-0 text-info" />
        <div><p class="text-[14px] font-semibold text-ink-900">{{ L('Verified vendor', 'مورّد موثّق') }}</p><p class="text-[13px] text-ink-500">{{ L('ID & business details checked by Farahna.', 'فرحنا راجعت البطاقة وبيانات النشاط.') }}</p></div>
      </div>
      <div class="flex items-start gap-3 rounded-md border border-line-200 bg-surface-100 p-4">
        <SvgIcon name="shield" :size="20" class="mt-0.5 shrink-0 text-primary-700" />
        <div><p class="text-[14px] font-semibold text-ink-900">{{ L('Deposit protection', 'عربون محمي') }}</p><p class="text-[13px] text-ink-500">{{ L('Your deposit is held safely until your event day.', 'العربون بيفضل محفوظ لحد يوم المناسبة.') }}</p></div>
      </div>
      <div class="flex items-start gap-3 rounded-md border border-line-200 bg-surface-100 p-4">
        <SvgIcon name="star" :size="20" class="mt-0.5 shrink-0 text-secondary-500" />
        <div><p class="text-[14px] font-semibold text-ink-900">{{ L('Real reviews', 'تقييمات حقيقية') }}</p><p class="text-[13px] text-ink-500">{{ L('Only from couples with a completed booking.', 'من عرسان حجزوا فعلاً بس.') }}</p></div>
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
    <section v-if="v.venue && hasSpacesSection">
      <h2 class="text-h2 font-semibold text-ink-900">{{ L('About the venue', 'عن القاعة') }}</h2>
      <p v-if="v.description" class="mt-3 max-w-3xl text-[15px] text-ink-700">{{ v.description }}</p>
      <template v-if="features.length">
        <p class="mt-5 text-[12px] font-semibold uppercase tracking-wide text-ink-500">{{ L('Facilities', 'الإمكانيات') }}</p>
        <div class="mt-2 flex flex-wrap gap-2">
          <span v-for="f in features" :key="f" class="rounded-pill border border-line-200 px-3 py-1.5 text-[13px] text-ink-700">{{ f }}</span>
        </div>
      </template>
      <template v-if="furniture">
        <p class="mt-5 text-[12px] font-semibold uppercase tracking-wide text-ink-500">{{ L('Furniture', 'الفرش') }}</p>
        <p class="mt-1 text-[15px] text-ink-700">{{ furniture }}</p>
      </template>
      <template v-if="lighting.length">
        <p class="mt-4 text-[12px] font-semibold uppercase tracking-wide text-ink-500">{{ L('Lighting', 'الإضاءة') }}</p>
        <div class="mt-2 flex flex-wrap gap-2">
          <span v-for="l in lighting" :key="l" class="rounded-pill bg-primary-100 px-3 py-1.5 text-[13px] font-semibold text-primary-700">{{ l }}</span>
        </div>
      </template>
      <template v-if="amenities.length">
        <p class="mt-4 text-[12px] font-semibold uppercase tracking-wide text-ink-500">{{ L('Amenities', 'الخدمات') }}</p>
        <div class="mt-2 flex flex-wrap gap-2">
          <span v-for="a in amenities" :key="a.id" class="rounded-pill border border-line-200 px-3 py-1.5 text-[13px] text-ink-700">{{ L(a.name_en || a.name_ar, a.name_ar || a.name_en) }}<span v-if="a.value"> · {{ a.value }}</span></span>
        </div>
      </template>
    </section>

    <!-- services & pricing (makeup / photography / dress) -->
    <section v-if="v.services && v.services.length">
      <h2 class="text-h2 font-semibold text-ink-900">{{ L('Services & prices', 'الخدمات والأسعار') }}</h2>
      <p v-if="v.experience_years" class="mt-1 text-[14px] text-ink-500">{{ v.experience_years }} {{ L('years of experience', 'سنين خبرة') }}</p>
      <p v-if="v.description" class="mt-3 max-w-3xl text-[15px] text-ink-700">{{ v.description }}</p>
      <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div v-for="s in v.services" :key="s.id" class="flex items-center justify-between gap-3 rounded-md border border-line-200 bg-surface-100 p-4">
          <span class="font-medium text-ink-900">{{ s.name }}</span>
          <span class="shrink-0 font-semibold text-primary-700">{{ L('EGP', 'ج.م') }} {{ fmt(s.base_price) }}</span>
        </div>
      </div>
    </section>
    <section v-else-if="!v.venue && v.description">
      <h2 class="text-h2 font-semibold text-ink-900">{{ L('About', 'نبذة') }}</h2>
      <p class="mt-3 max-w-3xl text-[15px] text-ink-700">{{ v.description }}</p>
    </section>

    <AvailabilityPicker v-if="v.slug" :vendor-slug="v.slug" @select="selectAvailability" />

    <section v-if="v.packages?.length">
      <h2 class="text-h2 font-semibold text-ink-900">{{ L('Packages & prices', 'الباقات والأسعار') }}</h2>
      <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <PackageCard v-for="p in v.packages" :key="p.id" :pkg="p" @select="openInquiry" />
      </div>
    </section>

    <!-- F&B -->
    <section v-if="v.fnb?.length">
      <h2 class="text-h2 font-semibold text-ink-900">{{ L('Food & drinks', 'الأكل والمشروبات') }}</h2>
      <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-2">
        <div v-for="f in v.fnb" :key="f.id" class="rounded-md border border-line-200 bg-surface-100 p-5">
          <h4 class="text-h4 font-semibold text-ink-900">{{ f.name }}</h4>
          <p class="mt-1 text-h4 font-bold text-primary-700">{{ L('EGP', 'ج.م') }} {{ fmt(f.price_per_person) }} {{ L('/ person', '/ للفرد') }}</p>
          <p v-if="f.menu_description" class="mt-2 text-[13px] text-ink-500">{{ f.menu_description }}</p>
        </div>
      </div>
    </section>

    <!-- reviews -->
    <section v-if="v.reviews?.length">
      <h2 class="text-h2 font-semibold text-ink-900">{{ L('Reviews', 'التقييمات') }}</h2>
      <div v-if="showRating" class="mt-3 flex items-center gap-3">
        <span class="font-display text-[40px] font-bold text-secondary-500">{{ Number(v.rating).toFixed(1) }}</span>
        <RatingStars :value="Number(v.rating)" :count="v.reviews_count" />
      </div>
      <p v-else class="mt-2 text-[14px] text-ink-500">{{ reviewsLabel }}</p>
      <ReviewSummary :vendor-id="v.id" />
      <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-2">
        <div v-for="r in v.reviews" :key="r.id" class="rounded-md border border-line-200 bg-surface-100 p-5">
          <div class="flex items-center justify-between gap-2">
            <span class="font-semibold text-ink-900">{{ r.name }}</span>
            <RatingStars :value="Number(r.rating)" size="sm" />
          </div>
          <span v-if="r.is_verified" class="mt-1 inline-flex items-center gap-1 rounded-pill px-2 py-0.5 text-[11px] font-semibold"
            :style="{ color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' }">
            <SvgIcon name="check" :size="11" />{{ L('Verified booking', 'حجز مؤكَّد') }}
          </span>
          <p v-if="r.title" class="mt-2 font-semibold text-primary-700">{{ r.title }}</p>
          <p v-if="r.comment" class="mt-1 text-[14px] text-ink-500">{{ r.comment }}</p>
        </div>
      </div>
    </section>

    <!-- phone: the main action stays in reach -->
    <div class="fixed inset-x-0 bottom-0 z-40 flex items-center gap-3 border-t border-line-200 bg-surface-100/95 px-4 py-3 shadow-3 backdrop-blur sm:hidden">
      <div class="min-w-0 flex-1">
        <p class="truncate text-[13px] font-semibold text-ink-900">{{ v.business_name }}</p>
        <p v-if="Number(v.price_from)" class="text-[12px] text-ink-500">{{ L('from EGP', 'يبدأ من') }} {{ fmt(v.price_from) }}<span v-if="locale === 'ar'"> ج.م</span></p>
      </div>
      <BaseButton @click="openInquiry()">{{ L('Inquire now', 'استفسري الآن') }}</BaseButton>
    </div>

    <InquiryFlow v-if="showInquiry" :vendor="v" :packages="v.packages" :initial-package-id="selectedPackage" :initial-date="selectedDate" :initial-time-slot="selectedTimeSlot" @close="showInquiry = false" />
  </article>
</template>
