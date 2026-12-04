<script setup>
import { reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import BaseButton from '@/components/ui/BaseButton.vue'
import { updateVendorProfile } from '@/services/trust'
import { writeListing } from '@/services/ai'

const props = defineProps({ vendor: { type: Object, required: true } })
const emit = defineEmits(['updated'])
const router = useRouter()
const form = reactive({ business_name: '', tagline: '', description: '', phone: '', whatsapp: '', instagram: '' })
const saved = ref(false)
const saving = ref(false)
const error = ref('')

watch(() => props.vendor.profile, (profile) => {
  const source = profile || {}
  Object.keys(form).forEach((key) => { form[key] = source[key] || '' })
}, { immediate: true, deep: true })

async function save() {
  saving.value = true
  saved.value = false
  error.value = ''
  try {
    const updated = await updateVendorProfile({ ...form })
    emit('updated', updated)
    saved.value = true
    window.setTimeout(() => { saved.value = false }, 2500)
  } catch (exception) {
    error.value = exception.response?.data?.errors
      ? Object.values(exception.response.data.errors).flat()[0]
      : exception.response?.data?.message || 'The profile could not be saved.'
  } finally {
    saving.value = false
  }
}

// AI listing writer (AI_FEATURES.md #5): fills the form, the vendor still saves.
const writer = reactive({ open: false, highlights: '', tone: 'elegant', loading: false, result: null, lang: 'ar' })
async function generateListing() {
  writer.loading = true
  error.value = ''
  try {
    writer.result = await writeListing({ highlights: writer.highlights, tone: writer.tone })
  } catch (exception) {
    error.value = exception.response?.status === 429 ? 'Too many requests. Try again in a minute.' : (exception.response?.data?.message || 'The listing could not be written.')
  } finally {
    writer.loading = false
  }
}
function useListing() {
  const r = writer.result
  if (!r) return
  form.tagline = (writer.lang === 'ar' ? r.tagline_ar : r.tagline_en).slice(0, 255)
  form.description = writer.lang === 'ar' ? `${r.description_ar}

${r.description_en}` : r.description_en
  writer.open = false
}

const preview = () => {
  if (props.vendor.slug) router.push(`/vendor/${props.vendor.slug}`)
}
const fields = [
  ['business_name', 'Business name', 'text'],
  ['tagline', 'Tagline', 'text'],
  ['phone', 'Phone', 'tel'],
  ['whatsapp', 'WhatsApp', 'tel'],
  ['instagram', 'Instagram', 'text'],
]
</script>

<template>
  <div class="max-w-3xl rounded-md border border-line-200 bg-surface-100 p-6">
    <div class="flex items-center justify-between">
      <h3 class="text-h4 font-semibold text-ink-900">Business profile</h3>
      <span v-if="saved" class="text-[13px] font-semibold text-success">Saved ✓</span>
    </div>
    <p v-if="error" class="mt-4 rounded-sm bg-danger/10 px-3 py-2 text-sm text-danger" role="alert">{{ error }}</p>

    <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label v-for="field in fields" :key="field[0]" class="block">
        <span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ field[1] }}</span>
        <input v-model="form[field[0]]" :type="field[2]" maxlength="255" class="w-full rounded-sm border border-line-200 px-3 py-2.5" />
      </label>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-ink-500">Area</span>
        <input :value="vendor.profile?.area?.name_en || ''" disabled class="w-full rounded-sm border border-line-200 bg-surface-50 px-3 py-2.5 text-ink-500" />
      </label>
    </div>

    <div class="mt-5 rounded-md border border-primary-100 bg-primary-050 p-4">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-[14px] font-semibold text-ink-900">✦ Write my listing <span class="font-normal text-ink-500">· اكتب لي الوصف</span></p>
        <button type="button" class="text-[13px] font-semibold text-primary-700" @click="writer.open = !writer.open">{{ writer.open ? 'Hide' : 'Open' }}</button>
      </div>
      <div v-if="writer.open" class="mt-3 space-y-3">
        <textarea v-model="writer.highlights" maxlength="1000" rows="3" class="w-full rounded-sm border border-line-200 bg-white px-3 py-2 text-sm" placeholder="What makes you special? e.g. garden for 300 guests, free parking, 10 years of experience…  إيه اللي يميزك؟" />
        <div class="flex flex-wrap items-center gap-3 text-sm">
          <select v-model="writer.tone" class="rounded-sm border border-line-200 bg-white px-2 py-1.5" aria-label="Tone"><option value="elegant">Elegant</option><option value="friendly">Friendly</option></select>
          <button type="button" class="rounded-sm bg-primary-700 px-4 py-2 font-semibold text-white disabled:opacity-50" :disabled="writer.loading" @click="generateListing">{{ writer.loading ? 'Writing…' : (writer.result ? 'Rewrite' : 'Write it') }}</button>
        </div>
        <div v-if="writer.result" class="grid gap-3 md:grid-cols-2">
          <div dir="rtl" class="rounded-sm border border-line-200 bg-white p-3 text-sm"><p class="font-semibold text-ink-900">{{ writer.result.tagline_ar }}</p><p class="mt-2 whitespace-pre-line text-ink-600">{{ writer.result.description_ar }}</p></div>
          <div dir="ltr" class="rounded-sm border border-line-200 bg-white p-3 text-sm"><p class="font-semibold text-ink-900">{{ writer.result.tagline_en }}</p><p class="mt-2 whitespace-pre-line text-ink-600">{{ writer.result.description_en }}</p></div>
          <div class="flex flex-wrap items-center gap-3 text-sm md:col-span-2">
            <label class="flex items-center gap-2"><input v-model="writer.lang" type="radio" value="ar"> Arabic tagline + both descriptions</label>
            <label class="flex items-center gap-2"><input v-model="writer.lang" type="radio" value="en"> English only</label>
            <button type="button" class="rounded-sm border border-primary-700 px-3 py-1.5 font-semibold text-primary-700" @click="useListing">Use this (then Save)</button>
            <span v-if="!writer.result.ai" class="text-xs text-ink-400">Template draft (AI is off)</span>
          </div>
        </div>
      </div>
    </div>

    <label class="mt-4 block">
      <span class="mb-1 block text-[12px] font-semibold text-ink-500">Description</span>
      <textarea v-model="form.description" maxlength="5000" rows="5" class="w-full rounded-sm border border-line-200 px-3 py-2.5" />
    </label>

    <p class="mt-3 text-[13px] text-ink-500">Contact numbers are normalized as Egyptian mobile numbers. Area changes require selecting an active Mansoura area.</p>

    <div class="mt-5 flex gap-3">
      <BaseButton :disabled="saving" @click="save">{{ saving ? 'Saving…' : 'Save changes' }}</BaseButton>
      <BaseButton variant="ghost" :disabled="!vendor.slug" @click="preview">Preview as customer</BaseButton>
    </div>
  </div>
</template>
