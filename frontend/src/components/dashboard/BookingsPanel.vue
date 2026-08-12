<script setup>
import { statusColor } from '@/data/dashboard'
import { bookingComplete } from '@/services/data'
import { toast } from '@/lib/toast'
import { useMarketplaceStore } from '@/stores/marketplace'

defineProps({ vendor: { type: Object, required: true } })
const market = useMarketplaceStore()
const chip = (s) => {
  const c = statusColor[s] || { fg: 'var(--color-ink-500)', bg: 'var(--color-line-200)' }
  return { color: c.fg, background: c.bg }
}
const fmt = (n) => Number(n).toLocaleString()
async function completeBooking(b) {
  try {
    if (!b.id) throw new Error('This demo booking is not connected to the API.')
    await bookingComplete(b.id)
    market.setBookingStatus(b.ref, 'completed')
    toast(`Completed ${b.ref} — commission attributed`)
  } catch (error) {
    toast(error.response?.data?.message || error.message || 'Could not complete this booking.', 'error')
  }
}
</script>

<template>
  <div class="rounded-md border border-line-200 bg-surface-100">
    <div class="border-b border-line-200 px-5 py-3"><h3 class="text-h4 font-semibold text-ink-900">Bookings</h3></div>
    <table class="w-full text-[14px]">
      <thead class="text-[12px] uppercase tracking-wide text-ink-500">
        <tr class="border-b border-line-200">
          <th class="px-5 py-2 text-start font-semibold">Reference</th>
          <th class="px-5 py-2 text-start font-semibold">Customer</th>
          <th class="px-5 py-2 text-start font-semibold">Event date</th>
          <th class="px-5 py-2 text-start font-semibold">Total</th>
          <th class="px-5 py-2 text-start font-semibold">Payment</th>
          <th class="px-5 py-2 text-start font-semibold">Status</th>
          <th class="px-5 py-2 text-end font-semibold">Action</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="b in market.bookings" :key="b.ref" class="border-b border-line-200 last:border-0">
          <td class="px-5 py-3 font-medium text-ink-700">{{ b.ref }}</td>
          <td class="px-5 py-3 text-ink-900">{{ b.customer }}</td>
          <td class="px-5 py-3 text-ink-500">{{ b.date }}</td>
          <td class="px-5 py-3 font-semibold text-ink-900">EGP {{ fmt(b.total) }}</td>
          <td class="px-5 py-3 capitalize text-ink-500">{{ b.payment }}</td>
          <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(b.status)">{{ b.status }}</span></td>
          <td class="px-5 py-3 text-end">
            <span v-if="b.status === 'pending'" class="text-[13px] text-ink-500">Awaiting payment</span>
            <button v-else-if="b.status === 'confirmed' || b.status === 'deposit_paid'" class="text-[13px] font-semibold text-success" @click="completeBooking(b)">Mark completed</button>
            <span v-else class="text-ink-300">—</span>
          </td>
        </tr>
        <tr v-if="!market.bookings.length"><td colspan="7" class="px-5 py-6 text-center text-ink-500">No bookings yet.</td></tr>
      </tbody>
    </table>
  </div>
</template>
