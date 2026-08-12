<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { getConversations, getConversationMessages, markConversationRead, sendConversationMessage } from '@/services/data'

const route = useRoute()
const auth = useAuthStore()
const conversations = ref([])
const selectedId = ref(null)
const messages = ref([])
const draft = ref('')
const loading = ref(true)
const sending = ref(false)
const error = ref('')
const messageList = ref(null)
let poller

const selected = computed(() => conversations.value.find((item) => item.id === selectedId.value))

function conversationName(item) {
  return item.other_participant?.name || item.participants?.find((person) => person.id !== auth.user?.id)?.name || 'Booking conversation'
}

function preview(item) {
  const body = item.latest_message?.body || 'No messages yet'
  return body.length > 58 ? `${body.slice(0, 58)}…` : body
}

function timestamp(value) {
  if (!value) return ''
  return new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(value))
}

async function loadConversations(keepSelection = true) {
  try {
    const response = await getConversations()
    conversations.value = response.data || []
    const requested = Number(route.query.conversation)
    if (!keepSelection || !selectedId.value) {
      selectedId.value = conversations.value.some((item) => item.id === requested) ? requested : conversations.value[0]?.id || null
    }
  } catch {
    error.value = 'Messages could not be loaded. Please try again.'
  } finally {
    loading.value = false
  }
}

async function loadMessages() {
  if (!selectedId.value) return
  try {
    const response = await getConversationMessages(selectedId.value)
    messages.value = [...(response.data || [])].reverse()
    const lastSequence = messages.value.at(-1)?.sequence || 0
    if (lastSequence) {
      await markConversationRead(selectedId.value, lastSequence)
      const item = conversations.value.find((conversation) => conversation.id === selectedId.value)
      if (item) item.unread_count = 0
    }
    await nextTick()
    if (messageList.value) messageList.value.scrollTop = messageList.value.scrollHeight
  } catch {
    error.value = 'This conversation could not be opened.'
  }
}

async function selectConversation(id) {
  selectedId.value = id
  error.value = ''
  await loadMessages()
}

async function send() {
  const body = draft.value.trim()
  if (!body || !selectedId.value || sending.value) return
  sending.value = true
  draft.value = ''
  try {
    const message = await sendConversationMessage(selectedId.value, {
      client_id: globalThis.crypto?.randomUUID?.() || `00000000-0000-4000-8000-${String(Date.now()).slice(-12)}`,
      body,
    })
    if (!messages.value.some((item) => item.id === message.id)) messages.value.push(message)
    await loadConversations(true)
    await nextTick()
    if (messageList.value) messageList.value.scrollTop = messageList.value.scrollHeight
  } catch {
    draft.value = body
    error.value = 'Your message was not sent. Please retry.'
  } finally {
    sending.value = false
  }
}

onMounted(async () => {
  await loadConversations(false)
  await loadMessages()
  poller = window.setInterval(async () => {
    await loadConversations(true)
    await loadMessages()
  }, 10000)
})
onBeforeUnmount(() => window.clearInterval(poller))
</script>

<template>
  <section class="overflow-hidden rounded-md border border-line-200 bg-surface-100">
    <div class="grid min-h-[34rem] md:grid-cols-[19rem_1fr]">
      <aside class="border-b border-line-200 md:border-b-0 md:border-e">
        <header class="border-b border-line-200 px-4 py-3">
          <h2 class="text-h4 font-semibold text-ink-900">Messages</h2>
          <p class="mt-0.5 text-xs text-ink-500">Protected booking conversations</p>
        </header>
        <p v-if="loading" class="p-5 text-sm text-ink-500">Loading conversations…</p>
        <p v-else-if="!conversations.length" class="p-5 text-sm leading-6 text-ink-500">Your conversations will appear after a protected booking is confirmed.</p>
        <button v-for="item in conversations" :key="item.id" type="button" class="block w-full border-b border-line-200 p-4 text-start hover:bg-primary-050" :class="selectedId === item.id ? 'bg-primary-050' : ''" @click="selectConversation(item.id)">
          <span class="flex items-start justify-between gap-3">
            <strong class="truncate text-sm text-ink-900">{{ conversationName(item) }}</strong>
            <span v-if="item.unread_count" class="grid min-w-5 place-items-center rounded-pill bg-primary-700 px-1.5 text-[11px] font-bold text-white">{{ item.unread_count }}</span>
          </span>
          <span class="mt-1 block truncate text-xs text-ink-500">{{ item.booking?.reference }} · {{ preview(item) }}</span>
        </button>
      </aside>

      <div v-if="selected" class="flex min-h-[34rem] min-w-0 flex-col">
        <header class="border-b border-line-200 px-5 py-3">
          <h3 class="font-semibold text-ink-900">{{ conversationName(selected) }}</h3>
          <p class="text-xs text-ink-500">{{ selected.booking?.reference }} · {{ selected.booking?.status }}</p>
        </header>
        <div ref="messageList" class="flex-1 space-y-3 overflow-y-auto bg-surface-50 p-5">
          <div v-for="message in messages" :key="message.id" class="flex" :class="message.sender_id === auth.user?.id ? 'justify-end' : 'justify-start'">
            <div class="max-w-[80%] rounded-md px-4 py-2.5" :class="message.sender_id === auth.user?.id ? 'bg-primary-700 text-white' : 'border border-line-200 bg-surface-100 text-ink-900'">
              <p class="whitespace-pre-wrap text-sm leading-6">{{ message.body }}</p>
              <p class="mt-1 text-[10px] opacity-70">{{ timestamp(message.created_at) }}</p>
            </div>
          </div>
        </div>
        <p v-if="error" class="bg-danger/10 px-5 py-2 text-xs font-medium text-danger">{{ error }}</p>
        <form class="flex gap-3 border-t border-line-200 p-4" @submit.prevent="send">
          <textarea v-model="draft" rows="1" maxlength="4000" class="min-h-11 flex-1 resize-none rounded-sm border border-line-200 bg-surface-100 px-3 py-2.5 text-sm outline-none focus:border-primary-500" placeholder="Write a message…" @keydown.enter.exact.prevent="send" />
          <button type="submit" class="rounded-sm bg-primary-700 px-5 text-sm font-semibold text-white hover:bg-primary-900 disabled:opacity-50" :disabled="!draft.trim() || sending">{{ sending ? 'Sending…' : 'Send' }}</button>
        </form>
      </div>
      <div v-else class="grid min-h-[22rem] place-items-center p-8 text-center text-sm text-ink-500">Select a conversation to start messaging.</div>
    </div>
  </section>
</template>
