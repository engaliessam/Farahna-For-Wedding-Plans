<script setup>
import { ref } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { toast } from '@/lib/toast'

// Mock media library (mirrors the `media` table, Deliverable 2 §4.10).
const items = ref([
  { id: 1, tint: '#F6E4EB', tag: 'beachfront', cover: true, status: 'approved' },
  { id: 2, tint: '#EAF0F4', tag: 'indoor', cover: false, status: 'approved' },
  { id: 3, tint: '#F7EFD2', tag: 'sunset', cover: false, status: 'approved' },
  { id: 4, tint: '#E4F2EB', tag: 'ceremony', cover: false, status: 'pending' },
  { id: 5, tint: '#F0ECF2', tag: 'reception', cover: false, status: 'approved' },
])
const setCover = (id) => items.value.forEach((m) => (m.cover = m.id === id))
const remove = (id) => (items.value = items.value.filter((m) => m.id !== id))
const tints = ['#F6E4EB', '#EAF0F4', '#F7EFD2', '#E4F2EB', '#F0ECF2', '#F5D6D9']
let nextId = 100
function addPhoto() {
  items.value.push({ id: ++nextId, tint: tints[items.value.length % tints.length], tag: 'new-upload', cover: false, status: 'pending' })
  toast('Photo added · pending moderation')
}
const statusStyle = (s) => (s === 'approved'
  ? { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' }
  : { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' })
</script>

<template>
  <div>
    <div class="mb-5 flex items-center justify-between">
      <p class="text-[14px] text-ink-500">{{ items.length }} photos · drag to reorder · set one cover</p>
      <BaseButton @click="addPhoto">＋ Upload media</BaseButton>
    </div>

    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
      <div v-for="m in items" :key="m.id" class="group overflow-hidden rounded-md border border-line-200 bg-surface-100">
        <div class="relative aspect-[3/2]" :style="{ background: m.tint }">
          <span v-if="m.cover" class="absolute left-2 top-2 rounded-pill bg-secondary-500 px-2 py-0.5 text-[11px] font-semibold text-white">Cover</span>
          <span class="absolute right-2 top-2 rounded-pill px-2 py-0.5 text-[11px] font-semibold capitalize" :style="statusStyle(m.status)">{{ m.status }}</span>
          <div class="absolute inset-0 hidden items-center justify-center gap-2 bg-ink-900/40 group-hover:flex">
            <button v-if="!m.cover" @click="setCover(m.id)" class="rounded-sm bg-white px-2 py-1 text-[12px] font-semibold text-primary-700">Set cover</button>
            <button @click="remove(m.id)" class="rounded-sm bg-white px-2 py-1 text-[12px] font-semibold text-danger">Delete</button>
          </div>
        </div>
        <div class="px-3 py-2 text-[12px] text-ink-500">#{{ m.tag }}</div>
      </div>

      <button class="flex aspect-[3/2] items-center justify-center rounded-md border-2 border-dashed border-line-200 text-[13px] font-semibold text-ink-300 hover:border-primary-500 hover:text-primary-700" @click="addPhoto">
        ＋ Upload
      </button>
    </div>
  </div>
</template>
