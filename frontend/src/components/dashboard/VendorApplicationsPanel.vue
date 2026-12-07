<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { toast } from '@/lib/toast'
import { useAuthStore } from '@/stores/auth'
import {
  approveVendor,
  fetchAdminVendors,
  fetchOwnerMediaBlob,
  fetchVendorApplicationForReview,
  rejectVendor,
} from '@/services/trust'

const emit = defineEmits(['resolved'])
const auth = useAuthStore()
const isAdmin = computed(() => auth.role === 'admin')

const rows = ref([])
const loading = ref(false)
const error = ref('')
const selected = ref(null)
const detailLoading = ref(false)
const photos = ref([])
const objectUrls = []
const busy = ref(false)
const rejectReason = ref('')
const approveNote = ref('Checked business details and phone')
const roiThreshold = ref(0)
const commissionRate = ref(10)

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await fetchAdminVendors({ status: 'pending', per_page: 50 })
    rows.value = response.data || []
  } catch (exception) {
    error.value = exception.response?.data?.message || 'Applications could not be loaded.'
  } finally {
    loading.value = false
  }
}

async function open(row) {
  detailLoading.value = true
  selected.value = null
  photos.value = []
  rejectReason.value = ''
  try {
    selected.value = await fetchVendorApplicationForReview(row.id)
    photos.value = (selected.value.media || []).map((m) => ({ ...m, preview: null }))
    await Promise.all(photos.value.filter((m) => m.type === 'image').map(async (m) => {
      try {
        m.preview = await fetchOwnerMediaBlob(m.id)
        objectUrls.push(m.preview)
      } catch {
        m.preview = null
      }
    }))
  } catch (exception) {
    toast(exception.response?.data?.message || 'The application could not be opened.', 'error')
  } finally {
    detailLoading.value = false
  }
}

function done(message) {
  rows.value = rows.value.filter((r) => r.id !== selected.value.id)
  emit('resolved', selected.value.id)
  toast(message)
  selected.value = null
}

async function approve() {
  if (approveNote.value.trim().length < 5) { toast('Add a short approval note (5+ characters).', 'error'); return }
  busy.value = true
  try {
    await approveVendor(selected.value.id, {
      commission_rate: Number(commissionRate.value),
      roi_threshold: Number(roiThreshold.value) || 0,
      verification_status: 'verified',
      reason: approveNote.value.trim(),
    })
    done(`Approved ${selected.value.business_name}. The vendor has been notified.`)
  } catch (exception) {
    toast(exception.response?.data?.message || 'Approval failed.', 'error')
  } finally {
    busy.value = false
  }
}

async function reject() {
  if (rejectReason.value.trim().length < 10) { toast('Write the reason the vendor will see (10+ characters).', 'error'); return }
  busy.value = true
  try {
    await rejectVendor(selected.value.id, rejectReason.value.trim())
    done(`Sent back to ${selected.value.business_name} with your reason.`)
  } catch (exception) {
    toast(exception.response?.data?.message || 'Rejection failed.', 'error')
  } finally {
    busy.value = false
  }
}

const price = (v) => (v ? Number(v).toLocaleString() : null)
const quickReasons = [
  'Please add at least 4 real photos of your work or venue.',
  'We could not confirm this business. Please add your Instagram or Facebook page.',
  'Farahna currently serves Mansoura only. We will contact you when we open in your city.',
]

onMounted(load)
onBeforeUnmount(() => objectUrls.forEach((url) => URL.revokeObjectURL(url)))
</script>

<template>
  <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
    <!-- queue -->
    <section class="overflow-hidden rounded-md border border-line-200 bg-surface-100 lg:col-span-2">
      <div class="flex items-center justify-between border-b border-line-200 px-5 py-3">
        <h3 class="text-h4 font-semibold text-ink-900">Waiting for review</h3>
        <button class="text-[13px] font-semibold text-primary-700" @click="load">Refresh</button>
      </div>
      <p v-if="error" class="m-4 rounded-sm bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ error }}</p>
      <p v-if="loading" class="p-6 text-center text-sm text-ink-500">Loading…</p>
      <ul v-else>
        <li v-for="r in rows" :key="r.id">
          <button class="flex w-full items-center justify-between gap-3 border-b border-line-200 px-5 py-3 text-start hover:bg-surface-50"
            :class="selected?.id === r.id ? 'bg-primary-050' : ''" @click="open(r)">
            <span>
              <span class="block font-medium text-ink-900">{{ r.name }}</span>
              <span class="text-[13px] text-ink-500">{{ r.category }} · {{ r.area }}</span>
            </span>
            <span class="text-[12px] text-ink-300">{{ r.submitted }}<span v-if="r.source === 'self_signup'" class="ms-2 rounded-pill bg-primary-100 px-2 py-0.5 text-[11px] font-semibold text-primary-700">Sign-up</span></span>
          </button>
        </li>
        <li v-if="!rows.length" class="px-5 py-8 text-center text-sm text-ink-500">No applications waiting. 🎉</li>
      </ul>
    </section>

    <!-- detail -->
    <section class="rounded-md border border-line-200 bg-surface-100 p-5 lg:col-span-3">
      <p v-if="detailLoading" class="py-10 text-center text-sm text-ink-500">Opening…</p>
      <p v-else-if="!selected" class="py-10 text-center text-sm text-ink-500">Pick an application to review it.</p>
      <template v-else>
        <p class="text-[12px] font-bold uppercase tracking-wider text-primary-700">{{ selected.category?.name_en }} · {{ selected.area?.name_en }}</p>
        <h3 class="mt-1 font-display text-h3 font-semibold text-ink-900">{{ selected.business_name }}</h3>
        <p v-if="selected.tagline" dir="auto" class="mt-1 text-ink-700">{{ selected.tagline }}</p>

        <dl class="mt-4 grid grid-cols-1 gap-3 text-[14px] sm:grid-cols-2">
          <div><dt class="text-ink-500">Business phone (verified by code)</dt><dd class="font-semibold text-ink-900" dir="ltr">{{ selected.phone || '—' }}</dd></div>
          <div><dt class="text-ink-500">WhatsApp</dt><dd class="font-semibold text-ink-900" dir="ltr">{{ selected.whatsapp || '—' }}</dd></div>
          <div><dt class="text-ink-500">Instagram / Facebook</dt><dd class="font-semibold text-ink-900" dir="ltr">{{ selected.instagram || '—' }}</dd></div>
          <div><dt class="text-ink-500">Address</dt><dd class="font-semibold text-ink-900">{{ selected.address_line || '—' }}</dd></div>
          <div><dt class="text-ink-500">Prices (EGP)</dt><dd class="font-semibold text-ink-900">{{ price(selected.min_price) || '—' }}<template v-if="selected.max_price"> – {{ price(selected.max_price) }}</template></dd></div>
          <div><dt class="text-ink-500">Experience</dt><dd class="font-semibold text-ink-900">{{ selected.experience_years != null ? selected.experience_years + ' years' : '—' }}</dd></div>
          <div class="sm:col-span-2"><dt class="text-ink-500">Account owner</dt><dd class="font-semibold text-ink-900">{{ selected.owner?.name }} · <span dir="ltr">{{ selected.owner?.email }}</span></dd></div>
        </dl>

        <p v-if="selected.description" dir="auto" class="mt-4 whitespace-pre-line rounded-md bg-surface-50 p-3 text-[14px] text-ink-700">{{ selected.description }}</p>

        <h4 class="mt-5 text-[14px] font-semibold text-ink-900">Photos ({{ photos.length }})</h4>
        <div v-if="photos.length" class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4">
          <a v-for="p in photos" :key="p.id" :href="p.preview || undefined" target="_blank" class="block aspect-square overflow-hidden rounded-sm border border-line-200 bg-surface-50">
            <img v-if="p.preview" :src="p.preview" alt="" class="h-full w-full object-cover">
          </a>
        </div>
        <p v-else class="mt-1 text-[13px] text-ink-500">No photos yet. Approving now publishes the listing without photos.</p>

        <details v-if="selected.history?.length" class="mt-4 text-[13px] text-ink-500">
          <summary class="cursor-pointer font-semibold">History</summary>
          <ul class="mt-2 space-y-1">
            <li v-for="(h, i) in selected.history" :key="i">{{ h.created_at?.slice(0, 10) }} · {{ h.from_status || 'new' }} → {{ h.to_status }} · {{ h.reason }}</li>
          </ul>
        </details>

        <div class="mt-6 grid grid-cols-1 gap-4 border-t border-line-200 pt-5 sm:grid-cols-2">
          <div v-if="isAdmin" class="rounded-md border border-line-200 p-4">
            <p class="font-semibold text-ink-900">Approve</p>
            <p class="mt-1 text-[13px] text-ink-500">Publishes the listing and its photos, and tells the vendor by email and in the app.</p>
            <label class="mt-3 block text-[13px] text-ink-700">Commission %
              <input v-model="commissionRate" type="number" min="0" max="100" class="mt-1 w-full rounded-sm border border-line-200 px-2 py-1.5">
            </label>
            <label class="mt-2 block text-[13px] text-ink-700">ROI threshold in EGP (0 = commission starts now)
              <input v-model="roiThreshold" type="number" min="0" class="mt-1 w-full rounded-sm border border-line-200 px-2 py-1.5">
            </label>
            <label class="mt-2 block text-[13px] text-ink-700">Internal note
              <input v-model="approveNote" maxlength="500" class="mt-1 w-full rounded-sm border border-line-200 px-2 py-1.5">
            </label>
            <BaseButton class="mt-3" block :loading="busy" @click="approve">Approve and publish</BaseButton>
          </div>
          <div class="rounded-md border border-line-200 p-4" :class="isAdmin ? '' : 'sm:col-span-2'">
            <p class="font-semibold text-ink-900">Send back</p>
            <p class="mt-1 text-[13px] text-ink-500">The vendor sees this reason and can fix the application and send it again.</p>
            <div class="mt-2 flex flex-wrap gap-1.5">
              <button v-for="q in quickReasons" :key="q" type="button" class="rounded-pill border border-line-200 px-2.5 py-1 text-[12px] text-ink-700 hover:border-primary-500" @click="rejectReason = q">{{ q.split('.')[0] }}</button>
            </div>
            <textarea v-model="rejectReason" rows="4" maxlength="500" class="mt-2 w-full rounded-sm border border-line-200 px-2 py-1.5 text-[14px]" placeholder="Reason the vendor will see (Arabic is fine)" />
            <BaseButton class="mt-2" block variant="danger" :loading="busy" @click="reject">Send back with reason</BaseButton>
          </div>
        </div>
      </template>
    </section>
  </div>
</template>
