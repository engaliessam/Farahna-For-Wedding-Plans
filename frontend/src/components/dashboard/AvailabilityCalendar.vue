<script setup>
import { ref } from 'vue'
import { toast } from '@/lib/toast'

const months = ['November 2026', 'December 2026', 'January 2027']
const monthIdx = ref(0)
const prev = () => { if (monthIdx.value > 0) monthIdx.value-- }
const next = () => { if (monthIdx.value < months.length - 1) monthIdx.value++ }

// November 2026 seed (Nov 1 = Sunday). Slot statuses per Deliverable 2 §4.11.
const overrides = {
  11: { evening: 'override' }, 12: { day: 'blocked' }, 14: { evening: 'booked' },
  15: { day: 'booked', evening: 'booked' }, 21: { evening: 'booked' }, 28: { evening: 'booked' },
  7: { evening: 'override' },
}
const days = ref(
  Array.from({ length: 30 }, (_, i) => {
    const d = i + 1
    const o = overrides[d] || {}
    return { d, day: o.day || 'available', evening: o.evening || 'available' }
  }),
)
const order = ['available', 'booked', 'blocked', 'override']
function cycle(day, slot) {
  day[slot] = order[(order.indexOf(day[slot]) + 1) % order.length]
  toast(`Day ${day.d} ${slot === 'day' ? 'daytime' : 'evening'}: ${day[slot]}`)
}
const slotStyle = (s) => ({
  available: { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' },
  booked: { color: 'var(--avail-booked-fg)', background: 'var(--avail-booked-bg)' },
  blocked: { color: 'var(--color-ink-500)', background: 'var(--color-line-200)' },
  override: { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' },
}[s])
const weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const legend = [['Available', 'available'], ['Booked', 'booked'], ['Blocked', 'blocked'], ['Price override', 'override']]
</script>

<template>
  <div>
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <h3 class="text-h4 font-semibold text-ink-900">{{ months[monthIdx] }}</h3>
        <div class="flex gap-1">
          <button class="rounded-sm border border-line-200 px-2 py-1 text-[13px] disabled:opacity-40" :disabled="monthIdx === 0" @click="prev">‹</button>
          <button class="rounded-sm border border-line-200 px-2 py-1 text-[13px] disabled:opacity-40" :disabled="monthIdx === months.length - 1" @click="next">›</button>
        </div>
      </div>
      <div class="flex flex-wrap gap-3 text-[12px]">
        <span v-for="l in legend" :key="l[1]" class="flex items-center gap-1.5">
          <span class="h-3 w-3 rounded-sm" :style="{ background: slotStyle(l[1]).background }" /> {{ l[0] }}
        </span>
      </div>
    </div>

    <div class="grid grid-cols-7 gap-2">
      <div v-for="w in weekdays" :key="w" class="pb-1 text-center text-[12px] font-semibold text-ink-500">{{ w }}</div>
      <div v-for="day in days" :key="day.d" class="rounded-md border border-line-200 bg-surface-100 p-2">
        <div class="text-[13px] font-semibold text-ink-700">{{ day.d }}</div>
        <div class="mt-1.5 space-y-1">
          <button class="block w-full rounded-sm px-1.5 py-0.5 text-start text-[10px] font-semibold" :style="slotStyle(day.day)" @click="cycle(day, 'day')">Day</button>
          <button class="block w-full rounded-sm px-1.5 py-0.5 text-start text-[10px] font-semibold" :style="slotStyle(day.evening)" @click="cycle(day, 'evening')">Eve</button>
        </div>
      </div>
    </div>
    <p class="mt-4 text-[13px] text-ink-500">Click a slot to cycle its status: available → booked → blocked → price override.</p>
  </div>
</template>
