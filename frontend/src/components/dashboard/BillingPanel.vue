<script setup>
import { onMounted, reactive, ref, watch } from 'vue'
import {
  cancelVendorSubscription,
  changeVendorPlan,
  confirmPromotionOrderTest,
  confirmSubscriptionOrderTest,
  createPromotion,
  getMarketplacePlans,
  renewVendorSubscription,
} from '@/services/data'
import { toast } from '@/lib/toast'

const props = defineProps({ vendor: { type: Object, required: true } })
const plans = ref([])
const changing = ref(null)
const currentSubscription = ref(props.vendor.subscription)
const pendingSubscription = ref(null)
const promotionBusy = ref(false)
const pendingPromotion = ref(null)
const promotion = reactive({
  placement: 'search',
  starts_at: new Date().toISOString().slice(0, 10),
  days: 7,
  funding_type: 'plan_credit',
})
const fmt = (n) => Number(n || 0).toLocaleString()
const key = () => crypto.randomUUID()

watch(() => props.vendor.subscription, (subscription) => {
  currentSubscription.value = subscription
})

onMounted(async () => {
  try { plans.value = await getMarketplacePlans() } catch { plans.value = [] }
})

function adoptSubscription(subscription) {
  currentSubscription.value = {
    code: subscription.plan.code,
    name: subscription.plan.name,
    status: subscription.status,
    monthly_price: Number(subscription.price_snapshot),
    commission_rate: Number(subscription.commission_rate_snapshot),
    promotion_credits: subscription.promotion_credits_remaining,
    renews_at: subscription.ends_at,
  }
}

function handleCheckout(result, target) {
  if (result.checkout?.mode === 'redirect') {
    window.location.assign(result.checkout.url)
    return
  }
  target.value = result
  toast('Checkout created. Paid access remains locked until provider settlement.')
}

const choose = async (code) => {
  changing.value = code
  try {
    const result = await changeVendorPlan(code, key())
    if (result.resource_type === 'subscription_order') handleCheckout(result, pendingSubscription)
    else {
      adoptSubscription(result)
      toast(result.status === 'trialing' ? `${result.plan.name} trial started` : `${result.plan.name} plan active`)
    }
  } catch (error) {
    toast(error.response?.data?.message || 'Could not change the plan')
  } finally { changing.value = null }
}

const renew = async () => {
  changing.value = 'renew'
  try {
    handleCheckout(await renewVendorSubscription(key()), pendingSubscription)
  } catch (error) {
    toast(error.response?.data?.message || 'Could not create the renewal invoice')
  } finally { changing.value = null }
}

const cancel = async () => {
  if (!window.confirm('Cancel paid access and return to Starter now?')) return
  changing.value = 'cancel'
  try {
    adoptSubscription(await cancelVendorSubscription())
    pendingSubscription.value = null
    toast('Subscription cancelled. Starter entitlements are active.')
  } catch (error) {
    toast(error.response?.data?.message || 'Could not cancel the subscription')
  } finally { changing.value = null }
}

const confirmSubscriptionTest = async () => {
  changing.value = 'confirm'
  try {
    adoptSubscription(await confirmSubscriptionOrderTest(pendingSubscription.value.order.public_id))
    pendingSubscription.value = null
    toast('Test provider settlement recorded.')
  } catch (error) {
    toast(error.response?.data?.message || 'Could not settle the test invoice')
  } finally { changing.value = null }
}

const requestPromotion = async () => {
  promotionBusy.value = true
  try {
    const result = await createPromotion({ ...promotion, days: Number(promotion.days) }, key())
    if (result.checkout?.mode === 'redirect') window.location.assign(result.checkout.url)
    else if (result.checkout?.mode === 'test') {
      pendingPromotion.value = result
      toast('Promotion checkout created; moderation starts only after settlement.')
    } else {
      currentSubscription.value.promotion_credits = Math.max(0, Number(currentSubscription.value.promotion_credits || 0) - 1)
      toast('Promotion credit reserved and submitted for moderation.')
    }
  } catch (error) {
    toast(error.response?.data?.message || 'Could not create the promotion order')
  } finally { promotionBusy.value = false }
}

const confirmPromotionTest = async () => {
  promotionBusy.value = true
  try {
    await confirmPromotionOrderTest(pendingPromotion.value.order.public_id)
    pendingPromotion.value = null
    toast('Payment settled. The promotion is now pending moderation.')
  } catch (error) {
    toast(error.response?.data?.message || 'Could not settle the promotion test payment')
  } finally { promotionBusy.value = false }
}
</script>

<template>
  <div class="space-y-6">
    <div class="rounded-md border border-line-200 bg-surface-100 p-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p class="text-[12px] font-semibold uppercase tracking-wide text-primary-700">Current plan</p>
          <h3 class="text-h3 font-semibold text-ink-900">{{ currentSubscription?.name || 'Starter' }}</h3>
          <p class="mt-1 text-xs capitalize text-ink-500">{{ currentSubscription?.status || 'active' }}</p>
        </div>
        <span class="rounded-pill bg-[color:var(--avail-available-bg)] px-3 py-1 text-[12px] font-semibold text-[color:var(--avail-available-fg)]">
          {{ currentSubscription?.commission_rate ?? 10 }}% per confirmed booking
        </span>
      </div>
      <p class="mt-3 text-[13px] text-ink-500">A paid plan becomes active only after Farahna receives a signed provider settlement. Trials expire to Starter automatically.</p>
      <div v-if="currentSubscription?.code !== 'starter'" class="mt-4 flex flex-wrap gap-2">
        <button v-if="currentSubscription?.status === 'active'" class="rounded-sm border border-primary-700 px-3 py-2 text-xs font-semibold text-primary-700 disabled:opacity-50" :disabled="changing" @click="renew">Renew securely</button>
        <button class="rounded-sm border border-danger px-3 py-2 text-xs font-semibold text-danger disabled:opacity-50" :disabled="changing" @click="cancel">Cancel to Starter</button>
      </div>
    </div>

    <div v-if="pendingSubscription" class="rounded-md border border-secondary-300 bg-secondary-50 p-4 text-sm text-ink-700">
      <b>Invoice awaiting provider settlement</b>
      <p class="mt-1">{{ pendingSubscription.order.plan.name }} · EGP {{ fmt(pendingSubscription.order.amount_minor / 100) }}</p>
      <button v-if="pendingSubscription.checkout?.mode === 'test'" class="mt-3 rounded-sm bg-primary-700 px-3 py-2 text-xs font-semibold text-white" :disabled="changing" @click="confirmSubscriptionTest">Confirm local test payment</button>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
      <article v-for="plan in plans" :key="plan.code" class="rounded-md border border-line-200 bg-surface-100 p-5" :class="currentSubscription?.code === plan.code && 'ring-2 ring-primary-500'">
        <h4 class="text-h4 font-semibold text-ink-900">{{ plan.name }}</h4>
        <p class="mt-1 text-[24px] font-bold text-primary-700">EGP {{ fmt(plan.monthly_price) }}<span class="text-[12px] font-normal text-ink-500"> / month</span></p>
        <p class="mt-2 text-[14px] font-semibold text-ink-700">{{ plan.commission_rate }}% booking commission</p>
        <p class="text-[13px] text-ink-500">{{ plan.promotion_credits }} promotion credits · {{ plan.media_limit }} media items</p>
        <button
          class="mt-4 w-full rounded-md bg-primary-700 px-4 py-2 text-[13px] font-semibold text-white disabled:opacity-50"
          :disabled="(currentSubscription?.code === plan.code && currentSubscription?.status === 'active') || Boolean(changing)"
          @click="choose(plan.code)"
        >
          {{ currentSubscription?.code === plan.code && currentSubscription?.status === 'trialing' ? 'Set up paid billing' : currentSubscription?.code === plan.code ? 'Current plan' : changing === plan.code ? 'Changing…' : 'Choose plan' }}
        </button>
      </article>
    </div>

    <section class="rounded-md border border-line-200 bg-surface-100 p-5">
      <h3 class="text-h4 font-semibold text-ink-900">Sponsored placement</h3>
      <p class="mt-1 text-sm text-ink-500">Plan credits are reserved until moderation. Paid requests enter moderation only after provider settlement. Editorial “Featured” status is separate.</p>
      <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <label class="text-xs text-ink-500">Placement<select v-model="promotion.placement" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option value="search">Search</option><option value="category">Category</option></select></label>
        <label class="text-xs text-ink-500">Starts<input v-model="promotion.starts_at" type="date" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label>
        <label class="text-xs text-ink-500">Days<input v-model="promotion.days" type="number" min="1" max="30" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label>
        <label class="text-xs text-ink-500">Funding<select v-model="promotion.funding_type" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option value="plan_credit">Plan credit</option><option value="payment">Paid checkout</option></select></label>
      </div>
      <button class="mt-4 rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="promotionBusy" @click="requestPromotion">{{ promotionBusy ? 'Creating…' : 'Create promotion order' }}</button>
      <button v-if="pendingPromotion?.checkout?.mode === 'test'" class="ms-2 mt-4 rounded-sm border border-primary-700 px-4 py-2 text-sm font-semibold text-primary-700 disabled:opacity-50" :disabled="promotionBusy" @click="confirmPromotionTest">Confirm local test payment</button>
    </section>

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
