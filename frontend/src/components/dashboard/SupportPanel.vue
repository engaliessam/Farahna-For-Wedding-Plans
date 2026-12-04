<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { createSupportTicket, getSupportTicket, getSupportTickets, replySupportTicket, updateSupportTicket } from '@/services/data'

const route = useRoute()
const auth = useAuthStore()
const isStaff = computed(() => auth.hasCapabilities('support.manage'))
const tickets = ref([])
const selected = ref(null)
const comments = ref([])
const loading = ref(true)
const loadingTicket = ref(false)
const loadingMoreTickets = ref(false)
const loadingMoreComments = ref(false)
const error = ref('')
const creating = ref(false)
const creatingTicket = ref(false)
const replying = ref(false)
const updating = ref(false)
const reply = ref('')
const internal = ref(false)
const form = ref({ category: 'booking', subject: '', body: '' })
const filters = ref({ status: '', priority: '' })
const ticketNextPage = ref(null)
const commentNextCursor = ref(null)
let ticketRequestVersion = 0

const statuses = ['open', 'pending_customer', 'pending_staff', 'resolved', 'closed']
const priorities = ['low', 'normal', 'high', 'urgent']
const categories = ['account', 'vendor', 'booking', 'payment', 'safety', 'other']

function label(value) {
  return value?.replaceAll('_', ' ') || ''
}

function date(value) {
  return value ? new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(value)) : ''
}

function errorMessage(exception, fallback) {
  const validation = Object.values(exception.response?.data?.errors || {}).flat().find(Boolean)
  if (validation) return validation
  if (exception.response?.status === 429) return 'Too many support requests. Please wait a moment and retry.'
  if (!exception.response) return 'Farahna could not be reached. Check your connection and try again.'
  return exception.response?.data?.message || fallback
}

function mergeById(items) {
  return [...new Map(items.map((item) => [item.id, item])).values()]
}

async function loadTickets({ selectFirst = true, append = false } = {}) {
  if (append && !ticketNextPage.value) return
  const requestVersion = ++ticketRequestVersion
  if (append) loadingMoreTickets.value = true
  else loading.value = true

  try {
    const params = Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value))
    if (append) params.page = ticketNextPage.value
    const response = await getSupportTickets(params)
    if (requestVersion !== ticketRequestVersion) return

    tickets.value = append ? mergeById([...tickets.value, ...(response.data || [])]) : (response.data || [])
    ticketNextPage.value = response.current_page < response.last_page ? response.current_page + 1 : null
    error.value = ''
    if (selectFirst) {
      const requested = Number(route.query.ticket)
      const target = tickets.value.find((ticket) => ticket.id === requested) || tickets.value[0]
      if (target) await openTicket(target)
      else {
        selected.value = null
        comments.value = []
        commentNextCursor.value = null
      }
    }
  } catch (exception) {
    error.value = errorMessage(exception, 'Support tickets could not be loaded.')
  } finally {
    if (append) loadingMoreTickets.value = false
    else loading.value = false
  }
}

async function openTicket(ticket, { append = false } = {}) {
  if (append && !commentNextCursor.value) return
  const ticketId = ticket.id
  const requestVersion = ++ticketRequestVersion
  if (append) loadingMoreComments.value = true
  else loadingTicket.value = true
  error.value = ''

  try {
    const response = await getSupportTicket(ticketId, append ? commentNextCursor.value : null)
    if (requestVersion !== ticketRequestVersion) return

    selected.value = response.data
    comments.value = append
      ? mergeById([...comments.value, ...(response.comments || [])]).sort((left, right) => left.id - right.id)
      : (response.comments || [])
    commentNextCursor.value = response.comments_next_cursor || null
  } catch (exception) {
    error.value = errorMessage(exception, 'This ticket could not be opened.')
  } finally {
    if (append) loadingMoreComments.value = false
    else loadingTicket.value = false
  }
}

async function loadMoreTickets() {
  await loadTickets({ selectFirst: false, append: true })
}

async function loadMoreCommentsPage() {
  if (selected.value) await openTicket(selected.value, { append: true })
}

async function createTicket() {
  if (!form.value.subject.trim() || !form.value.body.trim() || creatingTicket.value) return
  creatingTicket.value = true
  error.value = ''
  try {
    const ticket = await createSupportTicket(form.value)
    creating.value = false
    form.value = { category: 'booking', subject: '', body: '' }
    await loadTickets({ selectFirst: false })
    await openTicket(ticket)
  } catch (exception) {
    error.value = errorMessage(exception, 'The ticket could not be created. Check the details and retry.')
  } finally {
    creatingTicket.value = false
  }
}

async function sendReply() {
  const body = reply.value.trim()
  if (!body || !selected.value || replying.value) return
  replying.value = true
  error.value = ''
  try {
    const comment = await replySupportTicket(selected.value.id, { body, internal: isStaff.value && internal.value })
    comments.value = mergeById([...comments.value, comment]).sort((left, right) => left.id - right.id)
    reply.value = ''
    internal.value = false
    if (!comment.internal) selected.value.status = isStaff.value ? 'pending_customer' : 'pending_staff'
    await loadTickets({ selectFirst: false })
  } catch (exception) {
    error.value = errorMessage(exception, 'The reply could not be sent.')
  } finally {
    replying.value = false
  }
}

async function update(field, value) {
  if (!selected.value || updating.value) return
  updating.value = true
  error.value = ''
  try {
    selected.value = await updateSupportTicket(selected.value.id, { [field]: value })
    await loadTickets({ selectFirst: false })
  } catch (exception) {
    error.value = errorMessage(exception, 'The ticket update was rejected.')
  } finally {
    updating.value = false
  }
}

onMounted(() => loadTickets())
</script>

<template>
  <section class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-h3 font-semibold text-ink-900">Support center</h2>
        <p class="mt-1 text-sm text-ink-500">Booking, payment, account, and safety assistance.</p>
      </div>
      <button v-if="!isStaff" type="button" class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-900" @click="creating = !creating">{{ creating ? 'Cancel' : 'New ticket' }}</button>
    </div>

    <form v-if="creating" class="grid gap-3 rounded-md border border-line-200 bg-surface-100 p-5 sm:grid-cols-2" @submit.prevent="createTicket">
      <label class="text-sm font-medium text-ink-700">Category
        <select v-model="form.category" class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2.5 font-normal capitalize"><option v-for="category in categories" :key="category" :value="category">{{ label(category) }}</option></select>
      </label>
      <label class="text-sm font-medium text-ink-700">Subject
        <input v-model="form.subject" maxlength="180" required class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2.5 font-normal" placeholder="How can we help?">
      </label>
      <label class="text-sm font-medium text-ink-700 sm:col-span-2">Details
        <textarea v-model="form.body" maxlength="10000" rows="4" required class="mt-1 block w-full rounded-sm border border-line-200 px-3 py-2.5 font-normal" placeholder="Include the relevant booking reference and what happened." />
      </label>
      <button class="w-fit rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50" :disabled="creatingTicket">{{ creatingTicket ? 'Submitting…' : 'Submit ticket' }}</button>
    </form>

    <p v-if="error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm font-medium text-danger" role="alert">{{ error }}</p>

    <div class="overflow-hidden rounded-md border border-line-200 bg-surface-100">
      <div v-if="isStaff" class="flex gap-3 border-b border-line-200 p-3">
        <select v-model="filters.status" class="rounded-sm border border-line-200 px-3 py-2 text-sm capitalize" @change="loadTickets()"><option value="">All statuses</option><option v-for="status in statuses" :key="status" :value="status">{{ label(status) }}</option></select>
        <select v-model="filters.priority" class="rounded-sm border border-line-200 px-3 py-2 text-sm capitalize" @change="loadTickets()"><option value="">All priorities</option><option v-for="priority in priorities" :key="priority" :value="priority">{{ priority }}</option></select>
      </div>
      <div class="grid min-h-[34rem] md:grid-cols-[20rem_1fr]">
        <aside class="border-b border-line-200 md:border-b-0 md:border-e">
          <p v-if="loading" class="p-5 text-sm text-ink-500">Loading tickets…</p>
          <p v-else-if="!tickets.length" class="p-5 text-sm text-ink-500">No support tickets yet.</p>
          <button v-for="ticket in tickets" :key="ticket.id" type="button" class="block w-full border-b border-line-200 p-4 text-start hover:bg-primary-050" :class="selected?.id === ticket.id ? 'bg-primary-050' : ''" @click="openTicket(ticket)">
            <span class="flex justify-between gap-2"><strong class="truncate text-sm text-ink-900">{{ ticket.subject }}</strong><span class="text-[10px] font-bold uppercase text-primary-700">{{ ticket.priority }}</span></span>
            <span class="mt-1 block text-xs text-ink-500">{{ ticket.reference }} · {{ label(ticket.status) }}</span>
            <span v-if="isStaff" class="mt-1 block truncate text-xs text-ink-500">{{ ticket.requester?.name }}</span>
          </button>
          <button v-if="ticketNextPage" type="button" class="block w-full border-b border-line-200 px-4 py-3 text-sm font-semibold text-primary-700 disabled:opacity-50" :disabled="loadingMoreTickets" @click="loadMoreTickets">
            {{ loadingMoreTickets ? 'Loading…' : 'Load more tickets' }}
          </button>
        </aside>

        <article v-if="selected" class="flex min-w-0 flex-col">
          <header class="border-b border-line-200 p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div><h3 class="font-semibold text-ink-900">{{ selected.subject }}</h3><p class="mt-1 text-xs text-ink-500">{{ selected.reference }} · {{ label(selected.category) }}<span v-if="selected.booking"> · {{ selected.booking.reference }}</span></p></div>
              <div v-if="isStaff" class="flex gap-2">
                <select :value="selected.priority" class="rounded-sm border border-line-200 px-2 py-1.5 text-xs capitalize disabled:opacity-50" :disabled="updating" @change="update('priority', $event.target.value)"><option v-for="priority in priorities" :key="priority">{{ priority }}</option></select>
                <select :value="selected.status" class="rounded-sm border border-line-200 px-2 py-1.5 text-xs capitalize disabled:opacity-50" :disabled="updating" @change="update('status', $event.target.value)"><option v-for="status in statuses" :key="status" :value="status">{{ label(status) }}</option></select>
              </div>
              <span v-else class="rounded-pill bg-primary-100 px-3 py-1 text-xs font-semibold capitalize text-primary-700">{{ label(selected.status) }}</span>
            </div>
          </header>
          <div class="flex-1 space-y-4 overflow-y-auto bg-surface-50 p-5">
            <p v-if="loadingTicket" class="py-6 text-center text-sm text-ink-500">Loading ticket…</p>
            <div v-for="comment in comments" :key="comment.id" class="rounded-md border p-4" :class="comment.internal ? 'border-dashed border-warning bg-warning/10' : 'border-line-200 bg-surface-100'">
              <div class="flex justify-between gap-3 text-xs"><strong class="text-ink-700">{{ comment.author?.name }}</strong><span class="text-ink-500">{{ date(comment.created_at) }}</span></div>
              <p v-if="comment.internal" class="mt-1 text-[10px] font-bold uppercase text-warning">Internal note</p>
              <p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-ink-700">{{ comment.body }}</p>
            </div>
            <button v-if="commentNextCursor" type="button" class="mx-auto block rounded-sm border border-line-200 bg-surface-100 px-4 py-2 text-xs font-semibold text-primary-700 disabled:opacity-50" :disabled="loadingMoreComments" @click="loadMoreCommentsPage">
              {{ loadingMoreComments ? 'Loading…' : 'Load more replies' }}
            </button>
          </div>
          <form v-if="selected.status !== 'closed'" class="border-t border-line-200 p-4" @submit.prevent="sendReply">
            <textarea v-model="reply" rows="3" maxlength="10000" class="block w-full rounded-sm border border-line-200 px-3 py-2.5 text-sm" placeholder="Write a reply…" />
            <div class="mt-3 flex items-center justify-between gap-3">
              <label v-if="isStaff" class="flex items-center gap-2 text-xs font-medium text-ink-500"><input v-model="internal" type="checkbox"> Internal note</label><span v-else />
              <button class="rounded-sm bg-primary-700 px-5 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="!reply.trim() || replying">{{ replying ? 'Sending…' : 'Send reply' }}</button>
            </div>
          </form>
        </article>
        <div v-else class="grid place-items-center p-8 text-sm text-ink-500">Select a ticket to view its conversation.</div>
      </div>
    </div>
  </section>
</template>
