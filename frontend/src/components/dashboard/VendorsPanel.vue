<script setup>
import { ref, computed, onMounted } from 'vue'
import RatingStars from '@/components/ui/RatingStars.vue'
import { admin, statusColor } from '@/data/dashboard'
import { adminVendors, adminFeature, adminSuspend } from '@/services/data'
import { toast } from '@/lib/toast'

// Instant paint from mock, then hydrate from the live API (admin token required).
const rows = ref(admin.vendors.map((v) => ({ ...v })))
const q = ref('')
onMounted(async () => {
  const r = await adminVendors()
  if (r.data?.length) rows.value = r.data
})

const filtered = computed(() =>
  rows.value.filter((v) => v.name.toLowerCase().includes(q.value.trim().toLowerCase())))
const chip = (s) => {
  const c = statusColor[s] || { fg: 'var(--color-ink-500)', bg: 'var(--color-line-200)' }
  return { color: c.fg, background: c.bg }
}
async function toggleFeature(v) {
  v.featured = !v.featured
  try { if (v.id) await adminFeature(v.id) } catch { /* offline/demo */ }
  toast(v.featured ? `Featured ${v.name}` : `Unfeatured ${v.name}`)
}
async function toggleSuspend(v) {
  v.status = v.status === 'suspended' ? 'active' : 'suspended'
  try { if (v.id) await adminSuspend(v.id) } catch { /* offline/demo */ }
  toast(v.status === 'suspended' ? `Suspended ${v.name}` : `Restored ${v.name}`)
}
</script>

<template>
  <div class="rounded-md border border-line-200 bg-surface-100">
    <div class="flex items-center justify-between border-b border-line-200 px-5 py-3">
      <h3 class="text-h4 font-semibold text-ink-900">All vendors</h3>
      <input v-model="q" placeholder="Search vendors…" class="rounded-sm border border-line-200 px-3 py-1.5 text-[13px]" />
    </div>
    <table class="w-full text-[14px]">
      <thead class="text-[12px] uppercase tracking-wide text-ink-500">
        <tr class="border-b border-line-200">
          <th class="px-5 py-2 text-start font-semibold">Vendor</th>
          <th class="px-5 py-2 text-start font-semibold">Category</th>
          <th class="px-5 py-2 text-start font-semibold">Area</th>
          <th class="px-5 py-2 text-start font-semibold">Rating</th>
          <th class="px-5 py-2 text-start font-semibold">Status</th>
          <th class="px-5 py-2 text-end font-semibold">Actions</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="v in filtered" :key="v.id || v.name" class="border-b border-line-200 last:border-0">
          <td class="px-5 py-3 font-medium text-ink-900">
            {{ v.name }}
            <span v-if="v.featured" class="ms-2 rounded-pill bg-secondary-100 px-2 py-0.5 text-[11px] font-semibold text-secondary-500">★ Featured</span>
          </td>
          <td class="px-5 py-3 text-ink-500">{{ v.category }}</td>
          <td class="px-5 py-3 text-ink-500">{{ v.area }}</td>
          <td class="px-5 py-3"><RatingStars v-if="v.rating" :value="v.rating" size="sm" /><span v-else class="text-ink-300">—</span></td>
          <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(v.status)">{{ v.status }}</span></td>
          <td class="px-5 py-3 text-end">
            <button class="text-[13px] font-semibold text-primary-700" @click="toggleFeature(v)">{{ v.featured ? 'Unfeature' : 'Feature' }}</button>
            <button class="ms-3 text-[13px] font-semibold text-danger" @click="toggleSuspend(v)">{{ v.status === 'suspended' ? 'Restore' : 'Suspend' }}</button>
          </td>
        </tr>
        <tr v-if="!filtered.length"><td colspan="6" class="px-5 py-6 text-center text-ink-500">No vendors match “{{ q }}”.</td></tr>
      </tbody>
    </table>
  </div>
</template>
