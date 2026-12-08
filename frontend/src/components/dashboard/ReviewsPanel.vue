<script setup>
import { ref } from 'vue'
import RatingStars from '@/components/ui/RatingStars.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { useL } from '@/i18n'
const L = useL()
const props = defineProps({ vendor: { type: Object, required: true } })
const drafts = ref({})
</script>

<template>
  <div class="space-y-4">
    <div v-for="r in vendor.reviews" :key="r.id" class="rounded-md border border-line-200 bg-surface-100 p-5">
      <div class="flex items-center justify-between">
        <span class="font-semibold text-ink-900">{{ r.customer }}</span>
        <RatingStars :value="r.rating" size="sm" />
      </div>
      <p class="mt-2 font-semibold text-primary-700">{{ r.title }}</p>
      <p class="mt-1 text-[14px] text-ink-500">{{ r.comment }}</p>

      <div v-if="r.reply" class="mt-3 rounded-sm bg-primary-50 p-3 text-[13px] text-ink-700">
        <span class="font-semibold text-primary-700">{{ L('Your reply:', 'ردّك:') }}</span> {{ r.reply }}
      </div>
      <div v-else class="mt-3 flex gap-2">
        <input v-model="drafts[r.id]" :placeholder="L('Write a public reply…', 'اكتب رد علني…')" class="flex-1 rounded-sm border border-line-200 px-3 py-2 text-[14px]" />
        <BaseButton size="sm" @click="r.reply = drafts[r.id]">{{ L('Reply', 'ردّ') }}</BaseButton>
      </div>
    </div>
  </div>
</template>
