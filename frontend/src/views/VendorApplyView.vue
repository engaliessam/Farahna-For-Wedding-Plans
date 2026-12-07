<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import { useL } from '@/i18n'
import { toast } from '@/lib/toast'
import { enhanceImage } from '@/lib/enhanceImage'
import { writeListing } from '@/services/ai'
import {
  deleteMedia,
  fetchOwnerMediaBlob,
  fetchVendorApplication,
  requestVendorPhoneCode,
  submitVendorApplication,
  updateVendorApplication,
  uploadVendorMedia,
} from '@/services/trust'

const L = useL()

const loading = ref(true)
const loadError = ref('')
const application = ref(null)
const options = ref({ categories: [], areas: [], media_limit: 12 })
const editing = ref(false)

const blank = () => ({
  category_id: null, business_name: '', area_id: '', address_line: '', phone: '', whatsapp: '',
  instagram: '', website: '', experience_years: '', min_price: '', max_price: '', tagline: '', description: '',
})
const form = reactive(blank())
const code = ref('')
const codeSentTo = ref('')
const codeInfo = ref('')
const sendingCode = ref(false)
const saving = ref(false)
const errors = ref({})
const serverError = ref('')

const photos = ref([])
const uploading = ref(false)
const picker = ref(null)
const objectUrls = []
const aiBusy = ref(false)
const highlights = ref('')

const categoryIcons = { hall: '🏛️', photography: '📸', makeup: '💄', dress: '👗' }
const status = computed(() => application.value?.status || null)
const showForm = computed(() => !application.value || editing.value)
const phoneChanged = computed(() => !application.value || normalize(form.phone) !== normalize(application.value.phone))
const needsCode = computed(() => phoneChanged.value)
const codeReady = computed(() => !needsCode.value || (codeSentTo.value === normalize(form.phone) && /^\d{6}$/.test(code.value)))
const categoryName = (c) => L(c?.name_en, c?.name_ar)
const areaName = (a) => L(a?.name_en, a?.name_ar)

function normalize(phone) {
  return String(phone || '').replace(/[^\d+]/g, '')
}

function fillForm(app) {
  Object.assign(form, blank())
  if (!app) return
  for (const key of Object.keys(form)) {
    if (app[key] !== null && app[key] !== undefined) form[key] = app[key]
  }
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const response = await fetchVendorApplication()
    application.value = response.data
    options.value = response.options
    fillForm(response.data)
    await loadPhotos()
  } catch (error) {
    loadError.value = error.response?.data?.message || L('We could not load your application. Please try again.', 'مقدرناش نحمّل طلبك. جرّب تاني بعد شوية.')
  } finally {
    loading.value = false
  }
}

async function loadPhotos() {
  const media = application.value?.media || []
  photos.value = media.map((item) => ({ ...item, preview: null }))
  await Promise.all(photos.value.map(preview))
}

async function preview(item) {
  if (item.type !== 'image') return
  try {
    item.preview = await fetchOwnerMediaBlob(item.id)
    objectUrls.push(item.preview)
  } catch {
    item.preview = null
  }
}

async function sendCode(channel = 'sms') {
  const phone = normalize(form.phone)
  if (phone.replace(/\D/g, '').length < 10) {
    errors.value = { ...errors.value, phone: L('Enter a valid mobile number.', 'اكتب رقم موبايل صحيح.') }
    return
  }
  sendingCode.value = true
  serverError.value = ''
  try {
    const response = await requestVendorPhoneCode(phone, channel)
    codeSentTo.value = phone
    code.value = ''
    codeInfo.value = response.dev_code
      ? L(`Code sent (test code: ${response.dev_code})`, `اتبعت الكود (كود التجربة: ${response.dev_code})`)
      : channel === 'whatsapp'
        ? L('We sent a 6-digit code on WhatsApp.', 'بعتنالك كود من ٦ أرقام على واتساب.')
        : L('We sent a 6-digit code by SMS.', 'بعتنالك كود من ٦ أرقام في رسالة.')
  } catch (error) {
    serverError.value = error.response?.status === 429
      ? L('Please wait a minute before asking for another code.', 'استنى دقيقة قبل ما تطلب كود تاني.')
      : error.response?.data?.message || L('The code could not be sent.', 'مقدرناش نبعت الكود.')
  } finally {
    sendingCode.value = false
  }
}

function validate() {
  const e = {}
  if (!form.category_id) e.category_id = L('Choose what you offer.', 'اختار نوع النشاط.')
  if (form.business_name.trim().length < 2) e.business_name = L('Enter your business name.', 'اكتب اسم النشاط.')
  if (!form.area_id) e.area_id = L('Choose your area.', 'اختار المنطقة.')
  if (normalize(form.phone).replace(/\D/g, '').length < 10) e.phone = L('Enter a valid mobile number.', 'اكتب رقم موبايل صحيح.')
  if (form.min_price && form.max_price && Number(form.max_price) < Number(form.min_price)) {
    e.max_price = L('The highest price must be more than the lowest.', 'أعلى سعر لازم يكون أكبر من أقل سعر.')
  }
  if (!codeReady.value) e.code = L('Verify your phone with the 6-digit code.', 'أكّد رقمك بالكود اللي اتبعتلك.')
  errors.value = e
  return Object.keys(e).length === 0
}

function payload() {
  const body = {}
  for (const [key, value] of Object.entries(form)) {
    if (value === '' || value === null) {
      if (application.value) body[key] = null
      continue
    }
    body[key] = typeof value === 'string' ? value.trim() : value
  }
  body.phone = normalize(form.phone)
  if (needsCode.value) body.code = code.value
  // Required fields can't be cleared on edit.
  for (const key of ['business_name', 'category_id', 'area_id', 'phone']) if (body[key] === null) delete body[key]

  return body
}

async function submit() {
  serverError.value = ''
  if (!validate()) return
  saving.value = true
  try {
    application.value = application.value
      ? await updateVendorApplication(payload())
      : await submitVendorApplication(payload())
    fillForm(application.value)
    editing.value = false
    code.value = ''
    codeSentTo.value = ''
    codeInfo.value = ''
    await loadPhotos()
    toast(L('Application saved.', 'اتحفظ الطلب.'))
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (error) {
    const fieldErrors = error.response?.data?.errors
    if (fieldErrors) errors.value = Object.fromEntries(Object.entries(fieldErrors).map(([k, v]) => [k, v[0]]))
    serverError.value = error.response?.data?.message || L('Something went wrong. Please try again.', 'حصلت مشكلة. جرّب تاني.')
  } finally {
    saving.value = false
  }
}

async function addPhotos(event) {
  const files = Array.from(event.target.files || [])
  event.target.value = ''
  if (!files.length || !application.value) return
  uploading.value = true
  try {
    for (const file of files) {
      if (photos.value.length >= options.value.media_limit) {
        toast(L(`You can add up to ${options.value.media_limit} photos.`, `تقدر تضيف لحد ${options.value.media_limit} صورة.`), 'error')
        break
      }
      let upload = file
      if (file.type.startsWith('image/')) {
        try { upload = await enhanceImage(file) } catch { upload = file }
      }
      const item = await uploadVendorMedia(application.value.id, upload, { alt_text: form.business_name })
      const row = { ...item, preview: null }
      await preview(row)
      photos.value.push(row)
    }
  } catch (error) {
    toast(error.response?.data?.errors?.file?.[0] || error.response?.data?.message || L('Upload failed.', 'الرفع فشل.'), 'error')
  } finally {
    uploading.value = false
  }
}

async function removePhoto(item) {
  if (!window.confirm(L('Remove this photo?', 'تمسح الصورة دي؟'))) return
  try {
    await deleteMedia(item.id)
    photos.value = photos.value.filter((p) => p.id !== item.id)
  } catch (error) {
    toast(error.response?.data?.message || L('The photo could not be removed.', 'مقدرناش نمسح الصورة.'), 'error')
  }
}

async function aiWrite() {
  aiBusy.value = true
  try {
    const result = await writeListing({ highlights: highlights.value, tone: 'elegant' })
    application.value = await updateVendorApplication({
      tagline: result.tagline_ar || result.tagline_en || null,
      description: result.description_ar || result.description_en || null,
    })
    fillForm(application.value)
    toast(L('Description updated. You can still edit it.', 'اتكتب الوصف. تقدر تعدّله براحتك.'))
  } catch (error) {
    toast(error.response?.data?.message || L('The writer is busy. Try again shortly.', 'الكاتب مشغول. جرّب كمان شوية.'), 'error')
  } finally {
    aiBusy.value = false
  }
}

function startEditing() {
  fillForm(application.value)
  editing.value = true
}

onMounted(load)
onBeforeUnmount(() => objectUrls.forEach((url) => URL.revokeObjectURL(url)))
</script>

<template>
  <section class="mx-auto max-w-3xl py-8">
    <div v-if="loading" class="py-16 text-center text-ink-500">{{ L('Loading…', 'جاري التحميل…') }}</div>
    <div v-else-if="loadError" class="rounded-md border border-danger/30 bg-danger/10 p-6 text-center text-danger" role="alert">
      {{ loadError }}
      <div class="mt-3"><BaseButton variant="secondary" @click="load">{{ L('Try again', 'جرّب تاني') }}</BaseButton></div>
    </div>

    <template v-else>
      <!-- STATUS -->
      <div v-if="application && !editing" class="rounded-lg border border-line-200 bg-surface-100 p-6 shadow-1 sm:p-8">
        <template v-if="status === 'active'">
          <div class="mx-auto grid h-16 w-16 place-items-center rounded-pill" style="background: var(--avail-available-bg)">
            <SvgIcon name="check" :size="30" :style="{ color: 'var(--avail-available-fg)' }" />
          </div>
          <h1 class="mt-4 text-center font-display text-h2 font-semibold text-ink-900">{{ L('You are live on Farahna!', 'نشاطك اتنشر على فرحنا!') }}</h1>
          <p class="mt-2 text-center text-ink-500">{{ L('Couples can now find', 'العرايس يقدروا يلاقوا') }} <span class="font-semibold text-ink-900">{{ application.business_name }}</span>.</p>
          <div class="mt-5 text-center"><RouterLink to="/dashboard" class="inline-block rounded-pill bg-primary-700 px-6 py-2.5 font-semibold text-white hover:bg-primary-900">{{ L('Open my dashboard', 'افتح لوحة التحكم') }}</RouterLink></div>
        </template>

        <template v-else-if="status === 'pending'">
          <p class="text-[12px] font-bold uppercase tracking-wider text-primary-700">{{ L('Application received', 'وصلنا طلبك') }}</p>
          <h1 class="mt-1 font-display text-h2 font-semibold text-ink-900">{{ application.business_name }}</h1>
          <p class="mt-2 text-ink-700">{{ L('Our team is reviewing your business. We usually reply within 1–2 working days, and we will notify you by email and here on Farahna.', 'فريقنا بيراجع بيانات نشاطك. غالبًا بنرد خلال يوم أو يومين شغل، وهنبلغك بالإيميل وهنا على فرحنا.') }}</p>
          <p class="mt-3 rounded-sm bg-primary-050 px-3 py-2 text-[14px] text-primary-700">{{ L('Tip: listings with 4 or more real photos get approved faster.', 'نصيحة: الصفحات اللي فيها ٤ صور حقيقية أو أكتر بتتوافق أسرع.') }}</p>
        </template>

        <template v-else-if="status === 'rejected'">
          <p class="text-[12px] font-bold uppercase tracking-wider text-danger">{{ L('Needs changes', 'محتاج تعديل') }}</p>
          <h1 class="mt-1 font-display text-h2 font-semibold text-ink-900">{{ application.business_name }}</h1>
          <p class="mt-2 text-ink-700">{{ L('We could not approve your application yet. Here is why:', 'مقدرناش نوافق على الطلب لسه. والسبب:') }}</p>
          <p class="mt-2 rounded-sm border border-danger/30 bg-danger/5 px-3 py-2 text-[15px] text-ink-900">{{ application.rejection_reason || '—' }}</p>
          <div class="mt-4"><BaseButton @click="startEditing">{{ L('Fix and send again', 'عدّل وابعت تاني') }}</BaseButton></div>
        </template>

        <template v-else>
          <h1 class="font-display text-h2 font-semibold text-ink-900">{{ application.business_name }}</h1>
          <p class="mt-2 text-ink-700">{{ L('This profile is not active. Contact support for help.', 'الصفحة دي مش مفعّلة. كلّم الدعم الفني.') }}</p>
        </template>

        <!-- details, photos, AI writer while not yet live -->
        <template v-if="['pending', 'rejected'].includes(status)">
          <dl class="mt-6 grid grid-cols-1 gap-3 border-t border-line-200 pt-5 text-[14px] sm:grid-cols-2">
            <div><dt class="text-ink-500">{{ L('Category', 'النشاط') }}</dt><dd class="font-semibold text-ink-900">{{ categoryName(application.category) }}</dd></div>
            <div><dt class="text-ink-500">{{ L('Area', 'المنطقة') }}</dt><dd class="font-semibold text-ink-900">{{ areaName(application.area) }}</dd></div>
            <div><dt class="text-ink-500">{{ L('Phone', 'الموبايل') }}</dt><dd class="font-semibold text-ink-900" dir="ltr">{{ application.phone }}</dd></div>
            <div v-if="application.min_price"><dt class="text-ink-500">{{ L('Prices', 'الأسعار') }}</dt><dd class="font-semibold text-ink-900">{{ Number(application.min_price).toLocaleString() }}<template v-if="application.max_price"> – {{ Number(application.max_price).toLocaleString() }}</template> {{ L('EGP', 'جنيه') }}</dd></div>
          </dl>
          <div v-if="application.tagline || application.description" class="mt-4 rounded-md bg-surface-50 p-4">
            <p v-if="application.tagline" class="font-semibold text-ink-900">{{ application.tagline }}</p>
            <p v-if="application.description" class="mt-1 whitespace-pre-line text-[14px] text-ink-700">{{ application.description }}</p>
          </div>
          <div class="mt-3 flex flex-wrap gap-3">
            <BaseButton v-if="status === 'pending'" variant="secondary" size="sm" @click="startEditing">{{ L('Edit details', 'عدّل البيانات') }}</BaseButton>
          </div>

          <div class="mt-6 border-t border-line-200 pt-5">
            <h2 class="text-h4 font-semibold text-ink-900">{{ L('Photos of your work', 'صور من شغلك') }}</h2>
            <p class="mt-1 text-[14px] text-ink-500">{{ L('Real photos of your place or work. Dresses look best on a mannequin or hanger. Photos go live when you are approved.', 'صور حقيقية للمكان أو لشغلك. الفساتين شكلها أحلى على مانيكان أو شماعة. الصور هتظهر أول ما تتوافق.') }}</p>
            <input ref="picker" class="hidden" type="file" multiple accept="image/jpeg,image/png,image/webp" @change="addPhotos">
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
              <div v-for="p in photos" :key="p.id" class="group relative aspect-square overflow-hidden rounded-md border border-line-200 bg-surface-50">
                <img v-if="p.preview" :src="p.preview" alt="" class="h-full w-full object-cover">
                <button class="absolute end-1 top-1 rounded-pill bg-white/90 px-2 py-0.5 text-[12px] font-semibold text-danger shadow-1" @click="removePhoto(p)">✕</button>
              </div>
              <button v-if="photos.length < options.media_limit" class="flex aspect-square flex-col items-center justify-center rounded-md border-2 border-dashed border-line-200 text-[13px] font-semibold text-ink-500 hover:border-primary-500 hover:text-primary-700 disabled:opacity-50" :disabled="uploading" @click="picker?.click()">
                <span class="text-[22px]">＋</span>{{ uploading ? L('Uploading…', 'جاري الرفع…') : L('Add photos', 'أضف صور') }}
              </button>
            </div>
          </div>

          <div class="mt-6 border-t border-line-200 pt-5">
            <h2 class="text-h4 font-semibold text-ink-900">✦ {{ L('Write my description', 'اكتبلي الوصف') }}</h2>
            <p class="mt-1 text-[14px] text-ink-500">{{ L('Tell us a few things that make you special and we will write a short Arabic description for your page.', 'قولنا كام حاجة بتميّزك وإحنا هنكتب وصف قصير بالعربي لصفحتك.') }}</p>
            <textarea v-model="highlights" rows="2" maxlength="1000" :placeholder="L('e.g. kosha stage, 400 guests, free parking', 'مثلًا: كوشة كبيرة، ٤٠٠ معزوم، جراج مجاني')" class="mt-2 w-full rounded-sm border border-line-200 px-3 py-2 text-[14px]" />
            <BaseButton class="mt-2" variant="secondary" size="sm" :loading="aiBusy" @click="aiWrite">{{ L('Write it for me', 'اكتبه') }}</BaseButton>
          </div>
        </template>
      </div>

      <!-- FORM -->
      <form v-if="showForm" class="rounded-lg border border-line-200 bg-surface-100 p-6 shadow-1 sm:p-8" @submit.prevent="submit">
        <h1 class="font-display text-h2 font-semibold text-ink-900">{{ application ? L('Update your application', 'عدّل طلبك') : L('Join Farahna as a vendor', 'انضم لفرحنا كمورّد') }}</h1>
        <p class="mt-1 text-ink-500">{{ L('It takes about 3 minutes. Our team checks every business before it appears to couples.', 'هياخد حوالي ٣ دقايق. فريقنا بيراجع كل نشاط قبل ما يظهر للعرايس.') }}</p>

        <p v-if="serverError" role="alert" class="mt-4 rounded-sm bg-danger/10 px-3 py-2 text-[14px] text-danger">{{ serverError }}</p>

        <!-- category -->
        <fieldset class="mt-6">
          <legend class="text-[14px] font-semibold text-ink-900">{{ L('What do you offer?', 'نشاطك إيه؟') }}</legend>
          <div class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <button v-for="c in options.categories" :key="c.id" type="button" @click="form.category_id = c.id"
              :class="['rounded-md border p-3 text-center text-[14px] font-semibold transition', form.category_id === c.id ? 'border-primary-700 bg-primary-050 text-primary-700' : 'border-line-200 text-ink-700 hover:border-primary-500']">
              <span class="block text-[24px]">{{ categoryIcons[c.slug] || '✨' }}</span>{{ categoryName(c) }}
            </button>
          </div>
          <p v-if="errors.category_id" class="mt-1 text-[13px] text-danger">{{ errors.category_id }}</p>
        </fieldset>

        <!-- business -->
        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label class="block sm:col-span-2">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('Business name', 'اسم النشاط') }}</span>
            <input v-model="form.business_name" maxlength="180" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2.5" :placeholder="L('e.g. Crystal Wedding Hall', 'مثلًا: قاعة كريستال')">
            <span v-if="errors.business_name" class="mt-1 block text-[13px] text-danger">{{ errors.business_name }}</span>
          </label>
          <label class="block">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('Area in Mansoura', 'المنطقة في المنصورة') }}</span>
            <select v-model="form.area_id" class="mt-1 w-full rounded-sm border border-line-200 bg-white px-3 py-2.5">
              <option value="" disabled>{{ L('Choose…', 'اختار…') }}</option>
              <option v-for="a in options.areas" :key="a.id" :value="a.id">{{ areaName(a) }}</option>
            </select>
            <span v-if="errors.area_id" class="mt-1 block text-[13px] text-danger">{{ errors.area_id }}</span>
          </label>
          <label class="block">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('Address', 'العنوان') }} <span class="font-normal text-ink-300">{{ L('(optional)', '(اختياري)') }}</span></span>
            <input v-model="form.address_line" maxlength="255" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2.5">
          </label>
        </div>

        <!-- phone + code -->
        <div class="mt-5 rounded-md border border-line-200 bg-surface-50 p-4">
          <label class="block">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('Business mobile number', 'رقم موبايل النشاط') }}</span>
            <div class="mt-1 flex flex-wrap gap-2">
              <input v-model="form.phone" dir="ltr" inputmode="tel" maxlength="20" placeholder="01xxxxxxxxx" class="min-w-0 flex-1 rounded-sm border border-line-200 bg-white px-3 py-2.5">
              <template v-if="needsCode">
                <BaseButton type="button" variant="secondary" :loading="sendingCode" @click="sendCode('sms')">{{ L('Send code', 'ابعت كود') }}</BaseButton>
                <BaseButton type="button" variant="ghost" :disabled="sendingCode" @click="sendCode('whatsapp')">{{ L('Via WhatsApp', 'على واتساب') }}</BaseButton>
              </template>
            </div>
            <span v-if="errors.phone" class="mt-1 block text-[13px] text-danger">{{ errors.phone }}</span>
          </label>
          <p class="mt-1 text-[13px] text-ink-500">{{ L('Couples will contact you on this number. We send a code to make sure it is yours.', 'العرايس هيكلموك على الرقم ده. بنبعت كود عشان نتأكد إنه رقمك.') }}</p>
          <div v-if="needsCode && codeSentTo" class="mt-3">
            <p v-if="codeInfo" class="text-[13px] font-semibold text-primary-700">{{ codeInfo }}</p>
            <input v-model="code" inputmode="numeric" maxlength="6" placeholder="••••••" dir="ltr" class="mt-2 w-40 rounded-sm border border-line-200 bg-white px-3 py-2 text-center text-[18px] tracking-[0.4em]">
          </div>
          <p v-if="errors.code" class="mt-1 text-[13px] text-danger">{{ errors.code }}</p>
          <p v-if="!needsCode" class="mt-2 text-[13px] font-semibold" style="color: var(--avail-available-fg)">✓ {{ L('Number verified', 'الرقم متأكَّد منه') }}</p>
        </div>

        <!-- optional extras -->
        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('WhatsApp', 'واتساب') }} <span class="font-normal text-ink-300">{{ L('(if different)', '(لو رقم تاني)') }}</span></span>
            <input v-model="form.whatsapp" dir="ltr" inputmode="tel" maxlength="20" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2.5">
          </label>
          <label class="block">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('Instagram or Facebook page', 'إنستجرام أو صفحة فيسبوك') }}</span>
            <input v-model="form.instagram" dir="ltr" maxlength="120" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2.5" placeholder="@yourpage">
          </label>
          <label class="block">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('Starting price (EGP)', 'السعر يبدأ من (جنيه)') }}</span>
            <input v-model="form.min_price" type="number" min="0" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2.5">
          </label>
          <label class="block">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('Up to (EGP)', 'لحد (جنيه)') }}</span>
            <input v-model="form.max_price" type="number" min="0" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2.5">
            <span v-if="errors.max_price" class="mt-1 block text-[13px] text-danger">{{ errors.max_price }}</span>
          </label>
          <label class="block">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('Years of experience', 'سنين الخبرة') }}</span>
            <input v-model="form.experience_years" type="number" min="0" max="80" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2.5">
          </label>
          <label class="block sm:col-span-2">
            <span class="text-[14px] font-semibold text-ink-900">{{ L('About your business', 'عن نشاطك') }} <span class="font-normal text-ink-300">{{ L('(optional, we can write it for you after you send)', '(اختياري، نقدر نكتبهولك بعد ما تبعت)') }}</span></span>
            <textarea v-model="form.description" rows="4" maxlength="5000" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2.5" />
          </label>
        </div>

        <div class="mt-6 flex flex-wrap items-center gap-3">
          <BaseButton type="submit" size="lg" :loading="saving">{{ application ? L('Save and send', 'احفظ وابعت') : L('Send application', 'ابعت الطلب') }}</BaseButton>
          <BaseButton v-if="application" type="button" variant="ghost" @click="editing = false">{{ L('Cancel', 'إلغاء') }}</BaseButton>
          <RouterLink v-if="!application" to="/claim" class="text-[14px] font-semibold text-primary-700">{{ L('Already listed on Farahna? Claim it instead', 'نشاطك موجود على فرحنا؟ استلمه بدل كده') }}</RouterLink>
        </div>
        <p class="mt-3 text-[12px] text-ink-300">{{ L('Photos come next, right after you send.', 'الصور هتضيفها في الخطوة الجاية بعد ما تبعت.') }}</p>
      </form>
    </template>
  </section>
</template>
