<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useL } from '@/i18n'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import { useAuthStore } from '@/stores/auth'
import { getNotifications, getNotificationUnreadCount, markAllNotificationsRead, markNotificationRead } from '@/services/data'

const router = useRouter()
const L = useL()
const auth = useAuthStore()
const open = ref(false)
const loading = ref(false)
const items = ref([])
const unread = ref(0)
const error = ref('')
const loadingMore = ref(false)
const markingAll = ref(false)
const markingId = ref(null)
const nextPage = ref(null)
let pollTimer
let refreshPromise = null
let stopped = false

function errorMessage(exception, fallback) {
  if (exception.response?.status === 429) return L('Too many requests. Try again in a minute.', 'طلبات كتير. جرّبي تاني بعد دقيقة.')
  if (!exception.response) return L('Farahna could not be reached. Check your connection and try again.', 'مقدرناش نوصل لفرحنا. اتأكدي من النت وجرّبي تاني.')
  return exception.response?.data?.message || fallback
}

function mergeById(values) {
  return [...new Map(values.map((item) => [item.id, item])).values()]
}

async function refresh({ countOnly = false, append = false } = {}) {
  const previous = refreshPromise

  const operation = (async () => {
    try {
      if (previous) await previous
      if (!auth.isAuthenticated || stopped || (append && !nextPage.value)) return

      if (countOnly) {
        const count = await getNotificationUnreadCount()
        if (!stopped) {
          unread.value = count
          error.value = ''
        }
        return
      }

      if (append) loadingMore.value = true
      else loading.value = true
      const response = await getNotifications({ per_page: 8, page: append ? nextPage.value : 1 })
      if (stopped) return

      const paginator = response.data || {}
      items.value = append ? mergeById([...items.value, ...(paginator.data || [])]) : (paginator.data || [])
      nextPage.value = paginator.current_page < paginator.last_page ? paginator.current_page + 1 : null
      unread.value = response.unread_count || 0
      error.value = ''
    } catch (exception) {
      if (!stopped) error.value = errorMessage(exception, L('Notifications could not be loaded.', 'مقدرناش نحمّل الإشعارات.'))
    } finally {
      if (append) loadingMore.value = false
      else if (!countOnly) loading.value = false
    }
  })()

  refreshPromise = operation
  try {
    await operation
  } finally {
    if (refreshPromise === operation) refreshPromise = null
  }
}

async function toggle() {
  open.value = !open.value
  if (open.value) await refresh({ countOnly: false })
}

async function select(item) {
  if (markingId.value || markingAll.value) return
  if (!item.read_at && markingId.value !== item.id) {
    markingId.value = item.id
    try {
      const updated = await markNotificationRead(item.id)
      Object.assign(item, updated)
      unread.value = Math.max(0, unread.value - 1)
      error.value = ''
    } catch (exception) {
      error.value = errorMessage(exception, L('This notification could not be marked as read.', 'مقدرناش نعلّم الإشعار كمقروء.'))
      return
    } finally {
      markingId.value = null
    }
  }
  open.value = false
  if (item.data.action_url?.startsWith('/')) {
    const target = router.resolve(item.data.action_url).matched.length ? item.data.action_url : auth.homeRoute
    router.push(target)
  }
}

async function readAll() {
  if (markingAll.value || markingId.value) return
  markingAll.value = true
  try {
    await markAllNotificationsRead()
    const readAt = new Date().toISOString()
    items.value = items.value.map((item) => ({ ...item, unread: false, read_at: item.read_at || readAt }))
    unread.value = 0
    error.value = ''
  } catch (exception) {
    error.value = errorMessage(exception, L('Notifications could not be marked as read.', 'مقدرناش نعلّم الإشعارات كمقروءة.'))
  } finally {
    markingAll.value = false
  }
}

function schedulePoll() {
  if (!stopped) pollTimer = window.setTimeout(poll, 60000)
}

async function poll() {
  if (stopped) return
  if (
    document.visibilityState !== 'hidden'
    && !refreshPromise
    && !markingId.value
    && !markingAll.value
  ) await refresh({ countOnly: !open.value })
  schedulePoll()
}

onMounted(() => {
  refresh({ countOnly: true }).finally(schedulePoll)
})
onBeforeUnmount(() => {
  stopped = true
  window.clearTimeout(pollTimer)
})
</script>

<template>
  <div class="relative">
    <button type="button" class="relative grid h-9 w-9 place-items-center rounded-pill border border-line-200 bg-surface-100 text-ink-600 hover:border-primary-500 hover:text-primary-700"
      :aria-label="L('Notifications', 'الإشعارات')" :aria-expanded="open" @click="toggle">
      <SvgIcon name="bell" :size="18" />
      <span v-if="unread" class="absolute -end-1 -top-1 grid min-h-4 min-w-4 place-items-center rounded-pill bg-danger px-1 text-[10px] font-bold leading-4 text-white">
        {{ unread > 99 ? '99+' : unread }}
      </span>
    </button>

    <section v-if="open" class="absolute end-0 top-11 z-50 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-md border border-line-200 bg-surface-100 shadow-3">
      <header class="flex items-center justify-between border-b border-line-200 px-4 py-3">
        <h2 class="font-semibold text-ink-900">{{ L('Notifications', 'الإشعارات') }}</h2>
        <button v-if="unread" type="button" class="text-xs font-semibold text-primary-700 hover:text-primary-900 disabled:opacity-50" :disabled="markingAll" @click="readAll">{{ markingAll ? L('Marking…', 'لحظة…') : L('Mark all read', 'علّمي الكل كمقروء') }}</button>
      </header>
      <p v-if="error" class="bg-danger/10 px-4 py-2 text-xs font-medium text-danger" role="alert">{{ error }}</p>
      <p v-if="loading" class="px-4 py-8 text-center text-sm text-ink-500">{{ L('Loading…', 'بنحمّل…') }}</p>
      <p v-else-if="!items.length" class="px-4 py-8 text-center text-sm text-ink-500">{{ L('You are all caught up.', 'مفيش إشعارات جديدة.') }}</p>
      <div v-else class="max-h-96 overflow-y-auto">
        <button v-for="item in items" :key="item.id" type="button" class="block w-full border-b border-line-200 px-4 py-3 text-start last:border-0 hover:bg-primary-050" :class="{ 'bg-primary-050/60': !item.read_at }" @click="select(item)">
          <span class="flex items-start gap-2">
            <span v-if="!item.read_at" class="mt-1.5 h-2 w-2 shrink-0 rounded-pill bg-primary-500" />
            <span :class="{ 'ms-4': item.read_at }">
              <strong class="block text-sm font-semibold text-ink-900">{{ item.data.title }}</strong>
              <span class="mt-0.5 block text-xs leading-5 text-ink-500">{{ item.data.body }}</span>
            </span>
          </span>
        </button>
        <button v-if="nextPage" type="button" class="block w-full px-4 py-3 text-center text-xs font-semibold text-primary-700 disabled:opacity-50" :disabled="loadingMore" @click="refresh({ append: true })">
          {{ loadingMore ? L('Loading…', 'بنحمّل…') : L('Load older notifications', 'إشعارات أقدم') }}
        </button>
      </div>
    </section>
  </div>
</template>
