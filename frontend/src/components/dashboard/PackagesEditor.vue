<script setup>
import { ref } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'

// Reservation tiers (Deliverable 2 §4.8). Editable in place.
let nextId = 4
const packages = ref([
  { id: 1, name: 'Daytime Beach', price: 180000, slot: 'daytime', inclusions: 'Beach setup 5h · Basic sound · Seating 200', active: true },
  { id: 2, name: 'Evening Beachfront', price: 320000, slot: 'evening', inclusions: 'Venue 6h · Stage & lighting · Bridal suite', active: true },
  { id: 3, name: 'Full-day Royal', price: 650000, slot: 'full_day', inclusions: 'Exclusive 12h · Premium lighting · Valet', active: true },
])
const slots = ['daytime', 'evening', 'full_day', 'any']
const add = () => packages.value.push({ id: nextId++, name: '', price: 0, slot: 'evening', inclusions: '', active: true })
const remove = (id) => (packages.value = packages.value.filter((p) => p.id !== id))
</script>

<template>
  <div>
    <div class="mb-5 flex items-center justify-between">
      <p class="text-[14px] text-ink-500">{{ packages.length }} reservation tiers · these feed your profile and price-from.</p>
      <BaseButton @click="add">＋ Add package</BaseButton>
    </div>

    <div class="overflow-hidden rounded-md border border-line-200 bg-surface-100">
      <div class="grid grid-cols-12 gap-3 border-b border-line-200 px-4 py-2 text-[11px] font-semibold uppercase tracking-wide text-ink-500">
        <div class="col-span-3">Tier name</div>
        <div class="col-span-2">Price (EGP)</div>
        <div class="col-span-2">Time slot</div>
        <div class="col-span-3">Inclusions</div>
        <div class="col-span-1 text-center">Active</div>
        <div class="col-span-1"></div>
      </div>

      <div v-for="p in packages" :key="p.id" class="grid grid-cols-12 items-center gap-3 border-b border-line-200 px-4 py-3 last:border-0">
        <input v-model="p.name" placeholder="Tier name" class="col-span-3 rounded-sm border border-line-200 px-2 py-1.5 text-[14px]" />
        <input v-model.number="p.price" type="number" class="col-span-2 rounded-sm border border-line-200 px-2 py-1.5 text-[14px]" />
        <select v-model="p.slot" class="col-span-2 rounded-sm border border-line-200 px-2 py-1.5 text-[14px] capitalize">
          <option v-for="s in slots" :key="s" :value="s">{{ s.replace('_', ' ') }}</option>
        </select>
        <input v-model="p.inclusions" placeholder="What's included" class="col-span-3 rounded-sm border border-line-200 px-2 py-1.5 text-[13px]" />
        <div class="col-span-1 text-center">
          <button @click="p.active = !p.active" class="inline-flex h-6 w-11 items-center rounded-pill p-0.5 transition" :class="p.active ? 'bg-primary-700' : 'bg-line-200'">
            <span class="h-5 w-5 rounded-pill bg-white transition" :class="p.active ? 'translate-x-5' : ''" />
          </button>
        </div>
        <div class="col-span-1 text-end">
          <button @click="remove(p.id)" class="text-[13px] font-semibold text-danger">Delete</button>
        </div>
      </div>
    </div>
  </div>
</template>
