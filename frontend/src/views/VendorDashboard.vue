<script setup>
import { ref, computed, onMounted } from 'vue'
import DashboardShell from '@/components/dashboard/DashboardShell.vue'
import StatTile from '@/components/dashboard/StatTile.vue'
import MediaManager from '@/components/dashboard/MediaManager.vue'
import PackagesEditor from '@/components/dashboard/PackagesEditor.vue'
import AvailabilityCalendar from '@/components/dashboard/AvailabilityCalendar.vue'
import InquiriesPanel from '@/components/dashboard/InquiriesPanel.vue'
import BookingsPanel from '@/components/dashboard/BookingsPanel.vue'
import BillingPanel from '@/components/dashboard/BillingPanel.vue'
import ProfileEditor from '@/components/dashboard/ProfileEditor.vue'
import MessagesPanel from '@/components/dashboard/MessagesPanel.vue'
import SupportPanel from '@/components/dashboard/SupportPanel.vue'
import DisputesPanel from '@/components/dashboard/DisputesPanel.vue'
import ReviewsCenter from '@/components/dashboard/ReviewsCenter.vue'
import { vendor as mockVendor, statusColor } from '@/data/dashboard'
import { demoDataEnabled, getVendorDashboard } from '@/services/data'
import { toast } from '@/lib/toast'
import { useMarketplaceStore } from '@/stores/marketplace'

const market = useMarketplaceStore()

const nav = [
  { label: 'Overview', active: true }, { label: 'Profile' }, { label: 'Media' },
  { label: 'Packages & services' }, { label: 'Availability' }, { label: 'Inquiries' },
  { label: 'Bookings', key: 'bookings' }, { label: 'Messages', key: 'messages' }, { label: 'Disputes', key: 'disputes' }, { label: 'Reviews' }, { label: 'Billing & commission', key: 'billing' }, { label: 'Support', key: 'support' },
]
// Mock for instant paint, then hydrate from `GET /vendor/overview`.
const emptyVendor = { name: '', kpis: [], roi: { active: false }, subscription: null, protected_finance: null }
const vendor = ref(demoDataEnabled ? mockVendor : emptyVendor)
const live = ref(false)
const loadError = ref('')
onMounted(async () => {
  try {
    const response = await getVendorDashboard()
    vendor.value = response.data
    live.value = response.live
  } catch (error) {
    loadError.value = error.response?.data?.message || 'Vendor dashboard data is temporarily unavailable.'
  }
})

const commissionRate = computed(() => vendor.value.subscription?.commission_rate ?? 10)
const fmt = (n) => Number(n).toLocaleString()
const reply = (i) => toast(`Reply drafted · ${i.customer}`)
const viewAll = () => toast('Open the Inquiries tab for the full pipeline')
</script>

<template>
  <DashboardShell role="Vendor console" :nav="nav">
    <template #default="{ active }">

      <!-- OVERVIEW -->
      <template v-if="active === 'Overview'">
        <p class="mb-5 text-[14px] text-ink-500">{{ vendor.name }}<span v-if="demoDataEnabled && !live"> · demo data (API offline)</span></p>
        <p v-if="loadError" class="mb-5 rounded-md border border-danger/30 bg-danger/5 px-4 py-3 text-[14px] text-danger" role="alert">{{ loadError }}</p>

        <RouterLink to="/claim"
          class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-md border border-primary-100 bg-primary-050 p-4">
          <span class="text-[14px] text-ink-700">Already on Farahna from our directory? <span class="font-semibold text-primary-700">Claim your business</span> to manage it.</span>
          <span class="rounded-pill bg-primary-700 px-4 py-1.5 text-[13px] font-semibold text-white">Claim a listing →</span>
        </RouterLink>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
          <StatTile v-for="k in vendor.kpis" :key="k.label" v-bind="k" />
        </div>

        <div class="mt-6 rounded-md border border-line-200 bg-surface-100 p-5">
          <div class="flex items-center justify-between">
            <h3 class="text-h4 font-semibold text-ink-900">{{ vendor.subscription?.name || 'Starter' }} plan</h3>
            <span class="rounded-pill px-3 py-1 text-[12px] font-semibold"
              :style="vendor.roi.active ? { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' } : { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' }">
              {{ commissionRate }}% confirmed-booking commission
            </span>
          </div>
          <p class="mt-2 text-[13px] text-ink-500">
            No enquiry fee. Commission is recorded only after a protected payment succeeds.
            <span v-if="vendor.protected_finance">Pending payout: EGP {{ fmt(vendor.protected_finance.pending_payout) }}.</span>
          </p>
        </div>

        <div class="mt-6 rounded-md border border-line-200 bg-surface-100">
          <div class="flex items-center justify-between border-b border-line-200 px-5 py-3">
            <h3 class="text-h4 font-semibold text-ink-900">Recent inquiries</h3>
            <button class="text-[13px] font-semibold text-primary-700" @click="viewAll">View all</button>
          </div>
          <table class="w-full text-[14px]">
            <thead class="text-[12px] uppercase tracking-wide text-ink-500">
              <tr class="border-b border-line-200">
                <th class="px-5 py-2 text-start font-semibold">Reference</th>
                <th class="px-5 py-2 text-start font-semibold">Customer</th>
                <th class="px-5 py-2 text-start font-semibold">Event date</th>
                <th class="px-5 py-2 text-start font-semibold">Guests</th>
                <th class="px-5 py-2 text-start font-semibold">Status</th>
                <th class="px-5 py-2"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="i in market.inquiries.slice(0, 6)" :key="i.ref" class="border-b border-line-200 last:border-0">
                <td class="px-5 py-3 font-medium text-ink-700">{{ i.ref }}</td>
                <td class="px-5 py-3 text-ink-900">{{ i.customer }}</td>
                <td class="px-5 py-3 text-ink-500">{{ i.date }} · {{ i.type }}</td>
                <td class="px-5 py-3 text-ink-500">{{ i.guests }}</td>
                <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="{ color: statusColor[i.status].fg, background: statusColor[i.status].bg }">{{ i.status }}</span></td>
                <td class="px-5 py-3"><button class="text-[13px] font-semibold text-primary-700" @click="reply(i)">Reply</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <!-- SUB-PAGES -->
      <ProfileEditor v-else-if="active === 'Profile'" :vendor="vendor" />
      <MediaManager v-else-if="active === 'Media'" />
      <PackagesEditor v-else-if="active === 'Packages & services'" />
      <AvailabilityCalendar v-else-if="active === 'Availability'" />
      <InquiriesPanel v-else-if="active === 'Inquiries'" :vendor="vendor" />
      <BookingsPanel v-else-if="active === 'Bookings'" :vendor="vendor" />
      <MessagesPanel v-else-if="active === 'Messages'" />
      <ReviewsCenter v-else-if="active === 'Reviews'" />
      <BillingPanel v-else-if="active === 'Billing & commission'" :vendor="vendor" />
      <SupportPanel v-else-if="active === 'Support'" />
      <DisputesPanel v-else-if="active === 'Disputes'" />

    </template>
  </DashboardShell>
</template>
