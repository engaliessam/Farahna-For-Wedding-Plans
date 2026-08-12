<script setup>
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import BaseButton from '@/components/ui/BaseButton.vue'
const props = defineProps({ vendor: { type: Object, required: true } })
const router = useRouter()
const form = reactive({ ...(props.vendor.profile || {}) })
const saved = ref(false)
const save = () => { saved.value = true; setTimeout(() => (saved.value = false), 2500) }
const preview = () => router.push(`/vendor/${props.vendor.slug || 'marassi-beach-venue'}`)
const fields = [
  ['business_name', 'Business name', 'text'],
  ['tagline', 'Tagline', 'text'],
  ['area', 'Area', 'text'],
  ['phone', 'Phone', 'text'],
  ['whatsapp', 'WhatsApp', 'text'],
  ['instagram', 'Instagram', 'text'],
]
</script>

<template>
  <div class="max-w-3xl rounded-md border border-line-200 bg-surface-100 p-6">
    <div class="flex items-center justify-between">
      <h3 class="text-h4 font-semibold text-ink-900">Business profile</h3>
      <span v-if="saved" class="text-[13px] font-semibold text-success">Saved ✓</span>
    </div>

    <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label v-for="f in fields" :key="f[0]" class="block">
        <span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ f[1] }}</span>
        <input v-model="form[f[0]]" :type="f[2]" class="w-full rounded-sm border border-line-200 px-3 py-2.5" />
      </label>
    </div>

    <label class="mt-4 block">
      <span class="mb-1 block text-[12px] font-semibold text-ink-500">Description</span>
      <textarea v-model="form.description" rows="3" class="w-full rounded-sm border border-line-200 px-3 py-2.5"></textarea>
    </label>

    <p class="mt-3 text-[13px] text-ink-500">Hall specifics (area, capacity, furniture, lighting, F&amp;B) are edited under their own sections.</p>

    <div class="mt-5 flex gap-3">
      <BaseButton @click="save">Save changes</BaseButton>
      <BaseButton variant="ghost" @click="preview">Preview as customer</BaseButton>
    </div>
  </div>
</template>
