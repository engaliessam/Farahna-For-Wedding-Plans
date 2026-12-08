<script setup>
import { computed, onMounted, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { useL } from '@/i18n'
import { statusLabel } from '@/lib/labels'
import RatingStars from '@/components/ui/RatingStars.vue'
import { getAdminReviews, getReviewEligibilities, getVendorReviews, moderateReview, respondToReview, submitReview } from '@/services/data'
import { aiCheckReview } from '@/services/ai'

const auth = useAuthStore()
const L = useL()
const role = computed(() => auth.role)
const items = ref([])
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const selectedEligibility = ref(null)
const reviewForm = ref({ rating: 5, rating_service: 5, rating_value: 5, rating_quality: 5, rating_punctuality: 5, title: '', comment: '' })
const responses = ref({})
const moderationReasons = ref({})

function date(value) { return value ? new Intl.DateTimeFormat(L('en-GB', 'ar-EG'), { dateStyle: 'medium' }).format(new Date(value)) : '' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    if (role.value === 'customer') items.value = await getReviewEligibilities()
    else if (role.value === 'vendor') items.value = (await getVendorReviews()).data || []
    else items.value = (await getAdminReviews()).data || []
  } catch {
    error.value = L('Reviews could not be loaded.', 'مقدرناش نحمّل التقييمات.')
  } finally {
    loading.value = false
  }
}

async function createReview() {
  if (!selectedEligibility.value) return
  saving.value = true
  error.value = ''
  try {
    await submitReview(selectedEligibility.value.vendor.id, { booking_id: selectedEligibility.value.booking.id, ...reviewForm.value })
    selectedEligibility.value = null
    reviewForm.value = { rating: 5, rating_service: 5, rating_value: 5, rating_quality: 5, rating_punctuality: 5, title: '', comment: '' }
    await load()
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The review could not be submitted.', 'مقدرناش ننشر التقييم.')
  } finally {
    saving.value = false
  }
}

async function respond(review) {
  const response = responses.value[review.id]?.trim()
  if (!response) return
  try {
    const updated = await respondToReview(review.id, response)
    Object.assign(review, updated)
    responses.value[review.id] = ''
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The response could not be published.', 'مقدرناش ننشر الرد.')
  }
}

async function moderate(review, published) {
  const reason = moderationReasons.value[review.id]?.trim()
  if (!published && (!reason || reason.length < 10)) {
    error.value = L('Enter a moderation reason of at least 10 characters.', 'اكتب سبب 10 حروف على الأقل.')
    return
  }
  try {
    const updated = await moderateReview(review.id, { is_published: published, reason: published ? null : reason })
    Object.assign(review, updated)
    moderationReasons.value[review.id] = ''
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The moderation update was rejected.', 'التعديل اترفض.')
  }
}

// Fake-review risk (AI_FEATURES.md #6): rules always, Claude on request.
const checks = ref({})
const riskStyle = (level) => level === 'high'
  ? 'bg-danger/10 text-danger'
  : level === 'medium' ? 'bg-secondary-500/15 text-ink-700' : 'bg-success/15 text-success'
async function runCheck(review) {
  checks.value[review.id] = { loading: true }
  try {
    checks.value[review.id] = await aiCheckReview(review.id)
  } catch (exception) {
    checks.value[review.id] = null
    error.value = exception.response?.data?.message || L('The AI check failed.', 'فحص الذكاء الاصطناعي فشل.')
  }
}
const RATING = { rating: ['Overall', 'التقييم العام'], rating_service: ['Service', 'الخدمة'], rating_value: ['Value', 'القيمة مقابل السعر'], rating_quality: ['Quality', 'الجودة'], rating_punctuality: ['On time', 'الالتزام بالمواعيد'] }
const ratingLabel = (field) => L(...(RATING[field] || [field, field]))
onMounted(load)
</script>

<template>
  <section class="space-y-4">
    <div><h2 class="text-h3 font-semibold text-ink-900">{{ role === 'admin' ? L('Review moderation', 'مراجعة التقييمات') : L('Verified reviews', 'تقييمات موثّقة') }}</h2><p class="mt-1 text-sm text-ink-500">{{ L('Reviews are available only after a completed protected booking.', 'التقييم متاح بس بعد حجز محمي اتنفّذ.') }}</p></div>
    <p v-if="error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm font-medium text-danger">{{ error }}</p>
    <p v-if="loading" class="rounded-md border border-line-200 bg-surface-100 p-8 text-center text-sm text-ink-500">{{ L('Loading reviews…', 'بنحمّل التقييمات…') }}</p>

    <template v-else-if="role === 'customer'">
      <div v-for="eligibility in items" :key="eligibility.id" class="rounded-md border border-line-200 bg-surface-100 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div><h3 class="font-semibold text-ink-900">{{ eligibility.vendor?.business_name }}</h3><p class="mt-1 text-xs text-ink-500"><span dir="ltr">{{ eligibility.booking?.reference }}</span> · {{ L('completed', 'اتنفّذ') }} {{ date(eligibility.booking?.event_date) }}</p></div>
          <span v-if="eligibility.consumed_at" class="rounded-pill bg-success/15 px-3 py-1 text-xs font-semibold text-success">{{ L('Verified review submitted', 'تقييمك اتنشر') }}</span>
          <button v-else type="button" class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white" @click="selectedEligibility = eligibility">{{ L('Write review', 'اكتبي تقييم') }}</button>
        </div>
        <div v-if="eligibility.review" class="mt-4 rounded-sm bg-surface-50 p-4">
          <RatingStars :value="eligibility.review.rating" size="sm" />
          <p class="mt-2 font-semibold text-ink-900">{{ eligibility.review.title }}</p><p class="mt-1 text-sm leading-6 text-ink-600">{{ eligibility.review.comment }}</p>
          <p v-if="eligibility.review.response" class="mt-3 border-s-2 border-primary-500 ps-3 text-sm text-ink-600"><strong>{{ L('Vendor response:', 'رد المورّد:') }}</strong> {{ eligibility.review.response }}</p>
          <p v-if="!eligibility.review.is_published" class="mt-3 text-xs font-semibold text-danger">{{ L('This review is hidden from the public.', 'التقييم ده مخفي عن الناس.') }}</p>
        </div>
      </div>

      <form v-if="selectedEligibility" class="rounded-md border border-primary-100 bg-primary-050 p-5" @submit.prevent="createReview">
        <div class="flex justify-between gap-3"><h3 class="font-semibold text-ink-900">{{ L('Review', 'قيّمي') }} {{ selectedEligibility.vendor?.business_name }}</h3><button type="button" class="text-sm text-ink-500" @click="selectedEligibility = null">{{ L('Cancel', 'إلغاء') }}</button></div>
        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
          <label v-for="field in ['rating', 'rating_service', 'rating_value', 'rating_quality', 'rating_punctuality']" :key="field" class="text-xs font-semibold capitalize text-ink-600">{{ ratingLabel(field) }}
            <select v-model.number="reviewForm[field]" class="mt-1 block w-full rounded-sm border border-line-200 bg-white px-2 py-2 text-sm"><option v-for="score in [5,4,3,2,1]" :key="score" :value="score">{{ score }} {{ L('stars', 'نجوم') }}</option></select>
          </label>
        </div>
        <input v-model="reviewForm.title" required maxlength="150" class="mt-3 block w-full rounded-sm border border-line-200 px-3 py-2.5 text-sm" :placeholder="L('Review title', 'عنوان التقييم')">
        <textarea v-model="reviewForm.comment" required maxlength="2000" rows="4" class="mt-3 block w-full rounded-sm border border-line-200 px-3 py-2.5 text-sm" :placeholder="L('Describe your experience.', 'احكي تجربتك.')" />
        <button class="mt-3 rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50" :disabled="saving">{{ saving ? L('Publishing…', 'بننشر…') : L('Publish verified review', 'انشري التقييم') }}</button>
      </form>
    </template>

    <template v-else>
      <div v-for="review in items" :key="review.id" class="rounded-md border border-line-200 bg-surface-100 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3"><div><strong class="text-ink-900">{{ review.author || review.name || L('Customer', 'عميل') }}</strong><p class="mt-1 text-xs text-ink-500">{{ review.vendor?.business_name }} · {{ review.booking?.reference }} · {{ date(review.created_at) }}</p></div><div class="flex items-center gap-3"><RatingStars :value="review.rating" size="sm" /><span class="rounded-pill px-2.5 py-1 text-[10px] font-bold uppercase" :class="review.is_published ? 'bg-success/15 text-success' : 'bg-danger/10 text-danger'">{{ review.is_published ? L('Published', 'منشور') : L('Hidden', 'مخفي') }}</span></div></div>
        <p class="mt-3 font-semibold text-primary-700">{{ review.title }}</p><p class="mt-1 text-sm leading-6 text-ink-600">{{ review.comment }}</p>
        <div v-if="review.response" class="mt-3 rounded-sm bg-primary-050 p-3 text-sm text-ink-700"><strong>{{ L('Vendor response:', 'رد المورّد:') }}</strong> {{ review.response }}</div>

        <div v-if="role === 'vendor' && review.is_published" class="mt-4 flex gap-2">
          <input v-model="responses[review.id]" maxlength="2000" class="flex-1 rounded-sm border border-line-200 px-3 py-2 text-sm" :placeholder="review.response ? L('Update your public response', 'عدّل ردك') : L('Write a public response', 'اكتب رد يظهر للناس')">
          <button class="rounded-sm bg-primary-700 px-4 text-sm font-semibold text-white disabled:opacity-50" :disabled="!responses[review.id]?.trim()" @click="respond(review)">{{ L('Respond', 'رد') }}</button>
        </div>

        <div v-if="role === 'admin' && review.risk" class="mt-3 rounded-sm border border-line-200 bg-surface-50 p-3 text-[13px]">
          <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-pill px-2.5 py-0.5 text-[11px] font-bold uppercase" :class="riskStyle(review.risk.level)">Fake-review risk {{ review.risk.score }}</span>
            <span class="text-ink-500">{{ review.risk.reasons.join(' · ') || 'No warning signs' }}</span>
            <button class="ms-auto text-[12px] font-semibold text-primary-700 disabled:opacity-50" :disabled="checks[review.id]?.loading" @click="runCheck(review)">{{ checks[review.id]?.loading ? 'Checking…' : '✦ AI second opinion' }}</button>
          </div>
          <p v-if="checks[review.id] && !checks[review.id].loading && checks[review.id].assessment" class="mt-2 text-ink-700">
            <strong>{{ checks[review.id].assessment.verdict.replace('_', ' ') }}</strong> ({{ checks[review.id].assessment.risk }}/100): {{ checks[review.id].assessment.reasons.join('; ') }}
          </p>
          <p v-else-if="checks[review.id] && !checks[review.id].loading" class="mt-2 text-ink-500">AI is off; only the rule score is available.</p>
        </div>
        <div v-if="role === 'admin'" class="mt-4 flex flex-wrap gap-2">
          <template v-if="review.is_published"><input v-model="moderationReasons[review.id]" maxlength="500" class="min-w-64 flex-1 rounded-sm border border-line-200 px-3 py-2 text-sm" placeholder="Reason required to hide"><button class="rounded-sm border border-danger px-4 text-sm font-semibold text-danger" @click="moderate(review, false)">Hide review</button></template>
          <button v-else class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white" @click="moderate(review, true)">Republish</button>
        </div>
      </div>
      <p v-if="!items.length" class="rounded-md border border-line-200 bg-surface-100 p-8 text-center text-sm text-ink-500">{{ L('No verified reviews yet.', 'لسه مفيش تقييمات موثّقة.') }}</p>
    </template>
  </section>
</template>
