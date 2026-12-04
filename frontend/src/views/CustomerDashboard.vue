<script setup>
import { onMounted, ref } from 'vue'
import DashboardShell from '@/components/dashboard/DashboardShell.vue'
import CustomerProfileForm from '@/components/dashboard/CustomerProfileForm.vue'
import DisputesPanel from '@/components/dashboard/DisputesPanel.vue'
import MessagesPanel from '@/components/dashboard/MessagesPanel.vue'
import ReviewsCenter from '@/components/dashboard/ReviewsCenter.vue'
import SupportPanel from '@/components/dashboard/SupportPanel.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import VendorCard from '@/components/vendor/VendorCard.vue'
import { toast } from '@/lib/toast'
import {
  acceptQuoteVersion,
  getBookings,
  getCustomerInquiries,
  payInitiate,
  payTestConfirm,
} from '@/services/data'
import { useFavouritesStore } from '@/stores/favourites'

const nav = [
  { label: 'My inquiries', key: 'inquiries', active: true },
  { label: 'Bookings', key: 'bookings' },
  { label: 'Messages', key: 'messages' },
  { label: 'Favourites', key: 'favourites' },
  { label: 'Reviews', key: 'reviews' },
  { label: 'Disputes', key: 'disputes' },
  { label: 'Support', key: 'support' },
  { label: 'Profile & settings', key: 'profile' },
]

const favourites = useFavouritesStore()
const inquiries = ref([])
const bookings = ref([])
const inquiriesLoading = ref(true)
const bookingsLoading = ref(true)
const inquiriesError = ref('')
const bookingsError = ref('')
const quoteToAccept = ref(null)
const acceptingQuoteId = ref(null)
const payingBookingId = ref(null)

function apiMessage(exception, fallback) {
  const validation = Object.values(exception.response?.data?.errors || {}).flat().find(Boolean)
  return validation || exception.response?.data?.message || exception.message || fallback
}

function label(value) {
  return String(value || 'unknown').replaceAll('_', ' ')
}

function date(value, options = { dateStyle: 'medium' }) {
  if (!value) return 'Date not set'
  const parsed = new Date(value)
  return Number.isNaN(parsed.getTime()) ? 'Date not set' : new Intl.DateTimeFormat(undefined, options).format(parsed)
}

function money(value, currency = 'EGP') {
  const amount = Number(value)
  return new Intl.NumberFormat(undefined, {
    style: 'currency',
    currency: currency || 'EGP',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(Number.isFinite(amount) ? amount : 0)
}

function statusClass(status) {
  if (['accepted', 'converted', 'confirmed', 'deposit_paid', 'completed', 'paid'].includes(status)) {
    return 'bg-success/15 text-success'
  }
  if (['declined', 'closed', 'cancelled', 'refunded', 'expired', 'failed'].includes(status)) {
    return 'bg-danger/10 text-danger'
  }
  return 'bg-primary-100 text-primary-700'
}

function latestQuote(inquiry) {
  return inquiry.quote?.latest_version || null
}

function quoteExpired(inquiry) {
  const expiry = Date.parse(latestQuote(inquiry)?.valid_until)
  return Number.isFinite(expiry) && expiry <= Date.now()
}

function canAccept(inquiry) {
  const quote = latestQuote(inquiry)
  return Boolean(
    inquiry.status === 'quoted'
    && inquiry.quote?.status === 'sent'
    && quote?.id
    && quote.sent_at
    && !quote.accepted_at
    && !quoteExpired(inquiry),
  )
}

async function loadInquiries() {
  inquiriesLoading.value = true
  inquiriesError.value = ''
  try {
    const response = await getCustomerInquiries({ per_page: 50 })
    inquiries.value = Array.isArray(response.data) ? response.data : []
    quoteToAccept.value = null
  } catch (exception) {
    inquiries.value = []
    inquiriesError.value = apiMessage(exception, 'Your inquiries could not be loaded.')
  } finally {
    inquiriesLoading.value = false
  }
}

async function loadBookings() {
  bookingsLoading.value = true
  bookingsError.value = ''
  try {
    const response = await getBookings({ per_page: 50 })
    bookings.value = Array.isArray(response.data) ? response.data : []
  } catch (exception) {
    bookings.value = []
    bookingsError.value = apiMessage(exception, 'Your bookings could not be loaded.')
  } finally {
    bookingsLoading.value = false
  }
}

function reviewQuote(inquiry) {
  quoteToAccept.value = quoteToAccept.value?.id === inquiry.id ? null : inquiry
}

async function acceptQuote(inquiry) {
  const quote = latestQuote(inquiry)
  if (!quote?.id || acceptingQuoteId.value) return
  if (!canAccept(inquiry)) {
    quoteToAccept.value = null
    inquiriesError.value = 'This quote is no longer available to accept. Refresh your inquiries for the latest version.'
    return
  }

  acceptingQuoteId.value = quote.id
  inquiriesError.value = ''
  try {
    await acceptQuoteVersion(quote.id)
    quoteToAccept.value = null
    toast('Quote accepted. Your booking is ready for protected payment.')
    await Promise.all([loadInquiries(), loadBookings()])
  } catch (exception) {
    inquiriesError.value = apiMessage(exception, 'The quote could not be accepted.')
  } finally {
    acceptingQuoteId.value = null
  }
}

function paymentIdempotencyKey(booking) {
  return `farahna-booking-${booking.id}-deposit-v1`
}

async function payDeposit(booking) {
  if (payingBookingId.value !== null) return
  const amount = Number(booking.deposit_amount) > 0 ? booking.deposit_amount : Number(booking.total_amount) * 0.2
  const confirmed = window.confirm(
    `Continue to protected payment for ${booking.reference}? The deposit is ${money(amount, booking.currency)}.`,
  )
  if (!confirmed) return

  payingBookingId.value = booking.id
  bookingsError.value = ''
  try {
    const response = await payInitiate(booking.id, 'deposit', paymentIdempotencyKey(booking))

    if (response?.mode === 'redirect') {
      if (!response.url) throw new Error('The payment provider did not return a checkout URL.')
      window.location.assign(response.url)
      return
    }

    if (response?.mode === 'test') {
      if (!response.payment_id) throw new Error('The test payment response was incomplete.')
      await payTestConfirm(response.payment_id)
      toast('Test payment confirmed. Your protected booking is secured.')
      await loadBookings()
      return
    }

    throw new Error('The payment provider returned an unsupported payment mode.')
  } catch (exception) {
    bookingsError.value = apiMessage(exception, 'Payment could not be started.')
  } finally {
    payingBookingId.value = null
  }
}

async function removeFavourite(vendor) {
  try {
    await favourites.toggle(vendor)
    toast('Removed from favourites')
  } catch (exception) {
    toast(apiMessage(exception, 'The favourite could not be removed.'), 'error')
  }
}

onMounted(() => {
  loadInquiries()
  loadBookings()
  favourites.hydrate(true).catch(() => {})
})
</script>

<template>
  <DashboardShell role="My account" :nav="nav">
    <template #default="{ active }">
      <section v-if="active === 'My inquiries'" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-h3 font-semibold text-ink-900">My inquiries</h2>
            <p class="mt-1 text-sm text-ink-500">Review the latest quote a vendor sent before creating a protected booking.</p>
          </div>
          <BaseButton variant="ghost" size="sm" :disabled="inquiriesLoading" @click="loadInquiries">Refresh</BaseButton>
        </div>

        <p v-if="inquiriesError" class="rounded-sm bg-danger/10 px-4 py-3 text-sm font-medium text-danger" role="alert">{{ inquiriesError }}</p>
        <div class="overflow-x-auto rounded-md border border-line-200 bg-surface-100">
          <p v-if="inquiriesLoading" class="p-8 text-center text-sm text-ink-500">Loading your inquiries…</p>
          <table v-else class="w-full min-w-[62rem] text-[14px]">
            <thead class="text-[12px] uppercase tracking-wide text-ink-500">
              <tr class="border-b border-line-200">
                <th class="px-5 py-2 text-start font-semibold">Reference</th>
                <th class="px-5 py-2 text-start font-semibold">Vendor</th>
                <th class="px-5 py-2 text-start font-semibold">Event</th>
                <th class="px-5 py-2 text-start font-semibold">Status</th>
                <th class="px-5 py-2 text-start font-semibold">Latest quote</th>
                <th class="px-5 py-2 text-end font-semibold">Action</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="inquiry in inquiries" :key="inquiry.id">
                <tr class="border-b border-line-200 last:border-0">
                  <td class="px-5 py-3 font-medium text-ink-700">{{ inquiry.reference }}</td>
                  <td class="px-5 py-3 text-ink-900">
                    <RouterLink v-if="inquiry.vendor?.slug" class="font-semibold hover:text-primary-700" :to="`/vendor/${inquiry.vendor.slug}`">{{ inquiry.vendor.business_name }}</RouterLink>
                    <span v-else>Vendor unavailable</span>
                  </td>
                  <td class="px-5 py-3 text-ink-500">
                    {{ date(inquiry.event_date) }}
                    <span class="block text-xs capitalize">{{ label(inquiry.time_slot) }}<template v-if="inquiry.guest_count"> · {{ inquiry.guest_count }} guests</template></span>
                  </td>
                  <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :class="statusClass(inquiry.status)">{{ label(inquiry.status) }}</span></td>
                  <td class="px-5 py-3">
                    <template v-if="latestQuote(inquiry)">
                      <strong class="text-ink-900">{{ money(latestQuote(inquiry).total_amount, latestQuote(inquiry).currency) }}</strong>
                      <span class="block text-xs text-ink-500">Deposit {{ money(latestQuote(inquiry).deposit_amount, latestQuote(inquiry).currency) }} · version {{ latestQuote(inquiry).version }}</span>
                      <span class="block text-xs" :class="quoteExpired(inquiry) ? 'font-semibold text-danger' : 'text-ink-400'">Valid until {{ date(latestQuote(inquiry).valid_until, { dateStyle: 'medium', timeStyle: 'short' }) }}</span>
                    </template>
                    <span v-else class="text-ink-400">Awaiting a quote</span>
                  </td>
                  <td class="whitespace-nowrap px-5 py-3 text-end">
                    <button v-if="canAccept(inquiry)" type="button" class="text-[13px] font-semibold text-primary-700 hover:text-primary-900" @click="reviewQuote(inquiry)">{{ quoteToAccept?.id === inquiry.id ? 'Close review' : 'Review & accept' }}</button>
                    <span v-else-if="latestQuote(inquiry)?.accepted_at || inquiry.quote?.status === 'accepted'" class="text-xs font-semibold text-success">Accepted</span>
                    <span v-else-if="latestQuote(inquiry) && quoteExpired(inquiry)" class="text-xs font-semibold text-danger">Expired</span>
                    <span v-else class="text-xs text-ink-400">No action available</span>
                  </td>
                </tr>
                <tr v-if="quoteToAccept?.id === inquiry.id" class="border-b border-primary-100 bg-primary-050">
                  <td colspan="6" class="px-5 py-4">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                      <div class="max-w-2xl">
                        <p class="font-semibold text-ink-900">Confirm quote version {{ latestQuote(inquiry).version }}</p>
                        <p class="mt-1 text-sm leading-6 text-ink-600">You are accepting {{ money(latestQuote(inquiry).total_amount, latestQuote(inquiry).currency) }} total with a {{ money(latestQuote(inquiry).deposit_amount, latestQuote(inquiry).currency) }} deposit for {{ date(latestQuote(inquiry).event_date) }}. This creates a temporary booking hold; no payment is taken until you continue from Bookings.</p>
                        <div v-if="latestQuote(inquiry).terms_snapshot" class="mt-3 rounded-sm border border-primary-100 bg-white p-3 text-sm text-ink-700">
                          <p v-if="latestQuote(inquiry).terms_snapshot.package" class="font-semibold text-ink-900">Package: {{ latestQuote(inquiry).terms_snapshot.package.name }}</p>
                          <p v-if="latestQuote(inquiry).terms_snapshot.package?.description" class="mt-1">{{ latestQuote(inquiry).terms_snapshot.package.description }}</p>
                          <ul v-if="latestQuote(inquiry).terms_snapshot.package?.inclusions?.length" class="mt-2 list-disc space-y-1 ps-5">
                            <li v-for="item in latestQuote(inquiry).terms_snapshot.package.inclusions" :key="item">{{ item }}</li>
                          </ul>
                          <details v-if="Object.keys(latestQuote(inquiry).terms_snapshot.commercial_terms || {}).length" class="mt-2">
                            <summary class="cursor-pointer font-semibold text-primary-700">Commercial terms</summary>
                            <pre class="mt-2 overflow-auto whitespace-pre-wrap text-xs">{{ JSON.stringify(latestQuote(inquiry).terms_snapshot.commercial_terms, null, 2) }}</pre>
                          </details>
                          <p v-if="latestQuote(inquiry).terms_snapshot.platform_cancellation_policy?.version" class="mt-2 text-xs text-ink-500">Cancellation policy: {{ latestQuote(inquiry).terms_snapshot.platform_cancellation_policy.version }}</p>
                        </div>
                      </div>
                      <div class="flex gap-2">
                        <BaseButton variant="ghost" size="sm" :disabled="acceptingQuoteId !== null" @click="quoteToAccept = null">Cancel</BaseButton>
                        <BaseButton size="sm" :loading="acceptingQuoteId === latestQuote(inquiry).id" :disabled="acceptingQuoteId !== null" @click="acceptQuote(inquiry)">Accept quote & create booking</BaseButton>
                      </div>
                    </div>
                  </td>
                </tr>
              </template>
              <tr v-if="!inquiries.length"><td colspan="6" class="px-5 py-10 text-center text-ink-500">You have not sent any inquiries yet. <RouterLink to="/halls" class="ms-1 font-semibold text-primary-700 hover:underline">Browse halls →</RouterLink></td></tr>
            </tbody>
          </table>
        </div>
      </section>

      <section v-else-if="active === 'Bookings'" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-h3 font-semibold text-ink-900">Protected bookings</h2>
            <p class="mt-1 text-sm text-ink-500">Amounts, payment status, and protection status are loaded from your booking record.</p>
          </div>
          <BaseButton variant="ghost" size="sm" :disabled="bookingsLoading" @click="loadBookings">Refresh</BaseButton>
        </div>

        <p v-if="bookingsError" class="rounded-sm bg-danger/10 px-4 py-3 text-sm font-medium text-danger" role="alert">{{ bookingsError }}</p>
        <p v-if="bookingsLoading" class="rounded-md border border-line-200 bg-surface-100 p-8 text-center text-sm text-ink-500">Loading your bookings…</p>
        <div v-for="booking in bookings" v-else :key="booking.id" class="rounded-md border border-line-200 bg-surface-100 p-5">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <RouterLink v-if="booking.vendor?.slug" class="text-h4 font-semibold text-ink-900 hover:text-primary-700" :to="`/vendor/${booking.vendor.slug}`">{{ booking.vendor.business_name }}</RouterLink>
              <h3 v-else class="text-h4 font-semibold text-ink-900">Vendor unavailable</h3>
              <p class="mt-1 text-[14px] text-ink-500">{{ booking.reference }} · {{ date(booking.event_date) }} · <span class="capitalize">{{ label(booking.time_slot) }}</span></p>
              <p class="mt-1 text-xs text-ink-400"><span class="capitalize">{{ label(booking.event_type) }}</span><template v-if="booking.package?.name"> · {{ booking.package.name }}</template><template v-if="booking.guest_count"> · {{ booking.guest_count }} guests</template></p>
            </div>
            <span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :class="statusClass(booking.status)">{{ label(booking.status) }}</span>
          </div>

          <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-5">
            <div><dt class="text-xs font-medium text-ink-500">Total</dt><dd class="mt-1 font-semibold text-ink-900">{{ money(booking.total_amount, booking.currency) }}</dd></div>
            <div><dt class="text-xs font-medium text-ink-500">Deposit</dt><dd class="mt-1 font-semibold text-ink-900">{{ money(booking.deposit_amount, booking.currency) }}</dd></div>
            <div><dt class="text-xs font-medium text-ink-500">Paid</dt><dd class="mt-1 font-semibold text-ink-900">{{ money(booking.amount_paid, booking.currency) }}</dd></div>
            <div><dt class="text-xs font-medium text-ink-500">Payment</dt><dd class="mt-1 font-semibold capitalize text-ink-900">{{ label(booking.payment_status) }}</dd></div>
            <div><dt class="text-xs font-medium text-ink-500">Protection</dt><dd class="mt-1 font-semibold capitalize text-ink-900">{{ label(booking.protection_status) }}</dd></div>
          </dl>

          <div v-if="booking.status === 'pending' && booking.payment_status === 'unpaid'" class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-sm bg-primary-050 px-4 py-3">
            <p class="text-sm text-ink-700">Complete the protected deposit payment to secure this booking.</p>
            <BaseButton size="sm" :loading="payingBookingId === booking.id" :disabled="payingBookingId !== null" @click="payDeposit(booking)">Pay deposit</BaseButton>
          </div>
          <p v-if="booking.cancelled_at" class="mt-4 rounded-sm bg-danger/5 px-4 py-3 text-sm text-ink-600">Cancelled {{ date(booking.cancelled_at, { dateStyle: 'medium', timeStyle: 'short' }) }}<template v-if="booking.cancellation_reason"> · {{ booking.cancellation_reason }}</template></p>
        </div>
        <p v-if="!bookingsLoading && !bookings.length" class="rounded-md border border-line-200 bg-surface-100 p-8 text-center text-sm text-ink-500">You do not have any bookings yet.</p>
      </section>

      <MessagesPanel v-else-if="active === 'Messages'" />

      <section v-else-if="active === 'Favourites'" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div><h2 class="text-h3 font-semibold text-ink-900">Favourites</h2><p class="mt-1 text-sm text-ink-500">Your saved vendors are synced with your account.</p></div>
          <BaseButton variant="ghost" size="sm" :disabled="favourites.loading || favourites.pendingIds.length > 0" @click="favourites.hydrate(true).catch(() => {})">Refresh</BaseButton>
        </div>
        <p v-if="favourites.error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm font-medium text-danger" role="alert">{{ favourites.error }}</p>
        <p v-if="favourites.loading" class="rounded-md border border-line-200 bg-surface-100 p-8 text-center text-sm text-ink-500">Loading your favourites…</p>
        <div v-else-if="favourites.vendors.length" class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
          <div v-for="vendor in favourites.vendors" :key="vendor.id" class="space-y-2">
            <RouterLink :to="`/vendor/${vendor.slug}`"><VendorCard :vendor="vendor" /></RouterLink>
            <button type="button" class="w-full rounded-sm border border-line-200 px-3 py-2 text-sm font-semibold text-ink-600 hover:border-danger hover:text-danger disabled:opacity-50" :disabled="favourites.isPending(vendor.id)" @click="removeFavourite(vendor)">{{ favourites.isPending(vendor.id) ? 'Removing…' : 'Remove from favourites' }}</button>
          </div>
        </div>
        <div v-else class="rounded-md border border-line-200 bg-surface-100 p-8 text-center">
          <p class="text-sm text-ink-500">You have not saved any vendors yet.</p>
          <RouterLink to="/halls" class="mt-3 inline-block text-sm font-semibold text-primary-700">Discover vendors</RouterLink>
        </div>
      </section>

      <ReviewsCenter v-else-if="active === 'Reviews'" />
      <DisputesPanel v-else-if="active === 'Disputes'" />
      <SupportPanel v-else-if="active === 'Support'" />
      <CustomerProfileForm v-else-if="active === 'Profile & settings'" />
    </template>
  </DashboardShell>
</template>
