<script setup>
import { computed } from 'vue'
import DashboardShell from '@/components/dashboard/DashboardShell.vue'
import VendorCard from '@/components/vendor/VendorCard.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import CustomerProfileForm from '@/components/dashboard/CustomerProfileForm.vue'
import MessagesPanel from '@/components/dashboard/MessagesPanel.vue'
import SupportPanel from '@/components/dashboard/SupportPanel.vue'
import DisputesPanel from '@/components/dashboard/DisputesPanel.vue'
import ReviewsCenter from '@/components/dashboard/ReviewsCenter.vue'
import { customer, statusColor } from '@/data/dashboard'
import { vendors } from '@/data/mock'
import { toast } from '@/lib/toast'
import { payInitiate, payTestConfirm } from '@/services/data'
import { useMarketplaceStore } from '@/stores/marketplace'

const market = useMarketplaceStore()
async function payDeposit(b) {
  try {
    const r = await payInitiate(b.id, 'deposit')
    if (r.mode === 'redirect' && r.url) { window.location.href = r.url; return }
    if (r.payment_id) await payTestConfirm(r.payment_id)
  } catch { /* offline/demo */ }
  market.payDeposit(b.ref)
  toast('Deposit paid — your booking is secured')
}

const nav = [
  { label: 'My inquiries', key: 'inquiries', active: true }, { label: 'Bookings', key: 'bookings' }, { label: 'Messages', key: 'messages' },
  { label: 'Favourites' }, { label: 'Reviews' }, { label: 'Disputes', key: 'disputes' }, { label: 'Support', key: 'support' }, { label: 'Profile & settings' },
]
const saved = computed(() => customer.favourites.map((s) => vendors.find((v) => v.slug === s)).filter(Boolean))
const fmt = (n) => Number(n).toLocaleString()
const chip = (s) => ({ color: statusColor[s].fg, background: statusColor[s].bg })
</script>

<template>
  <DashboardShell role="My account" :nav="nav">
    <template #default="{ active }">

      <!-- INQUIRIES -->
      <div v-if="active === 'My inquiries'" class="rounded-md border border-line-200 bg-surface-100">
        <div class="border-b border-line-200 px-5 py-3"><h3 class="text-h4 font-semibold text-ink-900">My inquiries</h3></div>
        <table class="w-full text-[14px]">
          <thead class="text-[12px] uppercase tracking-wide text-ink-500">
            <tr class="border-b border-line-200">
              <th class="px-5 py-2 text-start font-semibold">Reference</th>
              <th class="px-5 py-2 text-start font-semibold">Vendor</th>
              <th class="px-5 py-2 text-start font-semibold">Event date</th>
              <th class="px-5 py-2 text-start font-semibold">Status</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="i in market.inquiries" :key="i.ref" class="border-b border-line-200 last:border-0">
              <td class="px-5 py-3 font-medium text-ink-700">{{ i.ref }}</td>
              <td class="px-5 py-3 text-ink-900">{{ i.vendor }}</td>
              <td class="px-5 py-3 text-ink-500">{{ i.date }}</td>
              <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(i.status)">{{ i.status }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- BOOKINGS -->
      <div v-else-if="active === 'Bookings'" class="space-y-4">
        <div v-for="b in market.bookings" :key="b.ref" class="rounded-md border border-line-200 bg-surface-100 p-5">
          <div class="flex items-start justify-between">
            <div>
              <h3 class="text-h4 font-semibold text-ink-900">{{ b.vendor }}</h3>
              <p class="mt-1 text-[14px] text-ink-500">{{ b.ref }} · {{ b.date }}</p>
            </div>
            <span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(b.status)">{{ b.status }}</span>
          </div>
          <div class="mt-4 flex flex-wrap items-center gap-6 text-[14px]">
            <span class="text-ink-500">Total: <span class="font-semibold text-ink-900">EGP {{ fmt(b.total) }}</span></span>
            <span class="text-ink-500">Payment: <span class="font-semibold capitalize text-ink-900">{{ b.payment }}</span></span>
            <BaseButton v-if="b.payment === 'unpaid'" size="sm" @click="payDeposit(b)">Pay deposit</BaseButton>
          </div>
          <div class="mt-4 flex items-center gap-2 text-[12px] text-ink-500">
            <span class="rounded-pill bg-success/15 px-2 py-1 font-semibold text-success">Confirmed</span> →
            <span class="rounded-pill bg-primary-100 px-2 py-1 font-semibold text-primary-700">Deposit paid</span> →
            <span class="rounded-pill bg-line-200 px-2 py-1 font-semibold text-ink-500">Completed</span>
          </div>
        </div>
      </div>

      <!-- FAVOURITES -->
      <MessagesPanel v-else-if="active === 'Messages'" />

      <!-- FAVOURITES -->
      <div v-else-if="active === 'Favourites'" class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <RouterLink v-for="v in saved" :key="v.id" :to="`/vendor/${v.slug}`"><VendorCard :vendor="v" /></RouterLink>
      </div>

      <!-- REVIEWS -->
      <ReviewsCenter v-else-if="active === 'Reviews'" />

      <!-- PROFILE -->
      <SupportPanel v-else-if="active === 'Support'" />
      <DisputesPanel v-else-if="active === 'Disputes'" />

      <!-- PROFILE -->
      <CustomerProfileForm v-else />

    </template>
  </DashboardShell>
</template>
