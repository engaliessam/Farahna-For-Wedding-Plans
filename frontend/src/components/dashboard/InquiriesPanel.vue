<script setup>
import { ref } from 'vue'
import { statusColor } from '@/data/dashboard'
import { toast } from '@/lib/toast'
import { whatsappUrl } from '@/lib/contact'
import { useMarketplaceStore } from '@/stores/marketplace'

defineProps({ vendor: { type: Object, required: true } })
const market = useMarketplaceStore()
const chip = (s) => {
  const c = statusColor[s] || { fg: 'var(--color-ink-500)', bg: 'var(--color-line-200)' }
  return { color: c.fg, background: c.bg }
}

const quotingRef = ref(null)
const amount = ref('')
function startQuote(i) { quotingRef.value = i.ref; amount.value = i.quote || '' }
function saveQuote(i) {
  const a = Number(amount.value)
  if (a > 0) { market.quoteInquiry(i.ref, a); toast(`Quote EGP ${a.toLocaleString()} · ${i.ref}`) }
  quotingRef.value = null
}
function wa(i) {
  const url = whatsappUrl(i.phone)
  if (url) window.open(url, '_blank', 'noopener')
  else toast(`Opening WhatsApp · ${i.customer}`)
}
</script>

<template>
  <div class="rounded-md border border-line-200 bg-surface-100">
    <div class="border-b border-line-200 px-5 py-3"><h3 class="text-h4 font-semibold text-ink-900">Inquiries pipeline</h3></div>
    <table class="w-full text-[14px]">
      <thead class="text-[12px] uppercase tracking-wide text-ink-500">
        <tr class="border-b border-line-200">
          <th class="px-5 py-2 text-start font-semibold">Reference</th>
          <th class="px-5 py-2 text-start font-semibold">Customer</th>
          <th class="px-5 py-2 text-start font-semibold">Event</th>
          <th class="px-5 py-2 text-start font-semibold">Status</th>
          <th class="px-5 py-2 text-end font-semibold">Action</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="i in market.inquiries" :key="i.ref" class="border-b border-line-200 last:border-0">
          <td class="px-5 py-3 font-medium text-ink-700">{{ i.ref }}</td>
          <td class="px-5 py-3 text-ink-900">{{ i.customer }}<div class="text-[12px] text-ink-300">{{ i.vendor }}</div></td>
          <td class="px-5 py-3 text-ink-500">{{ i.date }} · {{ i.type }}<span v-if="i.guests"> · {{ i.guests }} guests</span></td>
          <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(i.status)">{{ i.status }}</span></td>
          <td class="px-5 py-3 text-end">
            <template v-if="quotingRef === i.ref">
              <input v-model="amount" type="number" placeholder="EGP" class="w-24 rounded-sm border border-line-200 px-2 py-1 text-[13px]" @keyup.enter="saveQuote(i)" />
              <button class="ms-2 text-[13px] font-semibold text-primary-700" @click="saveQuote(i)">Save</button>
            </template>
            <template v-else>
              <button v-if="i.status !== 'converted'" class="text-[13px] font-semibold text-primary-700" @click="startQuote(i)">{{ i.quote ? 'Re-quote' : 'Quote' }}</button>
              <button class="ms-3 text-[13px] font-semibold text-ink-500" @click="wa(i)">WhatsApp</button>
            </template>
          </td>
        </tr>
        <tr v-if="!market.inquiries.length"><td colspan="5" class="px-5 py-6 text-center text-ink-500">No inquiries yet — they'll appear here as customers send them.</td></tr>
      </tbody>
    </table>
  </div>
</template>
