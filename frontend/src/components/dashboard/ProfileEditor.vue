<script setup>
import { reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import BaseButton from '@/components/ui/BaseButton.vue'
import { updateVendorProfile } from '@/services/trust'
import { writeListing } from '@/services/ai'
import { useL } from '@/i18n'

const props = defineProps({ vendor: { type: Object, required: true } })
const emit = defineEmits(['updated'])
const router = useRouter()
const L = useL()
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
      : exception.response?.data?.message || L('The profile could not be saved.', 'ماقدرناش نحفظ الصفحة.')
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
    error.value = exception.response?.status === 429 ? L('Too many requests. Try again in a minute.', 'طلبات كتير. جرّب بعد دقيقة.') : (exception.response?.data?.message || L('The listing could not be written.', 'ماقدرناش نكتب الوصف.'))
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
  ['business_name', 'Business name', 'text', 'اسم النشاط'],
  ['tagline', 'Tagline', 'text', 'جملة تعريفية'],
  ['phone', 'Phone', 'tel', 'رقم التليفون'],
  ['whatsapp', 'WhatsApp', 'tel', 'واتساب'],
  ['instagram', 'Instagram', 'text', 'إنستجرام'],
]
</script>

<template>
  <div class="max-w-3xl rounded-md border border-line-200 bg-surface-100 p-6">
    <div class="flex items-center justify-between">
      <h3 class="text-h4 font-semibold text-ink-900">{{ L('Business profile', 'صفحة النشاط') }}</h3>
      <span v-if="saved" class="text-[13px] font-semibold text-success">{{ L('Saved ✓', 'اتحفظ ✓') }}</span>
    </div>
    <p v-if="error" class="mt-4 rounded-sm bg-danger/10 px-3 py-2 text-sm text-danger" role="alert">{{ error }}</p>

    <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label v-for="field in fields" :key="field[0]" class="block">
        <span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L(field[1], field[3]) }}</span>
        <input v-model="form[field[0]]" :type="field[2]" maxlength="255" class="w-full rounded-sm border border-line-200 px-3 py-2.5" />
      </label>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Area', 'المنطقة') }}</span>
        <input :value="L(vendor.profile?.area?.name_en, vendor.profile?.area?.name_ar || vendor.profile?.area?.name_en) || ''" disabled class="w-full rounded-sm border border-line-200 bg-surface-50 px-3 py-2.5 text-ink-500" />
      </label>
    </div>

    <div class="mt-5 rounded-md border border-primary-100 bg-primary-050 p-4">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-[14px] font-semibold text-ink-900">✦ {{ L('Write my listing', 'اكتب لي الوصف') }}</p>
        <button type="button" class="text-[13px] font-semibold text-primary-700" @click="writer.open = !writer.open">{{ writer.open ? L('Hide', 'إخفاء') : L('Open', 'فتح') }}</button>
      </div>
      <div v-if="writer.open" class="mt-3 space-y-3">
        <textarea v-model="writer.highlights" maxlength="1000" rows="3" class="w-full rounded-sm border border-line-200 bg-white px-3 py-2 text-sm" :placeholder="L('What makes you special? e.g. garden for 300 guests, free parking, 10 years of experience…', 'إيه اللي يميزك؟ مثلاً: جنينة تكفي 300 ضيف، ركنة مجانية، خبرة 10 سنين…')" />
        <div class="flex flex-wrap items-center gap-3 text-sm">
          <select v-model="writer.tone" class="rounded-sm border border-line-200 bg-white px-2 py-1.5" :aria-label="L('Tone', 'الأسلوب')"><option value="elegant">{{ L('Elegant', 'راقي') }}</option><option value="friendly">{{ L('Friendly', 'ودود') }}</option></select>
          <button type="button" class="rounded-sm bg-primary-700 px-4 py-2 font-semibold text-white disabled:opacity-50" :disabled="writer.loading" @click="generateListing">{{ writer.loading ? L('Writing…', 'بنكتب…') : (writer.result ? L('Rewrite', 'اكتب تاني') : L('Write it', 'اكتب')) }}</button>
        </div>
        <div v-if="writer.result" class="grid gap-3 md:grid-cols-2">
          <div dir="rtl" class="rounded-sm border border-line-200 bg-white p-3 text-sm"><p class="font-semibold text-ink-900">{{ writer.result.tagline_ar }}</p><p class="mt-2 whitespace-pre-line text-ink-600">{{ writer.result.description_ar }}</p></div>
          <div dir="ltr" class="rounded-sm border border-line-200 bg-white p-3 text-sm"><p class="font-semibold text-ink-900">{{ writer.result.tagline_en }}</p><p class="mt-2 whitespace-pre-line text-ink-600">{{ writer.result.description_en }}</p></div>
          <div class="flex flex-wrap items-center gap-3 text-sm md:col-span-2">
            <label class="flex items-center gap-2"><input v-model="writer.lang" type="radio" value="ar"> {{ L('Arabic tagline + both descriptions', 'جملة عربي + الوصفين') }}</label>
            <label class="flex items-center gap-2"><input v-model="writer.lang" type="radio" value="en"> {{ L('English only', 'إنجليزي بس') }}</label>
            <button type="button" class="rounded-sm border border-primary-700 px-3 py-1.5 font-semibold text-primary-700" @click="useListing">{{ L('Use this (then Save)', 'استخدم ده (وبعدين احفظ)') }}</button>
            <span v-if="!writer.result.ai" class="text-xs text-ink-400">{{ L('Template draft (AI is off)', 'مسودة جاهزة (الذكاء الاصطناعي مقفول)') }}</span>
          </div>
        </div>
      </div>
    </div>

    <label class="mt-4 block">
      <span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Description', 'الوصف') }}</span>
      <textarea v-model="form.description" maxlength="5000" rows="5" class="w-full rounded-sm border border-line-200 px-3 py-2.5" />
    </label>

    <p class="mt-3 text-[13px] text-ink-500">{{ L('Contact numbers are saved as Egyptian mobile numbers. To change your area, contact support.', 'أرقام التواصل بتتحفظ كأرقام موبايل مصرية. لتغيير المنطقة كلّم الدعم.') }}</p>

    <div class="mt-5 flex gap-3">
      <BaseButton :disabled="saving" @click="save">{{ saving ? L('Saving…', 'بنحفظ…') : L('Save changes', 'احفظ التعديلات') }}</BaseButton>
      <BaseButton variant="ghost" :disabled="!vendor.slug" @click="preview">{{ L('Preview as customer', 'شوف صفحتك زي العميل') }}</BaseButton>
    </div>
  </div>
</template>
