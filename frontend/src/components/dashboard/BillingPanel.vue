<script setup>
import { onMounted, ref, watch } from 'vue'
import { changeVendorPlan, getMarketplacePlans } from '@/services/data'
import { toast } from '@/lib/toast'

const props = defineProps({ vendor: { type: Object, required: true } })
const plans = ref([])
const changing = ref(null)
const currentSubscription = ref(props.vendor.subscription)
const fmt = (n) => Number(n || 0).toLocaleString()

watch(() => props.vendor.subscription, (subscription) => {
  currentSubscription.value = subscription
})

onMounted(async () => {
  try { plans.value = await getMarketplacePlans() } catch { plans.value = [] }
})

const choose = async (code) => {
  changing.value = code
  try {
    const subscription = await changeVendorPlan(code)
    currentSubscription.value = {
      code: subscription.plan.code,
      name: subscription.plan.name,
      status: subscription.status,
      monthly_price: Number(subscription.price_snapshot),
      commission_rate: Number(subscription.commission_rate_snapshot),
      promotion_credits: subscription.promotion_credits_remaining,
    }
    toast(`${subscription.plan.name} plan activated`)
  } catch { toast('Could not change the plan') }
  finally { changing.value = null }
}
</script>

<template>
  <div class="space-y-6">
    <div class="rounded-md border border-line-200 bg-surface-100 p-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p class="text-[12px] font-semibold uppercase tracking-wide text-primary-700">Current plan</p>
          <h3 class="text-h3 font-semibold text-ink-900">{{ currentSubscription?.name || 'Starter' }}</h3>
        </div>
        <span class="rounded-pill bg-[color:var(--avail-available-bg)] px-3 py-1 text-[12px] font-semibold text-[color:var(--avail-available-fg)]">
          {{ currentSubscription?.commission_rate ?? 10 }}% per confirmed booking
        </span>
      </div>
      <p class="mt-3 text-[13px] text-ink-500">No charge for enquiries. Commission is frozen only after a protected payment succeeds.</p>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
      <article v-for="plan in plans" :key="plan.code" class="rounded-md border border-line-200 bg-surface-100 p-5" :class="currentSubscription?.code === plan.code && 'ring-2 ring-primary-500'">
        <h4 class="text-h4 font-semibold text-ink-900">{{ plan.name }}</h4>
        <p class="mt-1 text-[24px] font-bold text-primary-700">EGP {{ fmt(plan.monthly_price) }}<span class="text-[12px] font-normal text-ink-500"> / month</span></p>
        <p class="mt-2 text-[14px] font-semibold text-ink-700">{{ plan.commission_rate }}% booking commission</p>
        <p class="text-[13px] text-ink-500">{{ plan.promotion_credits }} promotion credits · {{ plan.media_limit }} media items</p>
        <button class="mt-4 w-full rounded-md bg-primary-700 px-4 py-2 text-[13px] font-semibold text-white disabled:opacity-50" :disabled="currentSubscription?.code === plan.code || changing" @click="choose(plan.code)">
          {{ currentSubscription?.code === plan.code ? 'Current plan' : changing === plan.code ? 'Changing…' : 'Choose plan' }}
        </button>
      </article>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
      <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">Protected GMV</p><b>EGP {{ fmt(vendor.protected_finance?.protected_gmv) }}</b></div>
      <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">Pending payout</p><b>EGP {{ fmt(vendor.protected_finance?.pending_payout) }}</b></div>
      <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">Released payout</p><b>EGP {{ fmt(vendor.protected_finance?.released_payout) }}</b></div>
    </div>

    <div class="overflow-x-auto rounded-md border border-line-200 bg-surface-100">
      <table class="w-full text-[14px]">
        <thead><tr class="border-b border-line-200 text-start text-[12px] uppercase text-ink-500"><th class="px-5 py-3 text-start">Booking</th><th class="px-5 py-3 text-start">GMV</th><th class="px-5 py-3 text-start">Rate</th><th class="px-5 py-3 text-start">Farahna fee</th><th class="px-5 py-3 text-start">Status</th></tr></thead>
        <tbody><tr v-for="row in vendor.commission || []" :key="row.booking" class="border-b border-line-200 last:border-0"><td class="px-5 py-3 font-medium">{{ row.booking }}</td><td class="px-5 py-3">EGP {{ fmt(row.amount) }}</td><td class="px-5 py-3">{{ row.rate }}%</td><td class="px-5 py-3">EGP {{ fmt(row.commission) }}</td><td class="px-5 py-3 capitalize">{{ row.status }}</td></tr></tbody>
      </table>
    </div>
  </div>
</template>
