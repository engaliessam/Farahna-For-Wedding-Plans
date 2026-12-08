<script setup>
import { onMounted, ref } from 'vue'
import {
  archiveVendorPackage,
  archiveVendorService,
  createVendorPackage,
  createVendorService,
  fetchVendorPackages,
  fetchVendorServices,
  updateVendorPackage,
  updateVendorService,
} from '@/services/trust'
import { toast } from '@/lib/toast'
import { useL } from '@/i18n'

const L = useL()
const PRICE_TYPES = { fixed: 'سعر ثابت', per_person: 'للفرد', per_hour: 'بالساعة', per_session: 'للجلسة', starting_at: 'يبدأ من', rent: 'إيجار', buy: 'شراء' }
const PERIODS = { any: 'أي وقت', daytime: 'نهاري', evening: 'مسائي', full_day: 'يوم كامل' }
const opt = (map, value) => L(value.replaceAll('_', ' '), map[value] || value)

const tab = ref('packages')
const packages = ref([])
const services = ref([])
const loading = ref(true)
const error = ref('')
const busy = ref(null)

const packageDraft = () => ({ name: '', price: '', price_type: 'fixed', time_slot: 'any', day_type: 'any', capacity_included: '', duration_hours: '', description: '', inclusions_text: '', is_active: true })
const serviceDraft = () => ({ name: '', base_price: '', price_type: 'fixed', duration_minutes: '', description: '', is_addon: false, is_active: true })
const newPackage = ref(packageDraft())
const newService = ref(serviceDraft())

const mapPackage = (item) => ({ ...item, inclusions_text: (item.inclusions || []).join('\n') })
const nullableNumber = (value) => value === '' || value === null || value === undefined ? null : Number(value)
const packagePayload = (item) => ({
  name: item.name.trim(),
  price: Number(item.price),
  price_type: item.price_type,
  currency: 'EGP',
  time_slot: item.time_slot,
  day_type: item.day_type,
  capacity_included: nullableNumber(item.capacity_included),
  duration_hours: nullableNumber(item.duration_hours),
  description: item.description || null,
  inclusions: String(item.inclusions_text || '').split(/\r?\n|,/).map((value) => value.trim()).filter(Boolean),
  is_active: Boolean(item.is_active),
})
const servicePayload = (item) => ({
  name: item.name.trim(),
  base_price: nullableNumber(item.base_price),
  price_type: item.price_type,
  duration_minutes: nullableNumber(item.duration_minutes),
  description: item.description || null,
  is_addon: Boolean(item.is_addon),
  is_active: Boolean(item.is_active),
})

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [packageRows, serviceRows] = await Promise.all([fetchVendorPackages(), fetchVendorServices()])
    packages.value = (packageRows || []).map(mapPackage)
    services.value = serviceRows || []
  } catch (exception) {
    error.value = exception.response?.data?.message || L('The vendor catalog could not be loaded.', 'ماقدرناش نحمّل الباقات.')
  } finally {
    loading.value = false
  }
}

function apiError(exception, fallback) {
  return Object.values(exception.response?.data?.errors || {})[0]?.[0] || exception.response?.data?.message || fallback
}

async function addPackage() {
  if (!newPackage.value.name.trim()) return
  busy.value = 'new-package'
  error.value = ''
  try {
    packages.value.push(mapPackage(await createVendorPackage(packagePayload(newPackage.value))))
    newPackage.value = packageDraft()
    toast(L('Package created.', 'الباقة اتضافت.'))
  } catch (exception) { error.value = apiError(exception, L('The package could not be created.', 'ماقدرناش نضيف الباقة.')) }
  finally { busy.value = null }
}

async function savePackage(item) {
  busy.value = `package-${item.id}`
  error.value = ''
  try {
    Object.assign(item, mapPackage(await updateVendorPackage(item.id, packagePayload(item))))
    toast(L('Package saved.', 'الباقة اتحفظت.'))
  } catch (exception) { error.value = apiError(exception, L('The package could not be saved.', 'ماقدرناش نحفظ الباقة.')) }
  finally { busy.value = null }
}

async function archivePackage(item) {
  if (!window.confirm(L('Archive this package? Existing bookings will not change.', 'أرشفة الباقة دي؟ الحجوزات الحالية مش هتتأثر.'))) return
  try {
    await archiveVendorPackage(item.id)
    item.is_active = false
    toast(L('Package archived.', 'الباقة اتأرشفت.'))
  } catch (exception) { error.value = apiError(exception, L('The package could not be archived.', 'ماقدرناش نأرشف الباقة.')) }
}

async function addService() {
  if (!newService.value.name.trim()) return
  busy.value = 'new-service'
  error.value = ''
  try {
    services.value.push(await createVendorService(servicePayload(newService.value)))
    newService.value = serviceDraft()
    toast(L('Service created.', 'الخدمة اتضافت.'))
  } catch (exception) { error.value = apiError(exception, L('The service could not be created.', 'ماقدرناش نضيف الخدمة.')) }
  finally { busy.value = null }
}

async function saveService(item) {
  busy.value = `service-${item.id}`
  error.value = ''
  try {
    Object.assign(item, await updateVendorService(item.id, servicePayload(item)))
    toast(L('Service saved.', 'الخدمة اتحفظت.'))
  } catch (exception) { error.value = apiError(exception, L('The service could not be saved.', 'ماقدرناش نحفظ الخدمة.')) }
  finally { busy.value = null }
}

async function archiveService(item) {
  if (!window.confirm(L('Archive this service?', 'أرشفة الخدمة دي؟'))) return
  try {
    await archiveVendorService(item.id)
    item.is_active = false
    toast(L('Service archived.', 'الخدمة اتأرشفت.'))
  } catch (exception) { error.value = apiError(exception, L('The service could not be archived.', 'ماقدرناش نأرشف الخدمة.')) }
}

onMounted(load)
</script>

<template>
  <section class="space-y-4">
    <div><h2 class="text-h3 font-semibold text-ink-900">{{ L('Packages & services', 'الباقات والخدمات') }}</h2><p class="mt-1 text-sm text-ink-500">{{ L('Changes show on your page right away. Quotes and bookings already accepted keep their original terms.', 'التعديلات بتظهر في صفحتك على طول. العروض والحجوزات المقبولة بتفضل بشروطها الأصلية.') }}</p></div>
    <div class="flex gap-2"><button v-for="name in ['packages', 'services']" :key="name" class="rounded-pill px-4 py-2 text-sm font-semibold capitalize" :class="tab === name ? 'bg-primary-700 text-white' : 'border border-line-200 bg-white text-ink-700'" @click="tab = name">{{ name === 'packages' ? L('Packages', 'الباقات') : L('Services', 'الخدمات') }}</button></div>
    <p v-if="error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ error }}</p>
    <p v-if="loading" class="rounded-md border border-line-200 bg-white p-8 text-center text-sm text-ink-500">{{ L('Loading…', 'بنحمّل…') }}</p>

    <template v-else-if="tab === 'packages'">
      <form class="grid gap-3 rounded-md border border-primary-100 bg-primary-050 p-4 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="addPackage">
        <input v-model="newPackage.name" required maxlength="150" :placeholder="L('New package name', 'اسم الباقة الجديدة')" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><input v-model.number="newPackage.price" required min="0" type="number" step="0.01" :placeholder="L('Price (EGP)', 'السعر (جنيه)')" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><select v-model="newPackage.time_slot" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><option v-for="value in ['any','daytime','evening','full_day']" :key="value" :value="value">{{ opt(PERIODS, value) }}</option></select><button class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy">{{ L('Add package', 'أضف باقة') }}</button>
      </form>
      <article v-for="item in packages" :key="item.id" class="rounded-md border border-line-200 bg-surface-100 p-4" :class="!item.is_active && 'opacity-65'">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"><label class="text-xs font-semibold text-ink-500">{{ L('Name', 'الاسم') }}<input v-model="item.name" maxlength="150" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">{{ L('Price (EGP)', 'السعر (جنيه)') }}<input v-model.number="item.price" min="0" type="number" step="0.01" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">{{ L('Price type', 'نوع السعر') }}<select v-model="item.price_type" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option v-for="value in ['fixed','per_person','per_hour','starting_at']" :key="value" :value="value">{{ opt(PRICE_TYPES, value) }}</option></select></label><label class="text-xs font-semibold text-ink-500">{{ L('Period', 'الفترة') }}<select v-model="item.time_slot" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option v-for="value in ['any','daytime','evening','full_day']" :key="value" :value="value">{{ opt(PERIODS, value) }}</option></select></label><label class="text-xs font-semibold text-ink-500">{{ L('Guests included', 'عدد الضيوف المشمول') }}<input v-model.number="item.capacity_included" min="1" type="number" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">{{ L('Duration (hours)', 'المدة (ساعات)') }}<input v-model.number="item.duration_hours" min="0.5" max="99.9" step="0.5" type="number" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500 sm:col-span-2">{{ L('What is included (one per line)', 'الباقة بتشمل إيه (كل بند في سطر)') }}<textarea v-model="item.inclusions_text" rows="2" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm" /></label></div>
        <div class="mt-3 flex items-center gap-3"><label class="text-sm text-ink-600"><input v-model="item.is_active" type="checkbox" class="me-2">{{ L('Visible to customers', 'ظاهرة للعملاء') }}</label><button class="ms-auto rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy" @click="savePackage(item)">{{ L('Save', 'حفظ') }}</button><button class="text-sm font-semibold text-danger" @click="archivePackage(item)">{{ L('Archive', 'أرشفة') }}</button></div>
      </article>
      <p v-if="!packages.length" class="rounded-md border border-line-200 bg-white p-8 text-center text-sm text-ink-500">{{ L('No packages yet. Add your first one above.', 'لسه مافيش باقات. ضيف أول باقة من فوق.') }}</p>
    </template>

    <template v-else>
      <form class="grid gap-3 rounded-md border border-primary-100 bg-primary-050 p-4 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="addService"><input v-model="newService.name" required maxlength="150" :placeholder="L('New service name', 'اسم الخدمة الجديدة')" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><input v-model.number="newService.base_price" min="0" type="number" step="0.01" :placeholder="L('Base price (optional)', 'السعر الأساسي (اختياري)')" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><select v-model="newService.price_type" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><option v-for="value in ['fixed','per_person','per_hour','per_session','starting_at','rent','buy']" :key="value" :value="value">{{ opt(PRICE_TYPES, value) }}</option></select><button class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy">{{ L('Add service', 'أضف خدمة') }}</button></form>
      <article v-for="item in services" :key="item.id" class="rounded-md border border-line-200 bg-surface-100 p-4" :class="!item.is_active && 'opacity-65'"><div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"><label class="text-xs font-semibold text-ink-500">{{ L('Name', 'الاسم') }}<input v-model="item.name" maxlength="150" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">{{ L('Base price', 'السعر الأساسي') }}<input v-model.number="item.base_price" min="0" type="number" step="0.01" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">{{ L('Price type', 'نوع السعر') }}<select v-model="item.price_type" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option v-for="value in ['fixed','per_person','per_hour','per_session','starting_at','rent','buy']" :key="value" :value="value">{{ opt(PRICE_TYPES, value) }}</option></select></label><label class="text-xs font-semibold text-ink-500">{{ L('Duration (minutes)', 'المدة (دقايق)') }}<input v-model.number="item.duration_minutes" min="1" type="number" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500 sm:col-span-2 lg:col-span-4">{{ L('Description', 'الوصف') }}<textarea v-model="item.description" maxlength="3000" rows="2" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm" /></label></div><div class="mt-3 flex items-center gap-3"><label class="text-sm text-ink-600"><input v-model="item.is_active" type="checkbox" class="me-2">{{ L('Visible', 'ظاهرة') }}</label><label class="text-sm text-ink-600"><input v-model="item.is_addon" type="checkbox" class="me-2">{{ L('Add-on', 'إضافة') }}</label><button class="ms-auto rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy" @click="saveService(item)">{{ L('Save', 'حفظ') }}</button><button class="text-sm font-semibold text-danger" @click="archiveService(item)">{{ L('Archive', 'أرشفة') }}</button></div></article>
      <p v-if="!services.length" class="rounded-md border border-line-200 bg-white p-8 text-center text-sm text-ink-500">{{ L('No services yet.', 'لسه مافيش خدمات.') }}</p>
    </template>
  </section>
</template>
