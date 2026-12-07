<script setup>
import { onMounted, ref } from 'vue'
import RatingStars from '@/components/ui/RatingStars.vue'
import { fetchAdminVendors, setVendorFeatured, setVendorSample, setVendorStatus } from '@/services/trust'
import { toast } from '@/lib/toast'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const isAdmin = auth.role === 'admin'
const rows = ref([])
const q = ref('')
const status = ref('')
const sample = ref('')
const page = ref(1)
const lastPage = ref(1)
const loading = ref(false)
const error = ref('')
const busy = ref(null)

const chip = (value) => value === 'active'
  ? { color: 'var(--avail-available-fg)', background: 'var(--avail-available-bg)' }
  : value === 'suspended' || value === 'rejected'
    ? { color: 'var(--color-danger)', background: 'rgb(254 226 226)' }
    : { color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' }

async function load(targetPage = 1) {
  loading.value = true
  error.value = ''
  try {
    const response = await fetchAdminVendors({
      page: targetPage,
      per_page: 30,
      ...(q.value.trim() ? { q: q.value.trim() } : {}),
      ...(status.value ? { status: status.value } : {}),
      ...(sample.value !== '' ? { sample: sample.value } : {}),
    })
    rows.value = response.data || []
    page.value = response.current_page || targetPage
    lastPage.value = response.last_page || 1
  } catch (exception) {
    rows.value = []
    error.value = exception.response?.data?.message || 'Vendors could not be loaded.'
  } finally {
    loading.value = false
  }
}

function reason(promptText, minimum = 10) {
  const answer = window.prompt(promptText, '')?.trim()
  if (!answer) return null
  if (answer.length < minimum) {
    error.value = `Please record a reason of at least ${minimum} characters.`
    return null
  }
  return answer
}

async function feature(vendor) {
  const desired = !vendor.featured
  const explanation = reason(desired ? 'Why should this vendor be featured?' : 'Why is this vendor being unfeatured?', 5)
  if (!explanation) return
  busy.value = `feature-${vendor.id}`
  error.value = ''
  try {
    const updated = await setVendorFeatured(vendor.id, desired, explanation)
    vendor.featured = updated.featured
    toast(vendor.featured ? `Featured ${vendor.name}.` : `Unfeatured ${vendor.name}.`)
  } catch (exception) {
    error.value = exception.response?.data?.message || 'The featured state could not be changed.'
  } finally {
    busy.value = null
  }
}

async function changeStatus(vendor) {
  const desired = vendor.status === 'suspended' ? 'active' : 'suspended'
  const explanation = reason(desired === 'suspended' ? 'Why is this vendor being suspended?' : 'Why is this vendor being restored?')
  if (!explanation) return
  busy.value = `status-${vendor.id}`
  error.value = ''
  try {
    const updated = await setVendorStatus(vendor.id, desired, explanation)
    vendor.status = updated.status
    if (updated.status !== 'active') vendor.featured = false
    toast(updated.status === 'active' ? `Restored ${vendor.name}.` : `Suspended ${vendor.name}.`)
  } catch (exception) {
    error.value = exception.response?.data?.message || 'The vendor status could not be changed.'
  } finally {
    busy.value = null
  }
}

async function toggleSample(vendor) {
  busy.value = `sample-${vendor.id}`
  error.value = ''
  try {
    const updated = await setVendorSample(vendor.id, !vendor.is_sample)
    vendor.is_sample = updated.is_sample
    toast(vendor.is_sample ? `${vendor.name} marked as a sample listing.` : `${vendor.name} marked as a real vendor.`)
  } catch (exception) {
    error.value = exception.response?.data?.message || 'The sample flag could not be changed.'
  } finally {
    busy.value = null
  }
}

onMounted(load)
</script>

<template>
  <section class="overflow-hidden rounded-md border border-line-200 bg-surface-100">
    <form class="flex flex-wrap items-center gap-3 border-b border-line-200 px-5 py-3" @submit.prevent="load(1)">
      <h3 class="me-auto text-h4 font-semibold text-ink-900">All vendors</h3>
      <select v-model="status" class="rounded-sm border border-line-200 px-3 py-2 text-[13px]" @change="load(1)">
        <option value="">All statuses</option><option value="pending">Pending</option><option value="active">Active</option><option value="suspended">Suspended</option><option value="rejected">Rejected</option>
      </select>
      <select v-model="sample" class="rounded-sm border border-line-200 px-3 py-2 text-[13px]" @change="load(1)">
        <option value="">Real + sample</option><option value="0">Real only</option><option value="1">Samples only</option>
      </select>
      <input v-model="q" maxlength="120" placeholder="Search vendors…" class="rounded-sm border border-line-200 px-3 py-2 text-[13px]">
      <button class="rounded-sm bg-primary-700 px-4 py-2 text-[13px] font-semibold text-white">Search</button>
    </form>
    <p v-if="error" class="m-4 rounded-sm bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ error }}</p>
    <p v-if="loading" class="p-8 text-center text-sm text-ink-500">Loading vendors…</p>

    <div v-else class="overflow-x-auto">
      <table class="w-full min-w-[52rem] text-[14px]">
        <thead class="text-[12px] uppercase tracking-wide text-ink-500">
          <tr class="border-b border-line-200"><th class="px-5 py-2 text-start font-semibold">Vendor</th><th class="px-5 py-2 text-start font-semibold">Category</th><th class="px-5 py-2 text-start font-semibold">Area</th><th class="px-5 py-2 text-start font-semibold">Rating</th><th class="px-5 py-2 text-start font-semibold">Status</th><th class="px-5 py-2 text-end font-semibold">Actions</th></tr>
        </thead>
        <tbody>
          <tr v-for="vendor in rows" :key="vendor.id" class="border-b border-line-200 last:border-0">
            <td class="px-5 py-3 font-medium text-ink-900">{{ vendor.name }}<span v-if="vendor.featured" class="ms-2 rounded-pill bg-secondary-100 px-2 py-0.5 text-[11px] font-semibold text-secondary-500">★ Featured</span><span v-if="vendor.is_sample" class="ms-2 rounded-pill bg-line-200 px-2 py-0.5 text-[11px] font-semibold text-ink-500">Sample</span></td>
            <td class="px-5 py-3 text-ink-500">{{ vendor.category }}</td><td class="px-5 py-3 text-ink-500">{{ vendor.area }}</td>
            <td class="px-5 py-3"><RatingStars v-if="vendor.rating" :value="vendor.rating" size="sm" /><span v-else class="text-ink-300">—</span></td>
            <td class="px-5 py-3"><span class="rounded-pill px-2.5 py-1 text-[12px] font-semibold capitalize" :style="chip(vendor.status)">{{ vendor.status }}</span></td>
            <td class="px-5 py-3 text-end">
              <button v-if="isAdmin" class="text-[13px] font-semibold text-ink-500 disabled:opacity-50" :disabled="busy" :title="'Sample listings are hidden when HIDE_SAMPLE_VENDORS=true'" @click="toggleSample(vendor)">{{ vendor.is_sample ? 'Mark real' : 'Mark sample' }}</button>
              <button v-if="isAdmin && vendor.status === 'active'" class="ms-3 text-[13px] font-semibold text-primary-700 disabled:opacity-50" :disabled="busy" @click="feature(vendor)">{{ vendor.featured ? 'Unfeature' : 'Feature' }}</button>
              <button v-if="isAdmin && ['active', 'suspended'].includes(vendor.status)" class="ms-3 text-[13px] font-semibold text-danger disabled:opacity-50" :disabled="busy" @click="changeStatus(vendor)">{{ vendor.status === 'suspended' ? 'Restore' : 'Suspend' }}</button>
            </td>
          </tr>
          <tr v-if="!rows.length"><td colspan="6" class="px-5 py-8 text-center text-ink-500">No vendors match these filters.</td></tr>
        </tbody>
      </table>
    </div>

    <div v-if="lastPage > 1" class="flex items-center justify-between border-t border-line-200 px-5 py-3 text-sm text-ink-500">
      <button :disabled="page <= 1" class="font-semibold text-primary-700 disabled:text-ink-300" @click="load(page - 1)">← Previous</button><span>Page {{ page }} of {{ lastPage }}</span><button :disabled="page >= lastPage" class="font-semibold text-primary-700 disabled:text-ink-300" @click="load(page + 1)">Next →</button>
    </div>
  </section>
</template>
