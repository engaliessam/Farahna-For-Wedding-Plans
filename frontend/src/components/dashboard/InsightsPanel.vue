<script setup>
import { computed, onMounted, ref } from 'vue'
import { getVendorInsights } from '@/services/ai'

/** Vendor demand and pricing insights (AI_FEATURES.md #7). */
const data = ref(null)
const loading = ref(true)
const error = ref('')
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const fmt = (n) => (n === null || n === undefined ? '—' : Number(n).toLocaleString())

onMounted(async () => {
  try {
    data.value = await getVendorInsights()
  } catch (exception) {
    error.value = exception.response?.status === 429 ? 'Too many refreshes. Try again in a minute.' : (exception.response?.data?.message || 'Insights are unavailable right now.')
  } finally {
    loading.value = false
  }
})

const maxWeek = computed(() => Math.max(1, ...(data.value?.views || []).map((w) => w.count), ...(data.value?.inquiries || []).map((w) => w.count)))
const peaks = computed(() => (data.value?.peak_months?.length ? data.value.peak_months : data.value?.market_peak_months) || [])
const peakSource = computed(() => (data.value?.peak_months?.length ? 'your inquiries' : 'all inquiries in your category'))
const weekLabel = (iso) => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short' }).format(new Date(iso))
</script>

<template>
  <section class="space-y-5">
    <div><h2 class="text-h3 font-semibold text-ink-900">Insights</h2><p class="mt-1 text-sm text-ink-500">Demand and price position for the last 12 weeks, compared with your category in your city.</p></div>
    <p v-if="loading" class="rounded-md border border-line-200 bg-surface-100 p-8 text-center text-sm text-ink-500">Loading insights…</p>
    <p v-else-if="error" class="rounded-sm bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ error }}</p>
    <template v-else-if="data">
      <div class="rounded-md border border-primary-100 bg-primary-050 p-5">
        <h3 class="font-semibold text-ink-900">{{ data.ai ? '✦ ' : '' }}Top 3 actions</h3>
        <ol class="mt-3 list-decimal space-y-2 ps-5 text-[14px] text-ink-900">
          <li v-for="(tip, i) in data.tips" :key="i">{{ tip.en }}<span class="mt-0.5 block text-[13px] text-ink-500" dir="rtl">{{ tip.ar }}</span></li>
        </ol>
      </div>

      <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">Views (90d)</p><p class="mt-1 text-h3 font-semibold text-ink-900">{{ fmt(data.metrics.views_90d) }}</p></div>
        <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">Inquiries (90d)</p><p class="mt-1 text-h3 font-semibold text-ink-900">{{ fmt(data.metrics.inquiries_90d) }}</p><p class="text-[12px] text-ink-400">{{ data.metrics.view_to_inquiry_pct ?? '—' }}% of views</p></div>
        <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">Win rate</p><p class="mt-1 text-h3 font-semibold text-ink-900">{{ data.metrics.win_rate_pct ?? '—' }}%</p></div>
        <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">Replied to</p><p class="mt-1 text-h3 font-semibold text-ink-900">{{ data.metrics.response_rate_pct ?? '—' }}%</p></div>
      </div>

      <div class="rounded-md border border-line-200 bg-surface-100 p-5">
        <div class="flex items-center justify-between"><h3 class="font-semibold text-ink-900">Weekly demand</h3>
          <span class="flex gap-3 text-[12px] text-ink-500"><span><span class="me-1 inline-block h-2 w-2 rounded-full bg-primary-100"></span>Views</span><span><span class="me-1 inline-block h-2 w-2 rounded-full bg-primary-700"></span>Inquiries</span></span></div>
        <div class="mt-4 flex h-40 items-end gap-1.5" role="img" :aria-label="`Weekly views and inquiries for the last ${data.views.length} weeks`">
          <div v-for="(w, i) in data.views" :key="w.week" class="flex h-full flex-1 flex-col items-center justify-end" :title="`${weekLabel(w.week)}: ${w.count} views, ${data.inquiries[i]?.count || 0} inquiries`">
            <div class="flex w-full flex-1 items-end gap-0.5">
              <div class="flex-1 rounded-t-sm bg-primary-100" :style="{ height: (w.count / maxWeek * 100) + '%' }" />
              <div class="flex-1 rounded-t-sm bg-primary-700" :style="{ height: ((data.inquiries[i]?.count || 0) / maxWeek * 100) + '%' }" />
            </div>
            <span v-if="i % 3 === 0" class="mt-1 text-[10px] text-ink-400">{{ weekLabel(w.week) }}</span>
          </div>
        </div>
      </div>

      <div class="grid gap-4 md:grid-cols-2">
        <div class="rounded-md border border-line-200 bg-surface-100 p-5">
          <h3 class="font-semibold text-ink-900">Your price vs peers</h3>
          <template v-if="data.price_position.my_price_from !== null && data.price_position.peer_count > 1">
            <p class="mt-2 text-[14px] text-ink-700">Starting at <strong>EGP {{ fmt(data.price_position.my_price_from) }}</strong>, you are above <strong>{{ data.price_position.percentile }}%</strong> of {{ data.price_position.peer_count }} listings in your category.</p>
            <div class="relative mt-4 h-2 rounded-pill bg-surface-50">
              <span class="absolute top-1/2 h-4 w-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-primary-700 shadow" :style="{ left: data.price_position.percentile + '%' }" />
            </div>
            <div class="mt-2 flex justify-between text-[12px] text-ink-400"><span>EGP {{ fmt(data.price_position.peer_min) }}</span><span>median EGP {{ fmt(data.price_position.peer_median) }}</span><span>EGP {{ fmt(data.price_position.peer_max) }}</span></div>
          </template>
          <p v-else class="mt-2 text-[14px] text-ink-500">Add a starting price and we will compare it as more peers join.</p>
        </div>
        <div class="rounded-md border border-line-200 bg-surface-100 p-5">
          <h3 class="font-semibold text-ink-900">Busiest wedding months</h3>
          <p class="mt-1 text-[12px] text-ink-400">Based on {{ peakSource }}.</p>
          <ul v-if="peaks.length" class="mt-3 space-y-1 text-[14px] text-ink-700"><li v-for="p in peaks" :key="p.month">{{ MONTHS[p.month - 1] }} · {{ p.count }} inquiries</li></ul>
          <p v-else class="mt-3 text-[14px] text-ink-500">Not enough inquiries yet.</p>
        </div>
      </div>
    </template>
  </section>
</template>
