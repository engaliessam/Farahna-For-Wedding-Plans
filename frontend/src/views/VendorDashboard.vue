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
import InsightsPanel from '@/components/dashboard/InsightsPanel.vue'
import { getVendorDashboard } from '@/services/data'
import { fetchVendorApplication } from '@/services/trust'
import { useRouter } from 'vue-router'

const router = useRouter()

const nav = [
  { label: 'Overview', active: true }, { label: 'Insights', key: 'insights' }, { label: 'Profile' }, { label: 'Media' },
  { label: 'Packages & services' }, { label: 'CRM calendar' }, { label: 'Inquiries' },
  { label: 'Bookings', key: 'bookings' }, { label: 'Messages', key: 'messages' }, { label: 'Disputes', key: 'disputes' }, { label: 'Reviews' }, { label: 'Billing & commission', key: 'billing' }, { label: 'Support', key: 'support' },
]
const emptyVendor = { name: '', slug: '', profile: null, kpis: [], inquiries: [], roi: { active: false }, subscription: null, protected_finance: null, commission: [] }
const vendor = ref(emptyVendor)
const loadError = ref('')
onMounted(async () => {
  // New vendors (no business yet, or still under review) belong on the sign-up page.
  try {
    const application = await fetchVendorApplication()
    if (application.data?.status !== 'active') {
      router.replace('/join')
      return
    }
  } catch {
    // Fall through: the overview call below reports the real problem.
  }
  try {
    vendor.value = await getVendorDashboard()
  } catch (error) {
    loadError.value = error.response?.data?.message || 'Vendor dashboard data is temporarily unavailable.'
  }
})

const commissionRate = computed(() => vendor.value.subscription?.commission_rate ?? 10)
const fmt = (n) => Number(n).toLocaleString()
const chip = (status) => ['accepted', 'converted'].includes(status)
  ? { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' }
  : ['declined', 'closed'].includes(status)
    ? { color: 'var(--color-danger)', background: 'rgb(254 226 226)' }
    : { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' }
const viewAll = () => router.replace({ query: { section: 'inquiries' } })
const profileUpdated = (profile) => {
  vendor.value.profile = profile
  vendor.value.name = profile.business_name
  vendor.value.slug = profile.slug
}
</script>

<template>
  <DashboardShell role="Vendor console" :nav="nav">
    <template #default="{ active }">

      <!-- OVERVIEW -->
      <template v-if="active === 'Overview'">
        <p class="mb-5 text-[14px] text-ink-500">{{ vendor.name }}</p>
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
              <tr v-for="i in vendor.inquiries || []" :key="i.ref" class="border-b border-line-200 last:border-0">
                <td class="px-5 py-3 font-medium text-ink-700">{{ i.ref }}</td>
                <td class="px-5 py-3 text-ink-900">{{ i.customer }}</td>
                <td class="px-5 py-3 text-ink-500">{{ i.date }} · {{ i.type }}</td>
                <td class="px-5 py-3 text-ink-500">{{ i.guests }}</td>
                <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(i.status)">{{ i.status }}</span></td>
                <td class="px-5 py-3"><button class="text-[13px] font-semibold text-primary-700" @click="viewAll">Open</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <!-- SUB-PAGES -->
      <InsightsPanel v-else-if="active === 'Insights'" />
      <ProfileEditor v-else-if="active === 'Profile'" :vendor="vendor" @updated="profileUpdated" />
      <MediaManager v-else-if="active === 'Media'" :vendor="vendor.profile" />
      <PackagesEditor v-else-if="active === 'Packages & services'" />
      <AvailabilityCalendar v-else-if="active === 'CRM calendar'" />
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
