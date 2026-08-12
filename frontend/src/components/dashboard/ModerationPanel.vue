<script setup>
import { ref } from 'vue'
import RatingStars from '@/components/ui/RatingStars.vue'
import { admin } from '@/data/dashboard'
import { toast } from '@/lib/toast'

const media = ref([...admin.moderation.media])
const reviews = ref([...admin.moderation.reviews])
function resolveMedia(m, action) { media.value = media.value.filter((x) => x !== m); toast(`${action} · ${m.vendor}`) }
function resolveReview(r, action) { reviews.value = reviews.value.filter((x) => x !== r); toast(`${action} · ${r.vendor}`) }
</script>

<template>
  <div class="space-y-6">
    <!-- media queue -->
    <div class="rounded-md border border-line-200 bg-surface-100">
      <div class="border-b border-line-200 px-5 py-3"><h3 class="text-h4 font-semibold text-ink-900">Media awaiting moderation</h3></div>
      <div v-if="media.length" class="divide-y divide-line-200">
        <div v-for="m in media" :key="m.vendor + m.tag" class="flex items-center gap-4 px-5 py-3">
          <div class="h-12 w-16 rounded-sm bg-primary-100" />
          <div class="flex-1">
            <p class="font-medium text-ink-900">{{ m.vendor }}</p>
            <p class="text-[13px] text-ink-500">#{{ m.tag }}</p>
          </div>
          <button class="text-[13px] font-semibold text-success" @click="resolveMedia(m, 'Approved')">Approve</button>
          <button class="text-[13px] font-semibold text-danger" @click="resolveMedia(m, 'Rejected')">Reject</button>
        </div>
      </div>
      <p v-else class="px-5 py-6 text-center text-[14px] text-ink-500">Queue clear — nothing awaiting moderation.</p>
    </div>

    <!-- flagged reviews -->
    <div class="rounded-md border border-line-200 bg-surface-100">
      <div class="border-b border-line-200 px-5 py-3"><h3 class="text-h4 font-semibold text-ink-900">Flagged reviews</h3></div>
      <div v-if="reviews.length" class="divide-y divide-line-200">
        <div v-for="r in reviews" :key="r.vendor + r.customer" class="px-5 py-3">
          <div class="flex items-center justify-between">
            <p class="font-medium text-ink-900">{{ r.vendor }} <span class="text-ink-500">· {{ r.customer }}</span></p>
            <RatingStars :value="r.rating" size="sm" />
          </div>
          <p class="mt-1 text-[14px] text-ink-500">{{ r.comment }}</p>
          <div class="mt-2 flex gap-4">
            <button class="text-[13px] font-semibold text-success" @click="resolveReview(r, 'Published')">Publish</button>
            <button class="text-[13px] font-semibold text-danger" @click="resolveReview(r, 'Hidden')">Hide</button>
          </div>
        </div>
      </div>
      <p v-else class="px-5 py-6 text-center text-[14px] text-ink-500">No flagged reviews.</p>
    </div>
  </div>
</template>
