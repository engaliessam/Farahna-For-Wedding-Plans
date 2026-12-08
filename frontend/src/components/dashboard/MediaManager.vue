<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { deleteMedia, fetchOwnerMediaBlob, fetchVendorMedia, setMediaCover, uploadVendorMedia } from '@/services/trust'
import { toast } from '@/lib/toast'
import { enhanceImage } from '@/lib/enhanceImage'
import { useL } from '@/i18n'
import { statusLabel } from '@/lib/labels'
import { useI18n } from 'vue-i18n'

const props = defineProps({ vendor: { type: Object, default: null } })
const L = useL()
const { locale } = useI18n()
const items = ref([])
const loading = ref(true)
const uploading = ref(false)
const error = ref('')
const picker = ref(null)
const objectUrls = new Set()
const enhance = ref(localStorage.getItem('farahna.enhance') !== '0')

async function preview(item) {
  try {
    item.preview = await fetchOwnerMediaBlob(item.id)
    objectUrls.add(item.preview)
  } catch {
    item.preview = null
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await fetchVendorMedia()
    items.value = response.data || []
    await Promise.all(items.value.map(preview))
  } catch (exception) {
    error.value = exception.response?.data?.message || L('Media could not be loaded.', 'ماقدرناش نحمّل الصور.')
  } finally {
    loading.value = false
  }
}

async function selected(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file || !props.vendor?.id) return
  uploading.value = true
  error.value = ''
  try {
    localStorage.setItem('farahna.enhance', enhance.value ? '1' : '0')
    let upload = file
    if (enhance.value && file.type.startsWith('image/')) {
      try { upload = await enhanceImage(file) } catch { upload = file }
    }
    const item = await uploadVendorMedia(props.vendor.id, upload, { alt_text: file.name.replace(/\.[^.]+$/, '') })
    await preview(item)
    items.value.unshift(item)
    toast(L('Uploaded. It will show on your page after review.', 'اترفعت. هتظهر في صفحتك بعد المراجعة.'))
  } catch (exception) {
    error.value = exception.response?.data?.errors?.file?.[0] || exception.response?.data?.message || L('Upload failed.', 'الرفع فشل.')
  } finally {
    uploading.value = false
  }
}

async function makeCover(item) {
  try {
    const updated = await setMediaCover(item.id)
    items.value.forEach((media) => { media.is_cover = media.id === updated.id })
    toast(L('Cover photo updated.', 'صورة الغلاف اتغيّرت.'))
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The cover could not be changed.', 'ماقدرناش نغيّر الغلاف.')
  }
}

async function remove(item) {
  if (!window.confirm(L('Delete this file permanently?', 'تمسح الملف ده نهائياً؟'))) return
  try {
    await deleteMedia(item.id)
    items.value = items.value.filter((media) => media.id !== item.id)
    if (item.preview) URL.revokeObjectURL(item.preview)
    toast(L('Deleted.', 'اتمسح.'))
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The media could not be deleted.', 'ماقدرناش نمسح الملف.')
  }
}

const statusStyle = (status) => status === 'approved'
  ? { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' }
  : status === 'rejected'
    ? { color: 'var(--color-danger)', background: 'rgb(254 226 226)' }
    : { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' }

onMounted(load)
onBeforeUnmount(() => objectUrls.forEach((url) => URL.revokeObjectURL(url)))
</script>

<template>
  <div>
    <div class="mb-5 flex items-center justify-between gap-3">
      <p class="text-[14px] text-ink-500">{{ items.length }} {{ L('files · approved photos can be set as your cover', 'ملف · الصور المقبولة ممكن تبقى صورة الغلاف') }}</p>
      <input ref="picker" class="hidden" type="file" accept="image/jpeg,image/png,image/webp,video/mp4" @change="selected">
      <div class="flex items-center gap-4">
        <label class="flex items-center gap-2 text-[13px] text-ink-700" :title="L('Auto contrast, light sharpen, resize to 2000px and remove location data before upload', 'تظبيط الإضاءة والحدة وتصغير الصورة ومسح بيانات المكان قبل الرفع')"><input v-model="enhance" type="checkbox" class="accent-primary-700"> ✦ {{ L('Enhance photos', 'حسّن الصور') }}</label>
        <BaseButton :disabled="uploading || !vendor?.id" @click="picker?.click()">{{ uploading ? L('Uploading…', 'بنرفع…') : L('＋ Upload media', '＋ ارفع صور') }}</BaseButton>
      </div>
    </div>
    <p v-if="error" class="mb-4 rounded-sm bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ error }}</p>
    <p v-if="loading" class="rounded-md border border-line-200 bg-white p-8 text-center text-sm text-ink-500">{{ L('Loading media…', 'بنحمّل الصور…') }}</p>

    <div v-else class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
      <div v-for="media in items" :key="media.id" class="group overflow-hidden rounded-md border border-line-200 bg-surface-100">
        <div class="relative aspect-[3/2] bg-surface-50">
          <img v-if="media.type === 'image' && media.preview" :src="media.preview" :alt="media.alt_text || ''" class="h-full w-full object-cover">
          <video v-else-if="media.type === 'video' && media.preview" :src="media.preview" class="h-full w-full object-cover" controls />
          <div v-else class="grid h-full place-items-center text-xs text-ink-400">{{ L('Preview unavailable', 'المعاينة مش متاحة') }}</div>
          <span v-if="media.is_cover" class="absolute left-2 top-2 rounded-pill bg-secondary-500 px-2 py-0.5 text-[11px] font-semibold text-white">{{ L('Cover', 'الغلاف') }}</span>
          <span class="absolute right-2 top-2 rounded-pill px-2 py-0.5 text-[11px] font-semibold capitalize" :style="statusStyle(media.moderation_status)">{{ statusLabel(media.moderation_status, locale) }}</span>
          <div class="absolute inset-x-0 bottom-0 flex justify-center gap-2 bg-ink-900/60 p-2 opacity-0 transition group-hover:opacity-100">
            <button v-if="media.moderation_status === 'approved' && !media.is_cover" class="rounded-sm bg-white px-2 py-1 text-[12px] font-semibold text-primary-700" @click="makeCover(media)">{{ L('Set cover', 'اجعلها الغلاف') }}</button>
            <button class="rounded-sm bg-white px-2 py-1 text-[12px] font-semibold text-danger" @click="remove(media)">{{ L('Delete', 'مسح') }}</button>
          </div>
        </div>
        <div class="px-3 py-2 text-[12px] text-ink-500">{{ media.alt_text || media.mime_type }} · {{ Math.ceil((media.size_bytes || 0) / 1024) }} KB</div>
      </div>
      <button class="flex aspect-[3/2] items-center justify-center rounded-md border-2 border-dashed border-line-200 text-[13px] font-semibold text-ink-300 hover:border-primary-500 hover:text-primary-700" :disabled="uploading || !vendor?.id" @click="picker?.click()">{{ L('＋ Upload', '＋ ارفع') }}</button>
    </div>
  </div>
</template>
