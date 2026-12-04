<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import {
  approvePromotion,
  decideAppeal,
  fetchAdminMedia,
  fetchAppeals,
  fetchOwnerMediaBlob,
  fetchPromotionQueue,
  moderateMedia,
  rejectPromotion,
} from '@/services/trust'
import { toast } from '@/lib/toast'

const tabs = ['Media', 'Promotions', 'Appeals']
const active = ref('Media')
const rows = ref([])
const loading = ref(false)
const error = ref('')
const currentPage = ref(1)
const lastPage = ref(1)
const objectUrls = new Set()
let loadGeneration = 0

const label = (value) => String(value || '').replaceAll('_', ' ')
const date = (value) => value ? new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(new Date(value)) : '—'

function reconcilePreviews(nextRows) {
  const previewsById = new Map(rows.value.filter((item) => item.preview).map((item) => [item.id, item.preview]))
  const retainedUrls = new Set()
  nextRows.forEach((item) => {
    const preview = previewsById.get(item.id)
    if (!preview) return
    item.preview = preview
    retainedUrls.add(preview)
  })
  objectUrls.forEach((url) => {
    if (!retainedUrls.has(url)) URL.revokeObjectURL(url)
  })
  objectUrls.clear()
  retainedUrls.forEach((url) => objectUrls.add(url))
  rows.value = nextRows
}

async function load(page = 1) {
  const requestedTab = active.value
  const requestedPage = Math.max(1, Number(page) || 1)
  const generation = ++loadGeneration
  loading.value = true
  error.value = ''
  try {
    const response = requestedTab === 'Media'
      ? await fetchAdminMedia({ status: 'pending', per_page: 12, page: requestedPage })
      : requestedTab === 'Promotions'
        ? await fetchPromotionQueue({ status: 'pending', per_page: 12, page: requestedPage })
        : await fetchAppeals({ status: 'pending', per_page: 12, page: requestedPage })
    if (generation !== loadGeneration || active.value !== requestedTab) return
    const pagination = response.meta || response
    const responsePage = Number(pagination.current_page || requestedPage)
    const responseLastPage = Math.max(1, Number(pagination.last_page || responsePage))
    if (!(response.data || []).length && requestedPage > responseLastPage) {
      await load(responseLastPage)
      return
    }
    reconcilePreviews(response.data || [])
    currentPage.value = responsePage
    lastPage.value = responseLastPage
  } catch (exception) {
    if (generation !== loadGeneration || active.value !== requestedTab) return
    rows.value = []
    error.value = exception.response?.data?.message || `${requestedTab} moderation could not be loaded.`
  } finally {
    if (generation === loadGeneration && active.value === requestedTab) loading.value = false
  }
}

async function chooseTab(tab) {
  rows.value.forEach((item) => {
    if (item.preview) URL.revokeObjectURL(item.preview)
  })
  objectUrls.forEach((url) => URL.revokeObjectURL(url))
  objectUrls.clear()
  active.value = tab
  rows.value = []
  currentPage.value = 1
  lastPage.value = 1
  await load(1)
}

async function loadPreview(item) {
  if (item.preview || item.previewLoading) return
  item.previewLoading = true
  error.value = ''
  try {
    item.preview = await fetchOwnerMediaBlob(item.id)
    objectUrls.add(item.preview)
  } catch (exception) {
    error.value = exception.response?.data?.message || 'The private preview could not be loaded.'
  } finally {
    item.previewLoading = false
  }
}

function askReason(promptText) {
  const reason = window.prompt(promptText, '')?.trim()
  if (!reason) return null
  if (reason.length < 10) {
    error.value = 'A moderation reason must contain at least 10 characters.'
    return null
  }
  return reason
}

async function decide(item, decision) {
  const decisionTab = active.value
  const decisionPage = currentPage.value
  error.value = ''
  try {
    if (decisionTab === 'Media') {
      const reason = decision === 'rejected' ? askReason('Why is this media being rejected?') : null
      if (decision === 'rejected' && !reason) return
      await moderateMedia(item.id, decision, reason)
    } else if (decisionTab === 'Promotions') {
      if (decision === 'approved') await approvePromotion(item.id)
      else {
        const reason = askReason('Why is this promotion being rejected?')
        if (!reason) return
        await rejectPromotion(item.id, reason)
      }
    } else {
      const reason = askReason(`Explain why this appeal is being ${decision}.`)
      if (!reason) return
      await decideAppeal(item.id, decision, reason)
    }
    if (item.preview) {
      URL.revokeObjectURL(item.preview)
      objectUrls.delete(item.preview)
      item.preview = null
    }
    toast(`${decisionTab.slice(0, -1)} ${decision}.`)
    if (active.value === decisionTab) await load(decisionPage)
  } catch (exception) {
    error.value = exception.response?.data?.message || 'The moderation decision could not be saved.'
  }
}

onMounted(load)
onBeforeUnmount(() => objectUrls.forEach((url) => URL.revokeObjectURL(url)))
</script>

<template>
  <section class="space-y-4">
    <div>
      <h2 class="text-h3 font-semibold text-ink-900">Trust &amp; safety moderation</h2>
      <p class="mt-1 text-sm text-ink-500">Pending content and business-flow decisions from the live API.</p>
    </div>

    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Moderation queues">
      <button
        v-for="tab in tabs"
        :key="tab"
        type="button"
        class="rounded-pill px-4 py-2 text-sm font-semibold"
        :class="active === tab ? 'bg-primary-700 text-white' : 'border border-line-200 bg-white text-ink-700'"
        @click="chooseTab(tab)"
      >{{ tab }}</button>
    </div>

    <p v-if="error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ error }}</p>

    <div class="overflow-hidden rounded-md border border-line-200 bg-surface-100">
      <p v-if="loading" class="p-8 text-center text-sm text-ink-500">Loading {{ active.toLowerCase() }}…</p>
      <p v-else-if="!rows.length" class="p-8 text-center text-sm text-ink-500">There are no pending {{ active.toLowerCase() }} decisions.</p>

      <article v-for="item in rows" v-else :key="item.id" class="border-b border-line-200 p-5 last:border-b-0">
        <template v-if="active === 'Media'">
          <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex min-w-0 gap-4">
              <img v-if="item.type === 'image' && item.preview" :src="item.preview" :alt="item.alt_text || ''" class="h-24 w-32 shrink-0 rounded-sm object-cover">
              <video v-else-if="item.type === 'video' && item.preview" :src="item.preview" class="h-24 w-32 shrink-0 rounded-sm object-cover" controls />
              <button v-else class="grid h-24 w-32 shrink-0 place-items-center rounded-sm border border-line-200 bg-surface-50 px-2 text-center text-xs font-semibold text-primary-700 disabled:text-ink-400" :disabled="item.previewLoading" @click="loadPreview(item)">{{ item.previewLoading ? 'Loading…' : 'Load private preview' }}</button>
              <div>
              <p class="font-semibold text-ink-900">{{ item.vendor?.business_name || 'Vendor media' }}</p>
              <p class="mt-1 text-xs text-ink-500">{{ item.mime_type }} · {{ Math.ceil((item.size_bytes || 0) / 1024) }} KB · uploaded {{ date(item.created_at) }}</p>
              <p v-if="item.caption || item.alt_text" class="mt-2 text-sm text-ink-700">{{ item.caption || item.alt_text }}</p>
              </div>
            </div>
            <div class="flex gap-2">
              <button class="rounded-sm bg-success px-3 py-2 text-xs font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50" :disabled="!item.preview" @click="decide(item, 'approved')">Approve</button>
              <button class="rounded-sm bg-danger px-3 py-2 text-xs font-semibold text-white" @click="decide(item, 'rejected')">Reject</button>
            </div>
          </div>
        </template>

        <template v-else-if="active === 'Promotions'">
          <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
              <p class="font-semibold text-ink-900">{{ item.vendor?.business_name || `Vendor #${item.vendor_id}` }}</p>
              <p class="mt-1 text-sm capitalize text-ink-700">{{ label(item.placement) }} placement · {{ date(item.starts_at) }} to {{ date(item.ends_at) }}</p>
              <p class="mt-1 text-xs text-ink-500">Reserved plan credit: {{ item.used_plan_credit ? 'yes' : 'no' }}</p>
            </div>
            <div class="flex gap-2">
              <button class="rounded-sm bg-success px-3 py-2 text-xs font-semibold text-white" @click="decide(item, 'approved')">Approve</button>
              <button class="rounded-sm bg-danger px-3 py-2 text-xs font-semibold text-white" @click="decide(item, 'rejected')">Reject</button>
            </div>
          </div>
        </template>

        <template v-else>
          <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="max-w-3xl">
              <p class="font-semibold text-ink-900">{{ item.account?.name || 'Suspended account' }} <span class="font-normal text-ink-500">· {{ item.account?.email }}</span></p>
              <p class="mt-1 text-xs capitalize text-ink-500">{{ item.account?.role }} · submitted {{ date(item.created_at) }}</p>
              <p class="mt-3 whitespace-pre-wrap text-sm leading-6 text-ink-700">{{ item.body }}</p>
              <p class="mt-2 text-xs text-ink-500">Original reason: {{ item.account?.suspension_reason }}</p>
            </div>
            <div class="flex gap-2">
              <button class="rounded-sm bg-success px-3 py-2 text-xs font-semibold text-white" @click="decide(item, 'approved')">Lift suspension</button>
              <button class="rounded-sm bg-danger px-3 py-2 text-xs font-semibold text-white" @click="decide(item, 'rejected')">Reject appeal</button>
            </div>
          </div>
        </template>
      </article>

      <nav v-if="!loading && rows.length && lastPage > 1" class="flex items-center justify-between border-t border-line-200 px-5 py-3" aria-label="Moderation queue pages">
        <button type="button" class="rounded-sm border border-line-200 px-3 py-1.5 text-xs font-semibold text-primary-700 disabled:cursor-not-allowed disabled:opacity-50" :disabled="currentPage <= 1" @click="load(currentPage - 1)">Previous</button>
        <span class="text-xs text-ink-500">Page {{ currentPage }} of {{ lastPage }}</span>
        <button type="button" class="rounded-sm border border-line-200 px-3 py-1.5 text-xs font-semibold text-primary-700 disabled:cursor-not-allowed disabled:opacity-50" :disabled="currentPage >= lastPage" @click="load(currentPage + 1)">Next</button>
      </nav>
    </div>
  </section>
</template>
