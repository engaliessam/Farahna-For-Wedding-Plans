<script setup>
import { ref, computed, onMounted } from 'vue'
import DashboardShell from '@/components/dashboard/DashboardShell.vue'
import StatTile from '@/components/dashboard/StatTile.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import VendorsPanel from '@/components/dashboard/VendorsPanel.vue'
import ModerationPanel from '@/components/dashboard/ModerationPanel.vue'
import SupportPanel from '@/components/dashboard/SupportPanel.vue'
import DisputesPanel from '@/components/dashboard/DisputesPanel.vue'
import ReviewsCenter from '@/components/dashboard/ReviewsCenter.vue'
import { statusColor } from '@/data/dashboard'
import { getAdminDashboard, getFunnel } from '@/services/data'
import { approveVendor, fetchAdminVendors, rejectVendor } from '@/services/trust'
import { toast } from '@/lib/toast'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const isAdmin = computed(() => auth.role === 'admin')
const fullNav = [
  { label: 'Dashboard', active: true }, { label: 'Vendor onboarding' }, { label: 'Vendors' },
  { label: 'Moderation' }, { label: 'Reviews', key: 'reviews' }, { label: 'Disputes', key: 'disputes' }, { label: 'Support', key: 'support' }, { label: 'Commission & ROI' }, { label: 'Campaigns' }, { label: 'Reports' },
]
const nav = computed(() => isAdmin.value ? fullNav : [
  { label: 'Vendor onboarding', active: true },
  { label: 'Vendors' },
  { label: 'Support', key: 'support' },
])
const emptyAdmin = { kpis: [], byCategory: [], onboarding: [], commission: [] }
const admin = ref(emptyAdmin)
const funnel = ref(null)
const loadError = ref('')
onMounted(async () => {
  try {
    if (!isAdmin.value) {
      const response = await fetchAdminVendors({ status: 'pending', per_page: 30 })
      admin.value = {
        ...emptyAdmin,
        onboarding: (response.data || []).map((vendor) => ({
          ...vendor,
          submitted: '—',
        })),
      }
      return
    }
    const [dashboardResponse, funnelResponse] = await Promise.all([getAdminDashboard(), getFunnel()])
    admin.value = dashboardResponse
    funnel.value = funnelResponse
  } catch (error) {
    loadError.value = error.response?.data?.message || 'Admin dashboard data is temporarily unavailable.'
  }
})

const maxCat = computed(() => Math.max(1, ...admin.value.byCategory.map((c) => c.count)))
const fmt = (n) => Number(n).toLocaleString()
const chip = (s) => {
  const colors = statusColor[s] || { fg: 'var(--color-ink-500)', bg: 'var(--color-line-200)' }
  return { color: colors.fg, background: colors.bg }
}
const vendorRowKey = (vendor, scope) => vendor.id ?? vendor.vendor_id
  ?? [scope, vendor.slug, vendor.reference, vendor.vendor, vendor.name, vendor.category, vendor.area].filter(Boolean).join(':')
async function resolveOnboarding(o, action) {
  try {
    if (o.id && action === 'Approved') {
      const rawThreshold = window.prompt('ROI threshold in EGP (0 starts commission immediately):', '0')
      if (rawThreshold === null || Number.isNaN(Number(rawThreshold)) || Number(rawThreshold) < 0) return
      const reason = window.prompt('Record the approval reason:', 'Identity and listing details verified')?.trim()
      if (!reason || reason.length < 5) return
      await approveVendor(o.id, { commission_rate: 10, roi_threshold: Number(rawThreshold), verification_status: 'verified', reason })
    } else if (o.id && action === 'Rejected') {
      const reason = window.prompt('Record the rejection reason:', '')?.trim()
      if (!reason || reason.length < 10) return
      await rejectVendor(o.id, reason)
    }
    admin.value.onboarding = admin.value.onboarding.filter((x) => x !== o)
    toast(`${action} · ${o.name}`)
  } catch (error) {
    toast(error.response?.data?.message || `Could not update ${o.name}.`, 'error')
  }
}
</script>

<template>
  <DashboardShell :role="isAdmin ? 'Administrator' : 'PR onboarding'" :nav="nav">
    <template #default="{ active }">

      <!-- DASHBOARD -->
      <template v-if="active === 'Dashboard'">
        <p v-if="loadError" class="mb-4 rounded-md border border-danger/30 bg-danger/5 px-4 py-3 text-[14px] text-danger" role="alert">{{ loadError }}</p>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-3 xl:grid-cols-6">
          <StatTile v-for="k in admin.kpis" :key="k.label" v-bind="k" />
        </div>
        <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
          <div class="rounded-md border border-line-200 bg-surface-100 p-5">
            <h3 class="text-h4 font-semibold text-ink-900">Vendors by category</h3>
            <div class="mt-4 space-y-3">
              <div v-for="c in admin.byCategory" :key="c.cat">
                <div class="flex justify-between text-[13px]"><span class="text-ink-700">{{ c.cat }}</span><span class="font-semibold text-ink-900">{{ c.count }}</span></div>
                <div class="mt-1 h-2 w-full overflow-hidden rounded-pill bg-primary-100">
                  <div class="h-full rounded-pill bg-primary-700" :style="{ width: (c.count / maxCat * 100) + '%' }" />
                </div>
              </div>
            </div>
          </div>
          <div class="rounded-md border border-line-200 bg-surface-100 lg:col-span-2">
            <div class="border-b border-line-200 px-5 py-3"><h3 class="text-h4 font-semibold text-ink-900">Onboarding queue</h3></div>
            <table class="w-full text-[14px]">
              <tbody>
                <tr v-for="o in admin.onboarding" :key="vendorRowKey(o, 'dashboard-onboarding')" class="border-b border-line-200 last:border-0">
                  <td class="px-5 py-3 font-medium text-ink-900">{{ o.name }}</td>
                  <td class="px-5 py-3 text-ink-500">{{ o.category }} · {{ o.area }}</td>
                  <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(o.status)">{{ o.status }}</span></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-if="funnel" class="mt-6 rounded-md border border-line-200 bg-surface-100 p-5">
          <h3 class="text-h4 font-semibold text-ink-900">Conversion funnel <span class="text-[13px] font-normal text-ink-500">· last {{ funnel.range_days }} days</span></h3>
          <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
            <div v-for="s in funnel.steps" :key="s.key" class="rounded-md bg-surface-50 p-3">
              <p class="text-[12px] text-ink-500">{{ s.label }}</p>
              <p class="text-h3 font-semibold text-ink-900">{{ fmt(s.count) }}</p>
              <p v-if="s.rate !== null" class="text-[12px] font-semibold text-primary-700">{{ s.rate }}% of prev.</p>
            </div>
          </div>
          <div v-if="funnel.top_vendors?.length" class="mt-4">
            <p class="text-[12px] font-semibold uppercase tracking-wide text-ink-300">Most viewed</p>
            <div class="mt-2 flex flex-wrap gap-2">
              <span v-for="t in funnel.top_vendors" :key="vendorRowKey(t, 'funnel')" class="rounded-pill bg-primary-50 px-3 py-1 text-[13px] text-primary-700">{{ t.vendor }} · {{ fmt(t.views) }}</span>
            </div>
          </div>
        </div>
      </template>

      <!-- VENDOR ONBOARDING -->
      <div v-else-if="active === 'Vendor onboarding'" class="rounded-md border border-line-200 bg-surface-100">
        <div class="border-b border-line-200 px-5 py-3"><h3 class="text-h4 font-semibold text-ink-900">Vendor onboarding queue</h3></div>
        <table class="w-full text-[14px]">
          <thead class="text-[12px] uppercase tracking-wide text-ink-500">
            <tr class="border-b border-line-200">
              <th class="px-5 py-2 text-start font-semibold">Vendor</th>
              <th class="px-5 py-2 text-start font-semibold">Category</th>
              <th class="px-5 py-2 text-start font-semibold">Area</th>
              <th class="px-5 py-2 text-start font-semibold">Submitted</th>
              <th class="px-5 py-2 text-start font-semibold">Status</th>
              <th class="px-5 py-2 text-end font-semibold">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="o in admin.onboarding" :key="vendorRowKey(o, 'onboarding')" class="border-b border-line-200 last:border-0">
              <td class="px-5 py-3 font-medium text-ink-900">{{ o.name }}</td>
              <td class="px-5 py-3 text-ink-500">{{ o.category }}</td>
              <td class="px-5 py-3 text-ink-500">{{ o.area }}</td>
              <td class="px-5 py-3 text-ink-500">{{ o.submitted }}</td>
              <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(o.status)">{{ o.status }}</span></td>
              <td class="px-5 py-3 text-end">
                <button v-if="isAdmin" class="text-[13px] font-semibold text-success" @click="resolveOnboarding(o, 'Approved')">Approve</button>
                <button class="ms-3 text-[13px] font-semibold text-danger" @click="resolveOnboarding(o, 'Rejected')">Reject</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- VENDORS / MODERATION -->
      <VendorsPanel v-else-if="active === 'Vendors'" />
      <ModerationPanel v-else-if="active === 'Moderation'" />
      <SupportPanel v-else-if="active === 'Support'" />
      <DisputesPanel v-else-if="active === 'Disputes'" />
      <ReviewsCenter v-else-if="active === 'Reviews'" />

      <!-- COMMISSION & ROI -->
      <div v-else-if="active === 'Commission & ROI'" class="rounded-md border border-line-200 bg-surface-100">
        <div class="border-b border-line-200 px-5 py-3"><h3 class="text-h4 font-semibold text-ink-900">Commission after the ROI threshold</h3></div>
        <table class="w-full text-[14px]">
          <thead class="text-[12px] uppercase tracking-wide text-ink-500">
            <tr class="border-b border-line-200">
              <th class="px-5 py-2 text-start font-semibold">Vendor</th>
              <th class="px-5 py-2 text-start font-semibold">ROI reached</th>
              <th class="px-5 py-2 text-start font-semibold">Cumulative / threshold</th>
              <th class="px-5 py-2 text-end font-semibold">Commission accrued</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="c in admin.commission" :key="vendorRowKey(c, 'commission')" class="border-b border-line-200 last:border-0">
              <td class="px-5 py-3 font-medium text-ink-900">{{ c.vendor }}</td>
              <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold" :style="c.roi ? { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' } : { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' }">{{ c.roi ? 'Yes' : 'Not yet' }}</span></td>
              <td class="px-5 py-3 text-ink-500">EGP {{ fmt(c.cumulative) }} / {{ fmt(c.threshold) }}</td>
              <td class="px-5 py-3 text-end font-semibold text-primary-700">EGP {{ fmt(c.accrued) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- PLACEHOLDER (Campaigns, Reports) -->
      <div v-else class="rounded-md border border-dashed border-line-200 bg-surface-100 p-12 text-center text-ink-500">
        <p class="text-h4 font-semibold text-ink-700">{{ active }}</p>
        <p class="mt-1 text-[14px]">Specified in Deliverable 1 §5.10 — build next using the same shell.</p>
      </div>

    </template>
  </DashboardShell>
</template>
