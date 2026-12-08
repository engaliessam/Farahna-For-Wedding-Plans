<script setup>
import { onMounted, ref } from 'vue'
import { cancelBooking, completeBooking, fetchBookings } from '@/services/trust'
import { toast } from '@/lib/toast'
import { useI18n } from 'vue-i18n'
import { useL } from '@/i18n'
import { statusLabel } from '@/lib/labels'

const L = useL()
const { locale } = useI18n()
const sl = (value) => statusLabel(value, locale.value)

const rows = ref([])
const loading = ref(true)
const error = ref('')
const status = ref('')
const busy = ref(null)

const chip = (value) => ['confirmed', 'deposit_paid', 'completed'].includes(value)
  ? { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' }
  : ['cancelled', 'refunded'].includes(value)
    ? { color: 'var(--color-danger)', background: 'rgb(254 226 226)' }
    : { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' }
const money = (value, currency = 'EGP') => {
  const amount = Number(value || 0).toLocaleString(L('en-GB', 'ar-EG'), { maximumFractionDigits: 0 })
  return L(`${currency} ${amount}`, `${amount} ${currency === 'EGP' ? 'ج.م' : currency}`)
}
const canComplete = (booking) => ['confirmed', 'deposit_paid'].includes(booking.status) && booking.event_date <= new Date().toISOString().slice(0, 10)

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await fetchBookings({ per_page: 50, ...(status.value ? { status: status.value } : {}) })
    rows.value = response.data || []
  } catch (exception) {
    rows.value = []
    error.value = exception.response?.data?.message || L('Bookings could not be loaded.', 'ماقدرناش نحمّل الحجوزات.')
  } finally {
    loading.value = false
  }
}

async function complete(booking) {
  busy.value = booking.id
  error.value = ''
  try {
    Object.assign(booking, await completeBooking(booking.id))
    toast(L(`Completed ${booking.reference}.`, `الحجز ${booking.reference} اكتمل.`))
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The booking could not be completed.', 'ماقدرناش نكمّل الحجز.')
  } finally {
    busy.value = null
  }
}

async function cancel(booking) {
  const reason = window.prompt(L('Why is this booking being cancelled?', 'سبب إلغاء الحجز إيه؟'), '')?.trim()
  if (!reason) return
  busy.value = booking.id
  error.value = ''
  try {
    Object.assign(booking, await cancelBooking(booking.id, reason))
    toast(L(`Cancelled ${booking.reference}.`, `الحجز ${booking.reference} اتلغى.`))
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The booking could not be cancelled.', 'ماقدرناش نلغي الحجز.')
  } finally {
    busy.value = null
  }
}

onMounted(load)
</script>

<template>
  <section class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div><h2 class="text-h3 font-semibold text-ink-900">{{ L('Bookings', 'الحجوزات') }}</h2><p class="mt-1 text-sm text-ink-500">{{ L('Track each booking, what has been paid, and mark it complete after the event.', 'تابع كل حجز والمدفوع منه، وعلّم عليه إنه اكتمل بعد المناسبة.') }}</p></div>
      <select v-model="status" class="rounded-sm border border-line-200 px-3 py-2 text-sm capitalize" @change="load"><option value="">{{ L('All statuses', 'كل الحالات') }}</option><option value="upcoming">{{ L('Upcoming', 'القادمة') }}</option><option v-for="value in ['pending','confirmed','deposit_paid','completed','cancelled','refunded']" :key="value" :value="value">{{ sl(value) }}</option></select>
    </div>
    <p v-if="error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ error }}</p>
    <div class="overflow-x-auto rounded-md border border-line-200 bg-surface-100">
      <p v-if="loading" class="p-8 text-center text-sm text-ink-500">{{ L('Loading bookings…', 'بنحمّل الحجوزات…') }}</p>
      <table v-else class="w-full min-w-[58rem] text-[14px]">
        <thead class="text-[12px] uppercase tracking-wide text-ink-500"><tr class="border-b border-line-200"><th class="px-5 py-2 text-start font-semibold">{{ L('Reference', 'الرقم') }}</th><th class="px-5 py-2 text-start font-semibold">{{ L('Customer', 'العميل') }}</th><th class="px-5 py-2 text-start font-semibold">{{ L('Event', 'المناسبة') }}</th><th class="px-5 py-2 text-start font-semibold">{{ L('Total / paid', 'الإجمالي / المدفوع') }}</th><th class="px-5 py-2 text-start font-semibold">{{ L('Protection', 'الحماية') }}</th><th class="px-5 py-2 text-start font-semibold">{{ L('Status', 'الحالة') }}</th><th class="px-5 py-2 text-end font-semibold">{{ L('Actions', 'إجراءات') }}</th></tr></thead>
        <tbody>
          <tr v-for="booking in rows" :key="booking.id" class="border-b border-line-200 last:border-0">
            <td class="px-5 py-3 font-medium text-ink-700">{{ booking.reference }}</td><td class="px-5 py-3 text-ink-900">{{ booking.customer?.name || L('Customer', 'عميل') }}</td>
            <td class="px-5 py-3 text-ink-500">{{ booking.event_date }} · {{ sl(booking.time_slot) }}<div class="text-xs">{{ sl(booking.event_type) }}</div></td>
            <td class="px-5 py-3 font-semibold text-ink-900">{{ money(booking.total_amount, booking.currency) }}<div class="text-xs font-normal text-ink-500">{{ money(booking.amount_paid, booking.currency) }} {{ L('paid', 'مدفوع') }} · {{ sl(booking.payment_status) }}</div></td>
            <td class="px-5 py-3 capitalize text-ink-500">{{ sl(booking.protection_status) }}</td><td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(booking.status)">{{ sl(booking.status) }}</span></td>
            <td class="whitespace-nowrap px-5 py-3 text-end">
              <span v-if="booking.status === 'pending'" class="text-[13px] text-ink-500">{{ L('Awaiting payment', 'في انتظار الدفع') }}</span>
              <button v-if="canComplete(booking)" class="text-[13px] font-semibold text-success disabled:opacity-50" :disabled="busy" @click="complete(booking)">{{ L('Mark completed', 'اكتمل') }}</button>
              <button v-if="!['completed','cancelled','refunded'].includes(booking.status)" class="ms-3 text-[13px] font-semibold text-danger disabled:opacity-50" :disabled="busy" @click="cancel(booking)">{{ L('Cancel', 'إلغاء') }}</button>
              <span v-if="!canComplete(booking) && ['confirmed','deposit_paid'].includes(booking.status)" class="ms-3 text-xs text-ink-400">{{ L('Complete after event', 'يكتمل بعد المناسبة') }}</span>
            </td>
          </tr>
          <tr v-if="!rows.length"><td colspan="7" class="px-5 py-8 text-center text-ink-500">{{ L('No bookings yet. They appear here once a customer accepts your quote.', 'لسه مافيش حجوزات. هتظهر هنا لما عميل يوافق على عرضك.') }}</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
