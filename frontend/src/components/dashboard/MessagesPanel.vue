<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useL } from '@/i18n'
import { statusLabel } from '@/lib/labels'
import { getConversations, getConversationMessages, markConversationRead, sendConversationMessage } from '@/services/data'

const route = useRoute()
const auth = useAuthStore()
const L = useL()
const isAr = () => L(false, true)
const conversations = ref([])
const selectedId = ref(null)
const messages = ref([])
const draft = ref('')
const loading = ref(true)
const loadingMessages = ref(false)
const loadingMoreConversations = ref(false)
const loadingOlderMessages = ref(false)
const sending = ref(false)
const error = ref('')
const messageList = ref(null)
const conversationNextCursor = ref(null)
const messageNextCursor = ref(null)
const readCursors = new Map()
let activeMessageConversation = null
let loadedMoreConversations = false
let loadedOlderMessages = false
let messageRequestVersion = 0
let retryPayload = null
let pollTimer
let pollInFlight = false
let stopped = false

const selected = computed(() => conversations.value.find((item) => item.id === selectedId.value))

function conversationName(item) {
  return item.other_participant?.name || item.participants?.find((person) => person.id !== auth.user?.id)?.name || L('Booking conversation', 'محادثة الحجز')
}

function preview(item) {
  const body = item.latest_message?.body || L('No messages yet', 'لسه مفيش رسايل')
  return body.length > 58 ? `${body.slice(0, 58)}…` : body
}

function timestamp(value) {
  if (!value) return ''
  return new Intl.DateTimeFormat(isAr() ? 'ar-EG' : 'en-GB', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(value))
}

function errorMessage(exception, fallback) {
  const validation = Object.values(exception.response?.data?.errors || {}).flat().find(Boolean)
  if (validation) return validation
  if (exception.response?.status === 429) return L('Too many requests. Please wait a moment and try again.', 'طلبات كتير. استني لحظة وجرّبي تاني.')
  if (!exception.response) return L('Farahna could not be reached. Check your connection and try again.', 'مقدرناش نوصل لفرحنا. اتأكدي من النت وجرّبي تاني.')
  return exception.response?.data?.message || fallback
}

function mergeById(items) {
  return [...new Map(items.map((item) => [item.id, item])).values()]
}

function mergeMessages(items) {
  return mergeById(items).sort((left, right) => left.sequence - right.sequence)
}

async function loadConversations({ keepSelection = true, append = false, silent = false } = {}) {
  if (append && !conversationNextCursor.value) return
  if (append) loadingMoreConversations.value = true
  else if (!silent) loading.value = true

  try {
    const response = await getConversations(append ? conversationNextCursor.value : null)
    const incoming = response.data || []
    const incomingIds = new Set(incoming.map((item) => item.id))
    conversations.value = append
      ? mergeById([...conversations.value, ...incoming])
      : (keepSelection
          ? [...incoming, ...conversations.value.filter((item) => !incomingIds.has(item.id))]
          : incoming)
    if (append) {
      loadedMoreConversations = true
      conversationNextCursor.value = response.next_cursor || null
    } else if (!loadedMoreConversations || !keepSelection) {
      loadedMoreConversations = false
      conversationNextCursor.value = response.next_cursor || null
    }
    const requested = Number(route.query.conversation)
    if (!keepSelection || !selectedId.value) {
      selectedId.value = conversations.value.some((item) => item.id === requested) ? requested : conversations.value[0]?.id || null
    }
    if (!silent) error.value = ''
  } catch (exception) {
    if (!silent || !conversations.value.length) error.value = errorMessage(exception, L('Messages could not be loaded. Please try again.', 'مقدرناش نحمّل الرسايل. جرّبي تاني.'))
  } finally {
    if (append) loadingMoreConversations.value = false
    else if (!silent) loading.value = false
  }
}

async function advanceReadCursor(conversationId) {
  const incomingSequence = messages.value.reduce(
    (sequence, message) => message.sender_id === auth.user?.id ? sequence : Math.max(sequence, message.sequence),
    0,
  )
  const item = conversations.value.find((conversation) => conversation.id === conversationId)
  const knownCursor = readCursors.get(conversationId)

  if (
    knownCursor === undefined
    && item?.unread_count === 0
    && incomingSequence <= item.last_sequence
  ) {
    readCursors.set(conversationId, incomingSequence)
    return
  }
  if (!incomingSequence || incomingSequence <= (knownCursor || 0)) return

  await markConversationRead(conversationId, incomingSequence)
  readCursors.set(conversationId, incomingSequence)
  if (item) item.unread_count = 0
}

async function loadMessages({ older = false, silent = false } = {}) {
  const conversationId = selectedId.value
  if (!conversationId || (older && !messageNextCursor.value)) return
  const requestVersion = ++messageRequestVersion
  const previousHeight = messageList.value?.scrollHeight || 0
  const wasNearBottom = !messageList.value
    || messageList.value.scrollHeight - messageList.value.scrollTop - messageList.value.clientHeight < 80

  if (older) loadingOlderMessages.value = true
  else if (!silent) loadingMessages.value = true

  try {
    const response = await getConversationMessages(conversationId, older ? messageNextCursor.value : null)
    if (requestVersion !== messageRequestVersion || conversationId !== selectedId.value) return

    const ascending = [...(response.data || [])].reverse()
    if (older) {
      messages.value = mergeMessages([...ascending, ...messages.value])
      messageNextCursor.value = response.next_cursor || null
      loadedOlderMessages = true
    } else if (activeMessageConversation === conversationId) {
      messages.value = mergeMessages([...messages.value, ...ascending])
      if (!loadedOlderMessages) messageNextCursor.value = response.next_cursor || null
    } else {
      messages.value = ascending
      activeMessageConversation = conversationId
      loadedOlderMessages = false
      messageNextCursor.value = response.next_cursor || null
    }

    let readError = ''
    try {
      await advanceReadCursor(conversationId)
    } catch (exception) {
      readError = errorMessage(exception, L('Messages loaded, but their read status could not be updated.', 'الرسايل اتحمّلت بس مقدرناش نعلّمها كمقروءة.'))
    }
    await nextTick()
    if (messageList.value && older) messageList.value.scrollTop = messageList.value.scrollHeight - previousHeight
    else if (messageList.value && (wasNearBottom || activeMessageConversation !== conversationId)) messageList.value.scrollTop = messageList.value.scrollHeight
    if (!silent) error.value = readError
  } catch (exception) {
    if (!silent) error.value = errorMessage(exception, L('This conversation could not be opened.', 'مقدرناش نفتح المحادثة دي.'))
  } finally {
    if (older) loadingOlderMessages.value = false
    else if (!silent) loadingMessages.value = false
  }
}

async function selectConversation(id) {
  if (id === selectedId.value && activeMessageConversation === id) return
  selectedId.value = id
  messages.value = []
  messageNextCursor.value = null
  activeMessageConversation = null
  loadedOlderMessages = false
  messageRequestVersion++
  error.value = ''
  await loadMessages()
}

async function loadMoreConversations() {
  await loadConversations({ append: true })
}

async function loadOlderMessages() {
  await loadMessages({ older: true })
}

async function send() {
  const body = draft.value.trim()
  if (!body || !selectedId.value || sending.value) return
  sending.value = true
  draft.value = ''
  const conversationId = selectedId.value
  const payload = retryPayload?.conversation_id === conversationId && retryPayload.body === body
    ? { client_id: retryPayload.client_id, body: retryPayload.body }
    : {
        client_id: globalThis.crypto?.randomUUID?.() || `00000000-0000-4000-8000-${String(Date.now()).slice(-12)}`,
        body,
      }
  try {
    const message = await sendConversationMessage(conversationId, payload)
    messages.value = mergeMessages([...messages.value, message])
    retryPayload = null
    await loadConversations({ keepSelection: true, silent: true })
    await nextTick()
    if (messageList.value) messageList.value.scrollTop = messageList.value.scrollHeight
    error.value = ''
  } catch (exception) {
    retryPayload = { conversation_id: conversationId, ...payload }
    draft.value = body
    error.value = errorMessage(exception, L('Your message was not sent. Please retry.', 'الرسالة متبعتتش. جرّبي تاني.'))
  } finally {
    sending.value = false
  }
}

function schedulePoll() {
  if (!stopped) pollTimer = window.setTimeout(poll, 10000)
}

async function poll() {
  if (stopped) return
  if (
    document.visibilityState === 'hidden'
    || pollInFlight
    || loading.value
    || loadingMoreConversations.value
    || loadingMessages.value
    || loadingOlderMessages.value
    || sending.value
  ) {
    schedulePoll()
    return
  }

  pollInFlight = true
  try {
    await loadConversations({ keepSelection: true, silent: true })
    await loadMessages({ silent: true })
  } finally {
    pollInFlight = false
    schedulePoll()
  }
}

onMounted(async () => {
  await loadConversations({ keepSelection: false })
  await loadMessages()
  schedulePoll()
})
onBeforeUnmount(() => {
  stopped = true
  window.clearTimeout(pollTimer)
  messageRequestVersion++
})
</script>

<template>
  <section class="overflow-hidden rounded-md border border-line-200 bg-surface-100">
    <p v-if="error" class="bg-danger/10 px-5 py-2 text-xs font-medium text-danger" role="alert">{{ error }}</p>
    <div class="grid min-h-[34rem] md:grid-cols-[19rem_1fr]">
      <aside class="border-b border-line-200 md:border-b-0 md:border-e">
        <header class="border-b border-line-200 px-4 py-3">
          <h2 class="text-h4 font-semibold text-ink-900">{{ L('Messages', 'الرسائل') }}</h2>
          <p class="mt-0.5 text-xs text-ink-500">{{ L('Conversations about your protected bookings', 'محادثات حجوزاتك المحمية') }}</p>
        </header>
        <p v-if="loading" class="p-5 text-sm text-ink-500">{{ L('Loading conversations…', 'بنحمّل المحادثات…') }}</p>
        <p v-else-if="!conversations.length" class="p-5 text-sm leading-6 text-ink-500">{{ L('Your conversations will appear after a protected booking is confirmed.', 'المحادثات بتظهر هنا بعد ما الحجز المحمي يتأكد.') }}</p>
        <button v-for="item in conversations" :key="item.id" type="button" class="block w-full border-b border-line-200 p-4 text-start hover:bg-primary-050" :class="selectedId === item.id ? 'bg-primary-050' : ''" @click="selectConversation(item.id)">
          <span class="flex items-start justify-between gap-3">
            <strong class="truncate text-sm text-ink-900">{{ conversationName(item) }}</strong>
            <span v-if="item.unread_count" class="grid min-w-5 place-items-center rounded-pill bg-primary-700 px-1.5 text-[11px] font-bold text-white">{{ item.unread_count }}</span>
          </span>
          <span class="mt-1 block truncate text-xs text-ink-500">{{ item.booking?.reference }} · {{ preview(item) }}</span>
        </button>
        <button v-if="conversationNextCursor" type="button" class="block w-full border-b border-line-200 px-4 py-3 text-sm font-semibold text-primary-700 disabled:opacity-50" :disabled="loadingMoreConversations" @click="loadMoreConversations">
          {{ loadingMoreConversations ? L('Loading…', 'بنحمّل…') : L('Load more conversations', 'محادثات أكتر') }}
        </button>
      </aside>

      <div v-if="selected" class="flex min-h-[34rem] min-w-0 flex-col">
        <header class="border-b border-line-200 px-5 py-3">
          <h3 class="font-semibold text-ink-900">{{ conversationName(selected) }}</h3>
          <p class="text-xs text-ink-500"><span dir="ltr">{{ selected.booking?.reference }}</span> · {{ statusLabel(selected.booking?.status, L('en', 'ar')) }}</p>
        </header>
        <div ref="messageList" class="flex-1 space-y-3 overflow-y-auto bg-surface-50 p-5">
          <button v-if="messageNextCursor" type="button" class="mx-auto block rounded-sm border border-line-200 bg-surface-100 px-4 py-2 text-xs font-semibold text-primary-700 disabled:opacity-50" :disabled="loadingOlderMessages" @click="loadOlderMessages">
            {{ loadingOlderMessages ? L('Loading…', 'بنحمّل…') : L('Load earlier messages', 'رسايل أقدم') }}
          </button>
          <p v-if="loadingMessages" class="py-6 text-center text-sm text-ink-500">{{ L('Loading messages…', 'بنحمّل الرسايل…') }}</p>
          <div v-for="message in messages" :key="message.id" class="flex" :class="message.sender_id === auth.user?.id ? 'justify-end' : 'justify-start'">
            <div class="max-w-[80%] rounded-md px-4 py-2.5" :class="message.sender_id === auth.user?.id ? 'bg-primary-700 text-white' : 'border border-line-200 bg-surface-100 text-ink-900'">
              <p class="whitespace-pre-wrap text-sm leading-6">{{ message.body }}</p>
              <p class="mt-1 text-[10px] opacity-70">{{ timestamp(message.created_at) }}</p>
            </div>
          </div>
        </div>
        <form class="flex gap-3 border-t border-line-200 p-4" @submit.prevent="send">
          <textarea v-model="draft" rows="1" maxlength="4000" class="min-h-11 flex-1 resize-none rounded-sm border border-line-200 bg-surface-100 px-3 py-2.5 text-sm outline-none focus:border-primary-500" :placeholder="L('Write a message…', 'اكتبي رسالة…')" @keydown.enter.exact.prevent="send" />
          <button type="submit" class="rounded-sm bg-primary-700 px-5 text-sm font-semibold text-white hover:bg-primary-900 disabled:opacity-50" :disabled="!draft.trim() || sending">{{ sending ? L('Sending…', 'بنبعت…') : L('Send', 'ابعتي') }}</button>
        </form>
      </div>
      <div v-else class="grid min-h-[22rem] place-items-center p-8 text-center text-sm text-ink-500">{{ L('Select a conversation to start messaging.', 'اختاري محادثة علشان تبدئي.') }}</div>
    </div>
  </section>
</template>
