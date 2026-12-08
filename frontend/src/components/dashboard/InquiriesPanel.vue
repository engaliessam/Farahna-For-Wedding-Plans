<script setup>
import { onMounted, ref } from 'vue'
import { createInquiryQuote, fetchVendorInquiries, updateVendorInquiry } from '@/services/trust'
import { whatsappUrl } from '@/lib/contact'
import { toast } from '@/lib/toast'
import { draftInquiryReply } from '@/services/ai'
import { useL } from '@/i18n'
import { statusLabel } from '@/lib/labels'

const L = useL()
const label = (value) => statusLabel(value, L('en', 'ar'))

const rows = ref([])
const loading = ref(true)
const error = ref('')
const status = ref('')
const quoteFor = ref(null)
const saving = ref(false)
const quote = ref(emptyQuote())

function emptyQuote(inquiry = null) {
  const valid = new Date(Date.now() + 48 * 60 * 60 * 1000)
  valid.setMinutes(valid.getMinutes() - valid.getTimezoneOffset())
  return {
    package_id: inquiry?.package?.id || '',
    event_date: inquiry?.event_date || '',
    time_slot: ['daytime', 'evening', 'full_day'].includes(inquiry?.time_slot) ? inquiry.time_slot : 'daytime',
    guest_count: inquiry?.guest_count || '',
    total_amount: inquiry?.budget_max || '',
    deposit_amount: '',
    valid_until: valid.toISOString().slice(0, 16),
    notes: '',
  }
}

const chip = (value) => ['accepted', 'converted'].includes(value)
  ? { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' }
  : ['declined', 'closed'].includes(value)
    ? { color: 'var(--color-danger)', background: 'rgb(254 226 226)' }
    : { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await fetchVendorInquiries(status.value ? { status: status.value } : {})
    rows.value = response.data || []
  } catch (exception) {
    rows.value = []
    error.value = exception.response?.data?.message || L('Inquiries could not be loaded.', 'مقدرناش نحمّل الاستفسارات.')
  } finally {
    loading.value = false
  }
}

function startQuote(inquiry) {
  quoteFor.value = inquiry
  quote.value = emptyQuote(inquiry)
  error.value = ''
}

async function sendQuote() {
  if (!quoteFor.value) return
  saving.value = true
  error.value = ''
  const payload = {
    event_date: quote.value.event_date,
    time_slot: quote.value.time_slot,
    total_amount: Number(quote.value.total_amount),
    deposit_amount: Number(quote.value.deposit_amount),
    currency: 'EGP',
    valid_until: new Date(quote.value.valid_until).toISOString(),
    terms: quote.value.notes.trim() ? { vendor_notes: quote.value.notes.trim() } : {},
  }
  if (quote.value.package_id) payload.package_id = Number(quote.value.package_id)
  if (quote.value.guest_count) payload.guest_count = Number(quote.value.guest_count)
  try {
    await createInquiryQuote(quoteFor.value.id, payload)
    toast(L(`Quote sent for ${quoteFor.value.reference}.`, `عرض السعر اتبعت للاستفسار ${quoteFor.value.reference}.`))
    quoteFor.value = null
    await load()
  } catch (exception) {
    error.value = exception.response?.data?.errors?.availability?.[0]
      || Object.values(exception.response?.data?.errors || {})[0]?.[0]
      || exception.response?.data?.message
      || L('The quote could not be sent.', 'عرض السعر متبعتش.')
  } finally {
    saving.value = false
  }
}

async function transition(inquiry, nextStatus) {
  error.value = ''
  try {
    const updated = await updateVendorInquiry(inquiry.id, nextStatus)
    Object.assign(inquiry, updated)
    toast(L(`${inquiry.reference} marked ${nextStatus}.`, `${inquiry.reference}: ${label(nextStatus)}.`))
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The inquiry status could not be changed.', 'مقدرناش نغيّر حالة الاستفسار.')
  }
}

function whatsapp(inquiry) {
  const url = whatsappUrl(inquiry.contact_phone)
  if (url) window.open(url, '_blank', 'noopener,noreferrer')
  else error.value = L('The customer\'s number appears only after they accept a quote.', 'رقم العميل بيظهر بس بعد ما يقبل عرض السعر.')
}

// AI reply drafts (AI_FEATURES.md #4): the vendor always reviews before sending.
const reply = ref({ for: null, tone: 'friendly', language: 'ar', text: '', ai: false, loading: false, availability: 'unknown' })

async function suggestReply(inquiry = reply.value.for) {
  if (!inquiry) return
  reply.value = { ...reply.value, for: inquiry, loading: true }
  error.value = ''
  try {
    const result = await draftInquiryReply(inquiry.id, { tone: reply.value.tone, language: reply.value.language })
    reply.value = { ...reply.value, text: result.draft, ai: result.ai, availability: result.availability, loading: false }
  } catch (exception) {
    reply.value = { ...reply.value, loading: false }
    error.value = exception.response?.status === 429 ? L('Too many drafts in a row. Try again in a minute.', 'طلبات كتير ورا بعض. جرّب بعد دقيقة.') : (exception.response?.data?.message || L('A reply could not be drafted.', 'مقدرناش نكتب رد مقترح.'))
  }
}

async function copyReply() {
  try {
    await navigator.clipboard.writeText(reply.value.text)
    toast(L('Reply copied.', 'الرد اتنسخ.'))
  } catch {
    error.value = L('Copy failed. Select the text and copy it manually.', 'النسخ فشل. حدد النص وانسخه بإيدك.')
  }
}

function whatsappReply() {
  const url = whatsappUrl(reply.value.for?.contact_phone, reply.value.text)
  if (url) window.open(url, '_blank', 'noopener,noreferrer')
  else error.value = L('The customer\'s number appears only after they accept a quote. Copy the reply or use it in a quote instead.', 'رقم العميل بيظهر بس بعد ما يقبل عرض السعر. انسخ الرد أو استخدمه في عرض سعر.')
}

function replyAsQuote() {
  const inquiry = reply.value.for
  startQuote(inquiry)
  quote.value.notes = reply.value.text.slice(0, 1000)
  reply.value = { ...reply.value, for: null }
}

onMounted(load)
</script>

<template>
  <section class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div><h2 class="text-h3 font-semibold text-ink-900">{{ L('Inquiries', 'الاستفسارات') }}</h2><p class="mt-1 text-sm text-ink-500">{{ L('Each quote you send is saved as a version. When the couple accepts, the date is held for them.', 'كل عرض سعر بتبعته بيتحفظ كنسخة. لما العرسان يقبلوا، التاريخ بيتحجز ليهم مؤقتاً.') }}</p></div>
      <select v-model="status" class="rounded-sm border border-line-200 px-3 py-2 text-sm capitalize" @change="load"><option value="">{{ L('All statuses', 'كل الحالات') }}</option><option v-for="value in ['new','contacted','quoted','accepted','declined','converted','closed']" :key="value" :value="value">{{ label(value) }}</option></select>
    </div>
    <p v-if="error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ error }}</p>

    <div v-if="reply.for" class="rounded-md border border-primary-100 bg-white p-5" aria-live="polite">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h3 class="font-semibold text-ink-900">{{ L('Suggested reply', 'رد مقترح') }} · {{ reply.for.reference }} <span v-if="reply.ai" class="ms-1 rounded-pill bg-primary-050 px-2 py-0.5 text-[11px] font-semibold text-primary-700">{{ L('✦ AI draft', '✦ مسودة بالذكاء الاصطناعي') }}</span></h3>
          <p class="mt-1 text-xs text-ink-500">{{ L('Review and edit before sending. Nothing is sent automatically.', 'راجع وعدّل قبل ما تبعت. مفيش حاجة بتتبعت لوحدها.') }}<span v-if="reply.availability !== 'unknown'"> {{ L('Calendar:', 'المواعيد:') }} {{ label(reply.availability) }} · {{ reply.for.event_date }}.</span></p>
        </div>
        <button type="button" class="text-sm text-ink-500" @click="reply.for = null">{{ L('Close', 'إغلاق') }}</button>
      </div>
      <div class="mt-3 flex flex-wrap gap-3 text-sm">
        <select v-model="reply.tone" class="rounded-sm border border-line-200 px-2 py-1.5" :aria-label="L('Tone', 'الأسلوب')"><option value="friendly">Friendly · ودود</option><option value="formal">Formal · رسمي</option></select>
        <select v-model="reply.language" class="rounded-sm border border-line-200 px-2 py-1.5" :aria-label="L('Language', 'اللغة')"><option value="ar">العربية</option><option value="en">English</option></select>
        <button class="rounded-sm border border-primary-700 px-3 py-1.5 font-semibold text-primary-700 disabled:opacity-50" :disabled="reply.loading" @click="suggestReply()">{{ reply.loading ? L('Drafting…', 'بنكتب…') : L('Regenerate', 'اكتب تاني') }}</button>
      </div>
      <textarea v-model="reply.text" rows="7" :dir="reply.language === 'ar' ? 'rtl' : 'ltr'" class="mt-3 block w-full rounded-sm border border-line-200 px-3 py-2.5 text-sm leading-6" :placeholder="reply.loading ? L('Drafting…', 'بنكتب…') : ''" />
      <div class="mt-3 flex flex-wrap gap-2">
        <button class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="!reply.text" @click="copyReply">{{ L('Copy', 'نسخ') }}</button>
        <button class="rounded-sm border border-success px-4 py-2 text-sm font-semibold text-success disabled:opacity-50" :disabled="!reply.text" @click="whatsappReply">{{ L('Open WhatsApp', 'افتح واتساب') }}</button>
        <button v-if="['new','contacted','quoted'].includes(reply.for.status)" class="rounded-sm border border-line-200 px-4 py-2 text-sm font-semibold text-ink-700 disabled:opacity-50" :disabled="!reply.text" @click="replyAsQuote">{{ L('Use in a quote', 'استخدمه في عرض سعر') }}</button>
      </div>
    </div>

    <form v-if="quoteFor" class="rounded-md border border-primary-100 bg-primary-050 p-5" @submit.prevent="sendQuote">
      <div class="flex justify-between gap-3"><div><h3 class="font-semibold text-ink-900">{{ L('Quote', 'عرض سعر') }} {{ quoteFor.reference }}</h3><p class="mt-1 text-xs text-ink-500">{{ L('The price and terms are saved as sent.', 'السعر والشروط بيتحفظوا زي ما اتبعتوا.') }}</p></div><button type="button" class="text-sm text-ink-500" @click="quoteFor = null">{{ L('Cancel', 'إلغاء') }}</button></div>
      <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <label class="text-xs font-semibold text-ink-600">{{ L('Event date', 'تاريخ المناسبة') }}<input v-model="quote.event_date" required type="date" class="mt-1 block w-full rounded-sm border border-line-200 bg-white px-3 py-2 text-sm"></label>
        <label class="text-xs font-semibold text-ink-600">{{ L('Time', 'الميعاد') }}<select v-model="quote.time_slot" class="mt-1 block w-full rounded-sm border border-line-200 bg-white px-3 py-2 text-sm"><option value="daytime">{{ label('daytime') }}</option><option value="evening">{{ label('evening') }}</option><option value="full_day">{{ label('full_day') }}</option></select></label>
        <label class="text-xs font-semibold text-ink-600">{{ L('Guests', 'المعازيم') }}<input v-model.number="quote.guest_count" type="number" min="1" class="mt-1 block w-full rounded-sm border border-line-200 bg-white px-3 py-2 text-sm"></label>
        <label class="text-xs font-semibold text-ink-600">{{ L('Valid until', 'ساري لحد') }}<input v-model="quote.valid_until" required type="datetime-local" class="mt-1 block w-full rounded-sm border border-line-200 bg-white px-3 py-2 text-sm"></label>
        <label class="text-xs font-semibold text-ink-600">{{ L('Total (EGP)', 'الإجمالي (ج.م)') }}<input v-model.number="quote.total_amount" required type="number" min="0" step="0.01" class="mt-1 block w-full rounded-sm border border-line-200 bg-white px-3 py-2 text-sm"></label>
        <label class="text-xs font-semibold text-ink-600">{{ L('Deposit (EGP)', 'العربون (ج.م)') }}<input v-model.number="quote.deposit_amount" required type="number" min="0" :max="quote.total_amount || undefined" step="0.01" class="mt-1 block w-full rounded-sm border border-line-200 bg-white px-3 py-2 text-sm"></label>
        <label class="text-xs font-semibold text-ink-600 lg:col-span-2">{{ L('Notes for the couple', 'ملاحظات للعرسان') }}<input v-model="quote.notes" maxlength="1000" class="mt-1 block w-full rounded-sm border border-line-200 bg-white px-3 py-2 text-sm" :placeholder="L('What is included, what is not, timing', 'إيه اللي داخل وإيه اللي مش داخل والمواعيد')"></label>
      </div>
      <button class="mt-4 rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50" :disabled="saving">{{ saving ? L('Sending…', 'بنبعت…') : L('Send quote', 'ابعت عرض السعر') }}</button>
    </form>

    <div class="overflow-x-auto rounded-md border border-line-200 bg-surface-100">
      <p v-if="loading" class="p-8 text-center text-sm text-ink-500">{{ L('Loading inquiries…', 'بنحمّل الاستفسارات…') }}</p>
      <table v-else class="w-full min-w-[58rem] text-[14px]">
        <thead class="text-[12px] uppercase tracking-wide text-ink-500"><tr class="border-b border-line-200"><th class="px-5 py-2 text-start font-semibold">{{ L('Reference', 'الرقم') }}</th><th class="px-5 py-2 text-start font-semibold">{{ L('Customer', 'العميل') }}</th><th class="px-5 py-2 text-start font-semibold">{{ L('Event', 'المناسبة') }}</th><th class="px-5 py-2 text-start font-semibold">{{ L('Budget', 'الميزانية') }}</th><th class="px-5 py-2 text-start font-semibold">{{ L('Status', 'الحالة') }}</th><th class="px-5 py-2 text-end font-semibold">{{ L('Actions', 'إجراءات') }}</th></tr></thead>
        <tbody>
          <tr v-for="inquiry in rows" :key="inquiry.id" class="border-b border-line-200 last:border-0">
            <td class="px-5 py-3 font-medium text-ink-700">{{ inquiry.reference }}</td><td class="px-5 py-3 text-ink-900">{{ inquiry.customer?.name || L('Customer', 'عميل') }}<div v-if="inquiry.package" class="text-xs text-ink-400">{{ inquiry.package.name }}</div></td>
            <td class="px-5 py-3 text-ink-500">{{ inquiry.event_date }} · {{ label(inquiry.event_type) }}<span v-if="inquiry.guest_count"> · {{ L(`${inquiry.guest_count} guests`, `${inquiry.guest_count} معزوم`) }}</span></td>
            <td class="px-5 py-3 text-ink-500"><template v-if="inquiry.budget_min || inquiry.budget_max">{{ Number(inquiry.budget_min || 0).toLocaleString() }}–{{ Number(inquiry.budget_max || 0).toLocaleString() }} {{ L('EGP', 'ج.م') }}</template><template v-else>—</template></td>
            <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(inquiry.status)">{{ label(inquiry.status) }}</span></td>
            <td class="whitespace-nowrap px-5 py-3 text-end">
              <button class="me-3 text-[13px] font-semibold text-primary-700" @click="suggestReply(inquiry)">{{ L('✦ Suggest reply', '✦ رد مقترح') }}</button>
              <button v-if="['new','contacted','quoted'].includes(inquiry.status)" class="text-[13px] font-semibold text-primary-700" @click="startQuote(inquiry)">{{ inquiry.status === 'quoted' ? L('New version', 'نسخة جديدة') : L('Quote', 'عرض سعر') }}</button>
              <button v-if="inquiry.status === 'new'" class="ms-3 text-[13px] font-semibold text-ink-500" @click="transition(inquiry, 'contacted')">{{ L('Mark contacted', 'اتواصلت') }}</button>
              <button v-if="['new','contacted','quoted'].includes(inquiry.status)" class="ms-3 text-[13px] font-semibold text-danger" @click="transition(inquiry, 'declined')">{{ L('Decline', 'رفض') }}</button>
              <button v-if="inquiry.contact_phone" class="ms-3 text-[13px] font-semibold text-success" @click="whatsapp(inquiry)">{{ L('WhatsApp', 'واتساب') }}</button>
            </td>
          </tr>
          <tr v-if="!rows.length"><td colspan="6" class="px-5 py-8 text-center text-ink-500">{{ L('No inquiries here yet.', 'مفيش استفسارات هنا لسه.') }}</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
