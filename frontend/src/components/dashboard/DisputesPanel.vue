<script setup>
import { computed, onMounted, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { useL } from '@/i18n'
import { statusLabel } from '@/lib/labels'
import { createBookingDispute, getBookings, getDisputes, resolveDispute } from '@/services/data'
import { fetchDisputeEvidenceBlob, uploadDisputeEvidence } from '@/services/trust'

const auth = useAuthStore()
const L = useL()
const isAdmin = computed(() => auth.role === 'admin')
const disputes = ref([])
const bookings = ref([])
const selected = ref(null)
const loading = ref(true)
const error = ref('')
const creating = ref(false)
const filters = ref({ status: isAdmin.value ? 'open' : '' })
const form = ref({ booking_id: '', reason: 'service_scope', description: '' })
const decision = ref({ resolution: 'refund_approved', refund_amount: '', notes: '' })
const evidencePicker = ref(null)
const uploadingEvidence = ref(false)
const reasons = ['service_scope', 'cancellation', 'vendor_no_show', 'customer_no_show', 'quality', 'payment', 'other']

const eligibleBookings = computed(() => bookings.value.filter((booking) => Number(booking.amount_paid) > Number(booking.amount_refunded || 0) && !['refunded'].includes(booking.status)))

function label(value) { return value ? statusLabel(value, L('en', 'ar')) : '' }
function money(value, currency = 'EGP') { return new Intl.NumberFormat(L('en-GB', 'ar-EG'), { style: 'currency', currency: currency || 'EGP', maximumFractionDigits: 2 }).format(Number(value || 0)) }
function date(value) { return value ? new Intl.DateTimeFormat(L('en-GB', 'ar-EG'), { dateStyle: 'medium' }).format(new Date(value)) : '' }
function resolutionSummary(value) {
  return {
    refund_approved: L('A refund was approved. See refund activity for its latest processing status.', 'اتوافق على استرداد الفلوس. تابعي حالته تحت في الاستردادات.'),
    payout_released: L('The protected funds were released according to the recorded resolution.', 'الفلوس المحمية اتسلّمت حسب القرار.'),
    no_action: L('The dispute was closed without a refund or payout change.', 'النزاع اتقفل من غير استرداد أو تغيير في الدفع.'),
  }[value] || L('A final decision has been recorded for this dispute.', 'اتسجّل قرار نهائي في النزاع ده.')
}

async function load(selectFirst = true) {
  try {
    const response = await getDisputes(filters.value)
    disputes.value = response.data || []
    if (selectFirst) selected.value = disputes.value[0] || null
  } catch {
    error.value = L('Disputes could not be loaded.', 'مقدرناش نحمّل النزاعات.')
  } finally {
    loading.value = false
  }
}

async function loadBookings() {
  if (isAdmin.value) return
  try {
    const response = await getBookings()
    bookings.value = response.data || []
  } catch {
    // The dispute list remains usable if booking hydration fails.
  }
}

async function create() {
  if (!form.value.booking_id || form.value.description.trim().length < 20) return
  try {
    await createBookingDispute(form.value.booking_id, { reason: form.value.reason, description: form.value.description })
    form.value = { booking_id: '', reason: 'service_scope', description: '' }
    creating.value = false
    filters.value.status = 'open'
    await load()
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The dispute could not be opened.', 'مقدرناش نفتح النزاع.')
  }
}

async function resolve() {
  if (!selected.value || decision.value.notes.trim().length < 10) return
  const payload = { resolution: decision.value.resolution, notes: decision.value.notes }
  if (decision.value.resolution === 'refund_approved' && decision.value.refund_amount) payload.refund_amount = Number(decision.value.refund_amount)
  try {
    await resolveDispute(selected.value.id, payload)
    decision.value = { resolution: 'refund_approved', refund_amount: '', notes: '' }
    await load()
  } catch (exception) {
    error.value = exception.response?.data?.errors?.amount?.[0] || exception.response?.data?.errors?.refund?.[0] || exception.response?.data?.message || L('The resolution could not be completed.', 'مقدرناش نسجّل القرار.')
  }
}

async function addEvidence(event) {
  const files = event.target.files
  event.target.value = ''
  if (!selected.value || !files?.length) return
  uploadingEvidence.value = true
  error.value = ''
  try {
    const uploaded = await uploadDisputeEvidence(selected.value.id, files)
    selected.value.evidence = [...(selected.value.evidence || []), ...(uploaded || [])]
  } catch (exception) {
    error.value = Object.values(exception.response?.data?.errors || {})[0]?.[0] || exception.response?.data?.message || L('Evidence could not be uploaded.', 'مقدرناش نرفع الملفات.')
  } finally {
    uploadingEvidence.value = false
  }
}

async function openEvidence(item) {
  try {
    const url = await fetchDisputeEvidenceBlob(item.id)
    window.open(url, '_blank', 'noopener,noreferrer')
    window.setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } catch (exception) {
    error.value = exception.response?.data?.message || L('Evidence could not be opened.', 'مقدرناش نفتح الملف.')
  }
}

onMounted(async () => {
  await Promise.all([load(), loadBookings()])
})
</script>

<template>
  <section class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div><h2 class="text-h3 font-semibold text-ink-900">{{ L('Resolution center', 'حل النزاعات') }}</h2><p class="mt-1 text-sm text-ink-500">{{ L('Problems with a protected booking, and how they were resolved.', 'مشاكل الحجوزات المحمية وقرارات حلّها.') }}</p></div>
      <button v-if="!isAdmin" type="button" class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white" @click="creating = !creating">{{ creating ? L('Cancel', 'إلغاء') : L('Open dispute', 'افتحي نزاع') }}</button>
    </div>

    <form v-if="creating" class="grid gap-3 rounded-md border border-line-200 bg-surface-100 p-5 sm:grid-cols-2" @submit.prevent="create">
      <label class="text-sm font-medium text-ink-700">{{ L('Protected booking', 'الحجز المحمي') }}
        <select v-model="form.booking_id" required class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2.5 font-normal">
          <option value="" disabled>{{ L('Select booking', 'اختاري الحجز') }}</option>
          <option v-for="booking in eligibleBookings" :key="booking.id" :value="booking.id">{{ booking.reference }} · {{ booking.vendor?.business_name || L('Customer booking', 'حجز عميل') }} · {{ L('paid', 'مدفوع') }} {{ money(booking.amount_paid, booking.currency) }}</option>
        </select>
      </label>
      <label class="text-sm font-medium text-ink-700">{{ L('Reason', 'السبب') }}
        <select v-model="form.reason" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2.5 font-normal capitalize"><option v-for="reason in reasons" :key="reason" :value="reason">{{ label(reason) }}</option></select>
      </label>
      <label class="text-sm font-medium text-ink-700 sm:col-span-2">{{ L('What happened?', 'إيه اللي حصل؟') }}
        <textarea v-model="form.description" required minlength="20" maxlength="5000" rows="4" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2.5 font-normal" :placeholder="L('Explain the issue and the outcome you are requesting.', 'اشرحي المشكلة وإيه الحل اللي عايزاه.')" />
      </label>
      <button class="w-fit rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50" :disabled="!form.booking_id || form.description.trim().length < 20">{{ L('Submit for review', 'ابعتيه للمراجعة') }}</button>
    </form>

    <p v-if="error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm font-medium text-danger">{{ error }}</p>

    <div class="overflow-hidden rounded-md border border-line-200 bg-surface-100">
      <div class="flex gap-3 border-b border-line-200 p-3">
        <select v-model="filters.status" class="rounded-sm border border-line-200 px-3 py-2 text-sm capitalize" @change="load()"><option value="">{{ L('All statuses', 'كل الحالات') }}</option><option value="open">{{ label('open') }}</option><option value="under_review">{{ label('under_review') }}</option><option value="resolved">{{ label('resolved') }}</option><option value="rejected">{{ label('rejected') }}</option></select>
      </div>
      <div class="grid min-h-[32rem] md:grid-cols-[20rem_1fr]">
        <aside class="border-b border-line-200 md:border-b-0 md:border-e">
          <p v-if="loading" class="p-5 text-sm text-ink-500">{{ L('Loading disputes…', 'بنحمّل النزاعات…') }}</p>
          <p v-else-if="!disputes.length" class="p-5 text-sm text-ink-500">{{ L('No disputes here. If something goes wrong with a booking, open one above.', 'مفيش نزاعات. لو حصلت مشكلة في حجز، افتحي نزاع من فوق.') }}</p>
          <button v-for="item in disputes" :key="item.id" class="block w-full border-b border-line-200 p-4 text-start hover:bg-primary-050" :class="selected?.id === item.id ? 'bg-primary-050' : ''" @click="selected = item">
            <span class="flex justify-between gap-2"><strong class="text-sm text-ink-900">{{ item.reference }}</strong><span class="text-[10px] font-bold uppercase text-primary-700">{{ label(item.status) }}</span></span>
            <span class="mt-1 block truncate text-xs text-ink-500">{{ item.booking?.reference }} · {{ label(item.reason) }}</span>
          </button>
        </aside>

        <article v-if="selected" class="p-5">
          <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 pb-4">
            <div><h3 class="text-h4 font-semibold text-ink-900">{{ selected.reference }}</h3><p class="mt-1 text-xs text-ink-500">{{ L('Opened by', 'فتحه') }} {{ selected.opener?.name }} · {{ date(selected.created_at) }}</p></div>
            <span class="rounded-pill bg-primary-100 px-3 py-1 text-xs font-semibold capitalize text-primary-700">{{ label(selected.status) }}</span>
          </div>
          <dl class="mt-4 grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
            <div><dt class="text-xs text-ink-500">{{ L('Booking', 'الحجز') }}</dt><dd class="mt-1 font-semibold text-ink-900">{{ selected.booking?.reference }}</dd></div>
            <div><dt class="text-xs text-ink-500">{{ L('Paid', 'المدفوع') }}</dt><dd class="mt-1 font-semibold text-ink-900">{{ money(selected.booking?.amount_paid, selected.booking?.currency) }}</dd></div>
            <div><dt class="text-xs text-ink-500">{{ L('Refunded', 'المسترد') }}</dt><dd class="mt-1 font-semibold text-ink-900">{{ money(selected.booking?.amount_refunded, selected.booking?.currency) }}</dd></div>
            <div><dt class="text-xs text-ink-500">{{ L('Protection', 'الحماية') }}</dt><dd class="mt-1 font-semibold capitalize text-ink-900">{{ label(selected.booking?.protection_status) }}</dd></div>
          </dl>
          <div class="mt-5 rounded-sm bg-surface-50 p-4"><p class="text-xs font-bold uppercase text-ink-500">{{ label(selected.reason) }}</p><p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-ink-700">{{ selected.description }}</p></div>

          <div class="mt-5">
            <div class="flex items-center justify-between gap-3"><h4 class="text-sm font-semibold text-ink-900">{{ L('Private evidence', 'ملفات الإثبات') }}</h4><template v-if="!isAdmin && ['open','under_review'].includes(selected.status)"><input ref="evidencePicker" type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf,text/plain" class="hidden" @change="addEvidence"><button class="rounded-sm border border-primary-500 px-3 py-1.5 text-xs font-semibold text-primary-700 disabled:opacity-50" :disabled="uploadingEvidence" @click="evidencePicker?.click()">{{ uploadingEvidence ? L('Uploading…', 'بنرفع…') : L('Add evidence', 'ضيفي ملف') }}</button></template></div>
            <div v-if="selected.evidence?.length" class="mt-2 grid gap-2 sm:grid-cols-2"><button v-for="item in selected.evidence" :key="item.id" class="flex items-center justify-between rounded-sm border border-line-200 p-3 text-start text-sm" @click="openEvidence(item)"><span class="truncate font-medium text-ink-700">{{ item.name }}</span><span class="ms-3 text-xs capitalize text-ink-500">{{ label(item.scan_status) }}</span></button></div>
            <p v-else class="mt-2 text-xs text-ink-500">{{ L('No evidence files have been attached.', 'مفيش ملفات متضافة.') }}</p>
          </div>

          <div v-if="selected.refunds?.length" class="mt-5">
            <h4 class="text-sm font-semibold text-ink-900">{{ L('Refund activity', 'الاستردادات') }}</h4>
            <div v-for="refund in selected.refunds" :key="refund.id" class="mt-2 flex justify-between rounded-sm border border-line-200 p-3 text-sm"><span>{{ money(refund.amount, refund.currency) }}</span><strong class="capitalize text-primary-700">{{ label(refund.status) }}</strong></div>
          </div>

          <div v-if="selected.resolution" class="mt-5 rounded-sm border border-line-200 p-4">
            <p class="text-xs font-bold uppercase text-ink-500">{{ L('Resolution', 'القرار') }} · {{ label(selected.resolution) }}</p>
            <p class="mt-2 text-sm leading-6 text-ink-700">{{ resolutionSummary(selected.resolution) }}</p>
            <p v-if="isAdmin && selected.resolution_notes" class="mt-3 border-t border-line-200 pt-3 text-sm leading-6 text-ink-700"><strong>Internal decision notes:</strong> {{ selected.resolution_notes }}</p>
          </div>

          <form v-if="isAdmin && ['open', 'under_review'].includes(selected.status)" class="mt-6 space-y-3 border-t border-line-200 pt-5" @submit.prevent="resolve">
            <h4 class="font-semibold text-ink-900">Record decision</h4>
            <div class="grid gap-3 sm:grid-cols-2">
              <label class="text-sm font-medium text-ink-700">Resolution
                <select v-model="decision.resolution" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2.5 font-normal"><option value="refund_approved">Approve refund</option><option value="no_action">Close without financial action</option><option value="payout_released">Release eligible payout</option></select>
              </label>
              <label v-if="decision.resolution === 'refund_approved'" class="text-sm font-medium text-ink-700">Refund amount (optional)
                <input v-model="decision.refund_amount" type="number" min="0.01" step="0.01" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2.5 font-normal" placeholder="Policy maximum by default">
              </label>
            </div>
            <label class="block text-sm font-medium text-ink-700">Decision notes
              <textarea v-model="decision.notes" required minlength="10" maxlength="5000" rows="4" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2.5 font-normal" placeholder="Record the evidence considered and the reason for this decision." />
            </label>
            <button class="rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50" :disabled="decision.notes.trim().length < 10">Confirm decision</button>
          </form>
        </article>
        <div v-else class="grid place-items-center p-8 text-sm text-ink-500">{{ L('Select a dispute to review.', 'اختاري نزاع علشان تشوفيه.') }}</div>
      </div>
    </div>
  </section>
</template>
