<script setup>
import { ref, computed, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import { tryOnDress } from '@/services/ai'

/**
 * Dress virtual try-on (AI_FEATURES.md #3). The photo goes straight to the
 * server and on to the try-on provider; nothing is saved on Farahna.
 */
const props = defineProps({ dresses: { type: Array, default: () => [] }, vendorName: { type: String, default: '' } })
const emit = defineEmits(['close'])
const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)

const dressId = ref(props.dresses[0]?.id ?? null)
const file = ref(null)
const preview = ref('')
const consent = ref(false)
const busy = ref(false)
const error = ref('')
const result = ref('')
const remaining = ref(null)

const canSubmit = computed(() => dressId.value && file.value && consent.value && !busy.value)

function pick(event) {
  const f = event.target.files?.[0]
  error.value = ''
  result.value = ''
  if (!f) return
  if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { error.value = L('Use a JPG, PNG or WebP photo.', 'استخدمي صورة JPG أو PNG أو WebP.'); return }
  if (f.size > 8 * 1024 * 1024) { error.value = L('Photo must be under 8 MB.', 'الصورة لازم تكون أقل من 8 ميجا.'); return }
  if (preview.value) URL.revokeObjectURL(preview.value)
  file.value = f
  preview.value = URL.createObjectURL(f)
}

const messages = {
  daily_limit: ['You have used all your try-ons for today. Come back tomorrow.', 'خلّصتي محاولات النهارده. ارجعي بكرة.'],
  not_configured: ['Virtual try-on is not available yet.', 'التجربة الافتراضية مش متاحة لسه.'],
  not_a_dress: ['Pick one of this shop\'s dress photos.', 'اختاري صورة فستان من صور المحل.'],
  provider_unavailable: ['Try-on is not available right now. Please try again later.', 'التجربة مش متاحة دلوقتي. جرّبي تاني بعدين.'],
  dress_photo_unavailable: ['This dress photo is not available. Pick another one.', 'صورة الفستان دي مش متاحة. اختاري واحدة تانية.'],
}

async function submit() {
  if (!canSubmit.value) return
  busy.value = true
  error.value = ''
  result.value = ''
  try {
    const form = new FormData()
    form.append('person_image', file.value)
    form.append('media_id', dressId.value)
    form.append('consent', '1')
    const data = await tryOnDress(form)
    result.value = data.image
    remaining.value = data.remaining
  } catch (e) {
    const code = e.response?.data?.code
    const errs = e.response?.data?.errors
    error.value = messages[code] ? L(...messages[code])
      : errs?.person_image ? L('That photo did not work. Use a clear, front-facing, full-body photo at least 256px wide.', 'الصورة دي مانفعتش. استخدمي صورة واضحة من قدام لكامل الجسم.')
        : L('Try-on failed. Please try another photo.', 'التجربة مانجحتش. جرّبي صورة تانية.')
  } finally {
    busy.value = false
  }
}

onBeforeUnmount(() => { if (preview.value) URL.revokeObjectURL(preview.value) })
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" :aria-label="L('Try the dress on', 'جرّبي الفستان')" @click.self="emit('close')">
    <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-md bg-surface-100 p-5 shadow-xl">
      <div class="flex items-start justify-between gap-3">
        <div>
          <h2 class="text-h4 font-semibold text-ink-900">✦ {{ L('Try the dress on', 'جرّبي الفستان عليكي') }}</h2>
          <p class="mt-1 text-[13px] text-ink-500">{{ L(`Pick a dress from ${vendorName}, add a full-body photo of yourself, and see a preview in about 30 seconds.`, `اختاري فستان من ${vendorName}، وارفعي صورة ليكي لكامل الجسم، وشوفي النتيجة في حوالي ٣٠ ثانية.`) }}</p>
        </div>
        <button class="text-[20px] leading-none text-ink-500" :aria-label="L('Close', 'إغلاق')" @click="emit('close')">×</button>
      </div>

      <p class="mt-4 text-[13px] font-semibold text-ink-700">1. {{ L('Choose a dress', 'اختاري الفستان') }}</p>
      <div class="mt-2 flex gap-2 overflow-x-auto pb-1">
        <button v-for="d in dresses" :key="d.id" type="button" class="shrink-0 rounded-md border-2 p-0.5"
          :class="dressId === d.id ? 'border-primary-700' : 'border-transparent'" :aria-pressed="dressId === d.id" @click="dressId = d.id">
          <img :src="d.thumbnail_url || d.content_url" :alt="d.alt_text || L('Dress', 'فستان')" class="h-24 w-20 rounded object-cover" />
        </button>
      </div>

      <p class="mt-4 text-[13px] font-semibold text-ink-700">2. {{ L('Your photo', 'صورتك') }}</p>
      <label class="mt-2 flex cursor-pointer items-center gap-3 rounded-md border border-dashed border-line-200 p-3 text-[14px] text-ink-700">
        <img v-if="preview" :src="preview" alt="" class="h-20 w-16 rounded object-cover" />
        <span>{{ file ? file.name : L('Upload a clear, front-facing, full-body photo', 'ارفعي صورة واضحة من قدام لكامل الجسم') }}</span>
        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick" />
      </label>

      <label class="mt-4 flex items-start gap-2 text-[13px] text-ink-700">
        <input v-model="consent" type="checkbox" class="mt-1" />
        <span>{{ L('I agree to send this photo to our try-on partner (fal.ai) to make the preview. Farahna does not save your photo or the result.', 'موافقة إن الصورة تتبعت لشريك التجربة (fal.ai) عشان يعمل المعاينة. فرحنا مش بتحفظ صورتك ولا النتيجة.') }}</span>
      </label>

      <p v-if="error" class="mt-3 rounded-md border border-danger/30 bg-danger/5 px-3 py-2 text-[13px] text-danger" role="alert">{{ error }}</p>

      <div class="mt-4 flex flex-wrap items-center gap-3">
        <button type="button" class="rounded-pill bg-primary-700 px-5 py-2 text-[14px] font-semibold text-white disabled:opacity-50" :disabled="!canSubmit" @click="submit">
          {{ busy ? L('Creating your preview…', 'بنجهّز المعاينة…') : L('Try it on', 'جرّبيه') }}
        </button>
        <span v-if="remaining !== null" class="text-[12px] text-ink-500">{{ L(`${remaining} left today`, `فاضل ${remaining} النهارده`) }}</span>
      </div>

      <div v-if="result" class="mt-5">
        <img :src="result" :alt="L('Try-on preview', 'معاينة التجربة')" class="mx-auto max-h-[60vh] rounded-md" />
        <p class="mt-2 text-center text-[12px] text-ink-500">{{ L('AI preview. The real dress fit and colour may differ.', 'معاينة بالذكاء الاصطناعي. المقاس واللون الحقيقي ممكن يختلفوا.') }}</p>
        <div class="mt-2 text-center"><a :href="result" download="farahna-try-on.jpg" class="text-[13px] font-semibold text-primary-700">{{ L('Save image', 'احفظي الصورة') }}</a></div>
      </div>
    </div>
  </div>
</template>
