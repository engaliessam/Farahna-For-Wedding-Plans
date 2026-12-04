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
    error.value = exception.response?.data?.message || 'The vendor catalog could not be loaded.'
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
    toast('Package created.')
  } catch (exception) { error.value = apiError(exception, 'The package could not be created.') }
  finally { busy.value = null }
}

async function savePackage(item) {
  busy.value = `package-${item.id}`
  error.value = ''
  try {
    Object.assign(item, mapPackage(await updateVendorPackage(item.id, packagePayload(item))))
    toast('Package saved.')
  } catch (exception) { error.value = apiError(exception, 'The package could not be saved.') }
  finally { busy.value = null }
}

async function archivePackage(item) {
  if (!window.confirm('Archive this package? Existing booking snapshots will remain unchanged.')) return
  try {
    await archiveVendorPackage(item.id)
    item.is_active = false
    toast('Package archived.')
  } catch (exception) { error.value = apiError(exception, 'The package could not be archived.') }
}

async function addService() {
  if (!newService.value.name.trim()) return
  busy.value = 'new-service'
  error.value = ''
  try {
    services.value.push(await createVendorService(servicePayload(newService.value)))
    newService.value = serviceDraft()
    toast('Service created.')
  } catch (exception) { error.value = apiError(exception, 'The service could not be created.') }
  finally { busy.value = null }
}

async function saveService(item) {
  busy.value = `service-${item.id}`
  error.value = ''
  try {
    Object.assign(item, await updateVendorService(item.id, servicePayload(item)))
    toast('Service saved.')
  } catch (exception) { error.value = apiError(exception, 'The service could not be saved.') }
  finally { busy.value = null }
}

async function archiveService(item) {
  if (!window.confirm('Archive this service?')) return
  try {
    await archiveVendorService(item.id)
    item.is_active = false
    toast('Service archived.')
  } catch (exception) { error.value = apiError(exception, 'The service could not be archived.') }
}

onMounted(load)
</script>

<template>
  <section class="space-y-4">
    <div><h2 class="text-h3 font-semibold text-ink-900">Packages &amp; services</h2><p class="mt-1 text-sm text-ink-500">Catalog edits are stored in Laravel. Accepted quotes and bookings retain their earlier snapshots.</p></div>
    <div class="flex gap-2"><button v-for="name in ['packages', 'services']" :key="name" class="rounded-pill px-4 py-2 text-sm font-semibold capitalize" :class="tab === name ? 'bg-primary-700 text-white' : 'border border-line-200 bg-white text-ink-700'" @click="tab = name">{{ name }}</button></div>
    <p v-if="error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ error }}</p>
    <p v-if="loading" class="rounded-md border border-line-200 bg-white p-8 text-center text-sm text-ink-500">Loading catalog…</p>

    <template v-else-if="tab === 'packages'">
      <form class="grid gap-3 rounded-md border border-primary-100 bg-primary-050 p-4 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="addPackage">
        <input v-model="newPackage.name" required maxlength="150" placeholder="New package name" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><input v-model.number="newPackage.price" required min="0" type="number" step="0.01" placeholder="Price (EGP)" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><select v-model="newPackage.time_slot" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><option value="any">Any period</option><option value="daytime">Daytime</option><option value="evening">Evening</option><option value="full_day">Full day</option></select><button class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy">Add package</button>
      </form>
      <article v-for="item in packages" :key="item.id" class="rounded-md border border-line-200 bg-surface-100 p-4" :class="!item.is_active && 'opacity-65'">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"><label class="text-xs font-semibold text-ink-500">Name<input v-model="item.name" maxlength="150" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">Price (EGP)<input v-model.number="item.price" min="0" type="number" step="0.01" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">Price type<select v-model="item.price_type" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option v-for="value in ['fixed','per_person','per_hour','starting_at']" :key="value" :value="value">{{ value.replaceAll('_', ' ') }}</option></select></label><label class="text-xs font-semibold text-ink-500">Period<select v-model="item.time_slot" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option v-for="value in ['any','daytime','evening','full_day']" :key="value" :value="value">{{ value.replaceAll('_', ' ') }}</option></select></label><label class="text-xs font-semibold text-ink-500">Included capacity<input v-model.number="item.capacity_included" min="1" type="number" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">Duration hours<input v-model.number="item.duration_hours" min="0.5" max="99.9" step="0.5" type="number" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500 sm:col-span-2">Inclusions (one per line)<textarea v-model="item.inclusions_text" rows="2" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm" /></label></div>
        <div class="mt-3 flex items-center gap-3"><label class="text-sm text-ink-600"><input v-model="item.is_active" type="checkbox" class="me-2">Visible to customers</label><button class="ms-auto rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy" @click="savePackage(item)">Save</button><button class="text-sm font-semibold text-danger" @click="archivePackage(item)">Archive</button></div>
      </article>
      <p v-if="!packages.length" class="rounded-md border border-line-200 bg-white p-8 text-center text-sm text-ink-500">No packages yet.</p>
    </template>

    <template v-else>
      <form class="grid gap-3 rounded-md border border-primary-100 bg-primary-050 p-4 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="addService"><input v-model="newService.name" required maxlength="150" placeholder="New service name" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><input v-model.number="newService.base_price" min="0" type="number" step="0.01" placeholder="Base price (optional)" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><select v-model="newService.price_type" class="rounded-sm border border-line-200 px-3 py-2 text-sm"><option v-for="value in ['fixed','per_person','per_hour','per_session','starting_at','rent','buy']" :key="value" :value="value">{{ value.replaceAll('_', ' ') }}</option></select><button class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy">Add service</button></form>
      <article v-for="item in services" :key="item.id" class="rounded-md border border-line-200 bg-surface-100 p-4" :class="!item.is_active && 'opacity-65'"><div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"><label class="text-xs font-semibold text-ink-500">Name<input v-model="item.name" maxlength="150" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">Base price<input v-model.number="item.base_price" min="0" type="number" step="0.01" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500">Price type<select v-model="item.price_type" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option v-for="value in ['fixed','per_person','per_hour','per_session','starting_at','rent','buy']" :key="value" :value="value">{{ value.replaceAll('_', ' ') }}</option></select></label><label class="text-xs font-semibold text-ink-500">Duration minutes<input v-model.number="item.duration_minutes" min="1" type="number" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label><label class="text-xs font-semibold text-ink-500 sm:col-span-2 lg:col-span-4">Description<textarea v-model="item.description" maxlength="3000" rows="2" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2 text-sm" /></label></div><div class="mt-3 flex items-center gap-3"><label class="text-sm text-ink-600"><input v-model="item.is_active" type="checkbox" class="me-2">Visible</label><label class="text-sm text-ink-600"><input v-model="item.is_addon" type="checkbox" class="me-2">Add-on</label><button class="ms-auto rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy" @click="saveService(item)">Save</button><button class="text-sm font-semibold text-danger" @click="archiveService(item)">Archive</button></div></article>
      <p v-if="!services.length" class="rounded-md border border-line-200 bg-white p-8 text-center text-sm text-ink-500">No services yet.</p>
    </template>
  </section>
</template>
