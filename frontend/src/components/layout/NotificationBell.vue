<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/services/api'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const auth = useAuthStore()
const open = ref(false)
const loading = ref(false)
const items = ref([])
const unread = ref(0)
let poller

async function refresh(countOnly = false) {
  try {
    if (countOnly) {
      const response = await api.get('/notifications/unread-count')
      unread.value = response.data.data.count
      return
    }
    loading.value = true
    const response = await api.get('/notifications', { params: { per_page: 8 } })
    items.value = response.data.data.data
    unread.value = response.data.unread_count
  } catch {
    // Authentication can still be restoring during initial navigation.
  } finally {
    loading.value = false
  }
}

async function toggle() {
  open.value = !open.value
  if (open.value) await refresh()
}

async function select(item) {
  if (!item.read_at) {
    await api.patch(`/notifications/${item.id}/read`)
    item.read_at = new Date().toISOString()
    unread.value = Math.max(0, unread.value - 1)
  }
  open.value = false
  if (item.data.action_url?.startsWith('/')) {
    const target = router.resolve(item.data.action_url).matched.length ? item.data.action_url : auth.homeRoute
    router.push(target)
  }
}

async function readAll() {
  await api.patch('/notifications/read-all')
  items.value = items.value.map((item) => ({ ...item, read_at: item.read_at || new Date().toISOString() }))
  unread.value = 0
}

onMounted(() => {
  refresh(true)
  poller = window.setInterval(() => refresh(true), 60000)
})
onBeforeUnmount(() => window.clearInterval(poller))
</script>

<template>
  <div class="relative">
    <button type="button" class="relative grid h-9 w-9 place-items-center rounded-pill border border-line-200 bg-surface-100 text-ink-600 hover:border-primary-500 hover:text-primary-700"
      aria-label="Notifications" :aria-expanded="open" @click="toggle">
      <SvgIcon name="bell" :size="18" />
      <span v-if="unread" class="absolute -end-1 -top-1 grid min-h-4 min-w-4 place-items-center rounded-pill bg-danger px-1 text-[10px] font-bold leading-4 text-white">
        {{ unread > 99 ? '99+' : unread }}
      </span>
    </button>

    <section v-if="open" class="absolute end-0 top-11 z-50 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-md border border-line-200 bg-surface-100 shadow-3">
      <header class="flex items-center justify-between border-b border-line-200 px-4 py-3">
        <h2 class="font-semibold text-ink-900">Notifications</h2>
        <button v-if="unread" type="button" class="text-xs font-semibold text-primary-700 hover:text-primary-900" @click="readAll">Mark all read</button>
      </header>
      <p v-if="loading" class="px-4 py-8 text-center text-sm text-ink-500">Loading…</p>
      <p v-else-if="!items.length" class="px-4 py-8 text-center text-sm text-ink-500">You are all caught up.</p>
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
      </div>
    </section>
  </div>
</template>
