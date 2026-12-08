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
import { useL } from '@/i18n'
import { statusLabel } from '@/lib/labels'

const router = useRouter()
const L = useL()

const nav = [
  { label: 'Overview', labelAr: 'نظرة عامة', active: true }, { label: 'Insights', labelAr: 'الأداء', key: 'insights' }, { label: 'Profile', labelAr: 'الصفحة' }, { label: 'Media', labelAr: 'الصور' },
  { label: 'Packages & services', labelAr: 'الباقات والخدمات' }, { label: 'CRM calendar', labelAr: 'المواعيد' }, { label: 'Inquiries', labelAr: 'الاستفسارات' },
  { label: 'Bookings', labelAr: 'الحجوزات', key: 'bookings' }, { label: 'Messages', labelAr: 'الرسائل', key: 'messages' }, { label: 'Disputes', labelAr: 'النزاعات', key: 'disputes' }, { label: 'Reviews', labelAr: 'التقييمات' }, { label: 'Billing & commission', labelAr: 'الاشتراك والعمولة', key: 'billing' }, { label: 'Support', labelAr: 'المساعدة', key: 'support' },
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
    loadError.value = error.response?.data?.message || L('Vendor dashboard data is temporarily unavailable.', 'بيانات لوحة التحكم مش متاحة دلوقتي.')
  }
})

const commissionRate = computed(() => vendor.value.subscription?.commission_rate ?? 10)
const fmt = (n) => Number(n).toLocaleString(L('en-GB', 'ar-EG'))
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
  <DashboardShell role="Vendor console" role-ar="لوحة المورّد" :nav="nav">
    <template #default="{ active }">

      <!-- OVERVIEW -->
      <template v-if="active === 'Overview'">
        <p class="mb-5 text-[14px] text-ink-500">{{ vendor.name }}</p>
        <p v-if="loadError" class="mb-5 rounded-md border border-danger/30 bg-danger/5 px-4 py-3 text-[14px] text-danger" role="alert">{{ loadError }}</p>

        <RouterLink to="/claim"
          class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-md border border-primary-100 bg-primary-050 p-4">
          <span class="text-[14px] text-ink-700">{{ L('Already listed on Farahna?', 'نشاطك موجود على فرحنا؟') }} <span class="font-semibold text-primary-700">{{ L('Claim your business', 'استلم صفحتك') }}</span> {{ L('to manage it.', 'علشان تديرها.') }}</span>
          <span class="rounded-pill bg-primary-700 px-4 py-1.5 text-[13px] font-semibold text-white">{{ L('Claim a listing →', 'استلم صفحة ←') }}</span>
        </RouterLink>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
          <StatTile v-for="k in vendor.kpis" :key="k.label" v-bind="k" />
        </div>

        <div class="mt-6 rounded-md border border-line-200 bg-surface-100 p-5">
          <div class="flex items-center justify-between">
            <h3 class="text-h4 font-semibold text-ink-900">{{ L('Plan:', 'الباقة:') }} {{ vendor.subscription?.name || L('Starter', 'البداية') }}</h3>
            <span class="rounded-pill px-3 py-1 text-[12px] font-semibold"
              :style="vendor.roi.active ? { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' } : { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' }">
              {{ L(`${commissionRate}% commission on confirmed bookings`, `عمولة ${commissionRate}% على الحجوزات المؤكدة`) }}
            </span>
          </div>
          <p class="mt-2 text-[13px] text-ink-500">
            {{ L('No fee per inquiry. Commission is only recorded after a protected payment succeeds.', 'مفيش رسوم على الاستفسار. العمولة بتتحسب بس بعد ما الدفع المحمي ينجح.') }}
            <span v-if="vendor.protected_finance">{{ L('Pending payout:', 'مستحقات في الطريق:') }} {{ fmt(vendor.protected_finance.pending_payout) }} {{ L('EGP', 'ج.م') }}.</span>
          </p>
        </div>

        <div class="mt-6 rounded-md border border-line-200 bg-surface-100">
          <div class="flex items-center justify-between border-b border-line-200 px-5 py-3">
            <h3 class="text-h4 font-semibold text-ink-900">{{ L('Recent inquiries', 'آخر الاستفسارات') }}</h3>
            <button class="text-[13px] font-semibold text-primary-700" @click="viewAll">{{ L('View all', 'عرض الكل') }}</button>
          </div>
          <p v-if="!(vendor.inquiries || []).length" class="px-5 py-8 text-center text-[14px] text-ink-500">{{ L('No inquiries yet. Couples who contact you will show up here.', 'لسه مفيش استفسارات. العرسان اللي هيتواصلوا معاك هيظهروا هنا.') }}</p>
          <div v-else class="overflow-x-auto"><table class="w-full min-w-[40rem] text-[14px]">
            <thead class="text-[12px] uppercase tracking-wide text-ink-500">
              <tr class="border-b border-line-200">
                <th class="px-5 py-2 text-start font-semibold">{{ L('Reference', 'الرقم') }}</th>
                <th class="px-5 py-2 text-start font-semibold">{{ L('Customer', 'العميل') }}</th>
                <th class="px-5 py-2 text-start font-semibold">{{ L('Event date', 'تاريخ المناسبة') }}</th>
                <th class="px-5 py-2 text-start font-semibold">{{ L('Guests', 'المعازيم') }}</th>
                <th class="px-5 py-2 text-start font-semibold">{{ L('Status', 'الحالة') }}</th>
                <th class="px-5 py-2"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="i in vendor.inquiries || []" :key="i.ref" class="border-b border-line-200 last:border-0">
                <td class="px-5 py-3 font-medium text-ink-700">{{ i.ref }}</td>
                <td class="px-5 py-3 text-ink-900">{{ i.customer }}</td>
                <td class="px-5 py-3 text-ink-500">{{ i.date }} · {{ statusLabel(i.type, L('en', 'ar')) }}</td>
                <td class="px-5 py-3 text-ink-500">{{ i.guests }}</td>
                <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(i.status)">{{ statusLabel(i.status, L('en', 'ar')) }}</span></td>
                <td class="px-5 py-3"><button class="text-[13px] font-semibold text-primary-700" @click="viewAll">{{ L('Open', 'فتح') }}</button></td>
              </tr>
            </tbody>
          </table></div>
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
