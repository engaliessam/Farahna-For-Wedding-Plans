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
import { useI18n } from 'vue-i18n'
import { useL } from '@/i18n'
import { statusLabel } from '@/lib/labels'

const L = useL()
const { locale } = useI18n()
const sl = (value) => statusLabel(value, locale.value)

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
const fmt = (n) => Number(n || 0).toLocaleString(L('en-GB', 'ar-EG'))
const egp = (n) => L(`EGP ${fmt(n)}`, `${fmt(n)} ج.م`)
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
  toast(L('Invoice created. The plan starts once payment is received.', 'الفاتورة اتعملت. الباقة هتشتغل أول ما الدفع يوصل.'))
}

const choose = async (code) => {
  changing.value = code
  try {
    const result = await changeVendorPlan(code, key())
    if (result.resource_type === 'subscription_order') handleCheckout(result, pendingSubscription)
    else {
      adoptSubscription(result)
      toast(result.status === 'trialing' ? L(`${result.plan.name} trial started`, `بدأت فترة تجربة ${result.plan.name}`) : L(`${result.plan.name} plan active`, `باقة ${result.plan.name} شغالة`))
    }
  } catch (error) {
    toast(error.response?.data?.message || L('Could not change the plan', 'ماقدرناش نغيّر الباقة'))
  } finally { changing.value = null }
}

const renew = async () => {
  changing.value = 'renew'
  try {
    handleCheckout(await renewVendorSubscription(key()), pendingSubscription)
  } catch (error) {
    toast(error.response?.data?.message || L('Could not create the renewal invoice', 'ماقدرناش نعمل فاتورة التجديد'))
  } finally { changing.value = null }
}

const cancel = async () => {
  if (!window.confirm(L('Cancel your paid plan and go back to Starter now?', 'تلغي الباقة المدفوعة وترجع للباقة المجانية دلوقتي؟'))) return
  changing.value = 'cancel'
  try {
    adoptSubscription(await cancelVendorSubscription())
    pendingSubscription.value = null
    toast(L('Subscription cancelled. You are back on Starter.', 'الاشتراك اتلغى. رجعت للباقة المجانية.'))
  } catch (error) {
    toast(error.response?.data?.message || L('Could not cancel the subscription', 'ماقدرناش نلغي الاشتراك'))
  } finally { changing.value = null }
}

const confirmSubscriptionTest = async () => {
  changing.value = 'confirm'
  try {
    adoptSubscription(await confirmSubscriptionOrderTest(pendingSubscription.value.order.public_id))
    pendingSubscription.value = null
    toast(L('Test payment recorded.', 'الدفع التجريبي اتسجّل.'))
  } catch (error) {
    toast(error.response?.data?.message || L('Could not settle the test invoice', 'ماقدرناش نسجّل الدفع التجريبي'))
  } finally { changing.value = null }
}

const requestPromotion = async () => {
  promotionBusy.value = true
  try {
    const result = await createPromotion({ ...promotion, days: Number(promotion.days) }, key())
    if (result.checkout?.mode === 'redirect') window.location.assign(result.checkout.url)
    else if (result.checkout?.mode === 'test') {
      pendingPromotion.value = result
      toast(L('Promotion invoice created. Review starts after payment.', 'فاتورة الإعلان اتعملت. المراجعة هتبدأ بعد الدفع.'))
    } else {
      currentSubscription.value.promotion_credits = Math.max(0, Number(currentSubscription.value.promotion_credits || 0) - 1)
      toast(L('Promotion submitted for review.', 'الإعلان اتبعت للمراجعة.'))
    }
  } catch (error) {
    toast(error.response?.data?.message || L('Could not create the promotion order', 'ماقدرناش نعمل طلب الإعلان'))
  } finally { promotionBusy.value = false }
}

const confirmPromotionTest = async () => {
  promotionBusy.value = true
  try {
    await confirmPromotionOrderTest(pendingPromotion.value.order.public_id)
    pendingPromotion.value = null
    toast(L('Payment received. The promotion is now under review.', 'الدفع وصل. الإعلان تحت المراجعة دلوقتي.'))
  } catch (error) {
    toast(error.response?.data?.message || L('Could not settle the promotion test payment', 'ماقدرناش نسجّل دفع الإعلان التجريبي'))
  } finally { promotionBusy.value = false }
}
</script>

<template>
  <div class="space-y-6">
    <div class="rounded-md border border-line-200 bg-surface-100 p-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p class="text-[12px] font-semibold uppercase tracking-wide text-primary-700">{{ L('Current plan', 'باقتك الحالية') }}</p>
          <h3 class="text-h3 font-semibold text-ink-900">{{ currentSubscription?.name || L('Starter', 'البداية') }}</h3>
          <p class="mt-1 text-xs capitalize text-ink-500">{{ sl(currentSubscription?.status || 'active') }}</p>
        </div>
        <span class="rounded-pill bg-[color:var(--avail-available-bg)] px-3 py-1 text-[12px] font-semibold text-[color:var(--avail-available-fg)]">
          {{ currentSubscription?.commission_rate ?? 10 }}% {{ L('per confirmed booking', 'على كل حجز مؤكد') }}
        </span>
      </div>
      <p class="mt-3 text-[13px] text-ink-500">{{ L('A paid plan starts once your payment is received. Trials go back to Starter automatically when they end.', 'الباقة المدفوعة بتشتغل أول ما الدفع يوصل. فترة التجربة بترجع للباقة المجانية لوحدها لما تخلص.') }}</p>
      <div v-if="currentSubscription?.code !== 'starter'" class="mt-4 flex flex-wrap gap-2">
        <button v-if="currentSubscription?.status === 'active'" class="rounded-sm border border-primary-700 px-3 py-2 text-xs font-semibold text-primary-700 disabled:opacity-50" :disabled="changing" @click="renew">{{ L('Renew', 'جدّد') }}</button>
        <button class="rounded-sm border border-danger px-3 py-2 text-xs font-semibold text-danger disabled:opacity-50" :disabled="changing" @click="cancel">{{ L('Cancel to Starter', 'ارجع للباقة المجانية') }}</button>
      </div>
    </div>

    <div v-if="pendingSubscription" class="rounded-md border border-secondary-300 bg-secondary-50 p-4 text-sm text-ink-700">
      <b>{{ L('Invoice waiting for payment', 'فاتورة في انتظار الدفع') }}</b>
      <p class="mt-1">{{ pendingSubscription.order.plan.name }} · {{ egp(pendingSubscription.order.amount_minor / 100) }}</p>
      <button v-if="pendingSubscription.checkout?.mode === 'test'" class="mt-3 rounded-sm bg-primary-700 px-3 py-2 text-xs font-semibold text-white" :disabled="changing" @click="confirmSubscriptionTest">{{ L('Confirm test payment', 'أكّد الدفع التجريبي') }}</button>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
      <article v-for="plan in plans" :key="plan.code" class="rounded-md border border-line-200 bg-surface-100 p-5" :class="currentSubscription?.code === plan.code && 'ring-2 ring-primary-500'">
        <h4 class="text-h4 font-semibold text-ink-900">{{ plan.name }}</h4>
        <p class="mt-1 text-[24px] font-bold text-primary-700">{{ egp(plan.monthly_price) }}<span class="text-[12px] font-normal text-ink-500"> / {{ L('month', 'شهر') }}</span></p>
        <p class="mt-2 text-[14px] font-semibold text-ink-700">{{ plan.commission_rate }}% {{ L('booking commission', 'عمولة الحجز') }}</p>
        <p class="text-[13px] text-ink-500">{{ plan.promotion_credits }} {{ L('promotion credits', 'رصيد إعلانات') }} · {{ plan.media_limit }} {{ L('photos and videos', 'صورة وفيديو') }}</p>
        <button
          class="mt-4 w-full rounded-md bg-primary-700 px-4 py-2 text-[13px] font-semibold text-white disabled:opacity-50"
          :disabled="(currentSubscription?.code === plan.code && currentSubscription?.status === 'active') || Boolean(changing)"
          @click="choose(plan.code)"
        >
          {{ currentSubscription?.code === plan.code && currentSubscription?.status === 'trialing' ? L('Set up paid billing', 'فعّل الدفع') : currentSubscription?.code === plan.code ? L('Current plan', 'باقتك الحالية') : changing === plan.code ? L('Changing…', 'بنغيّر…') : L('Choose plan', 'اختار الباقة') }}
        </button>
      </article>
    </div>

    <section class="rounded-md border border-line-200 bg-surface-100 p-5">
      <h3 class="text-h4 font-semibold text-ink-900">{{ L('Sponsored placement', 'إعلان مميز') }}</h3>
      <p class="mt-1 text-sm text-ink-500">{{ L('Show up at the top of search or your category. Requests are reviewed before they go live.', 'اظهر في أول نتايج البحث أو فئتك. الطلبات بتتراجع قبل ما تنزل.') }}</p>
      <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <label class="text-xs text-ink-500">{{ L('Placement', 'المكان') }}<select v-model="promotion.placement" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option value="search">{{ L('Search', 'البحث') }}</option><option value="category">{{ L('Category', 'الفئة') }}</option></select></label>
        <label class="text-xs text-ink-500">{{ L('Starts', 'يبدأ') }}<input v-model="promotion.starts_at" type="date" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label>
        <label class="text-xs text-ink-500">{{ L('Days', 'عدد الأيام') }}<input v-model="promotion.days" type="number" min="1" max="30" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-sm"></label>
        <label class="text-xs text-ink-500">{{ L('Pay with', 'الدفع') }}<select v-model="promotion.funding_type" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-sm"><option value="plan_credit">{{ L('Plan credit', 'رصيد الباقة') }}</option><option value="payment">{{ L('Pay now', 'ادفع دلوقتي') }}</option></select></label>
      </div>
      <button class="mt-4 rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="promotionBusy" @click="requestPromotion">{{ promotionBusy ? L('Creating…', 'بنعمل الطلب…') : L('Request promotion', 'اطلب الإعلان') }}</button>
      <button v-if="pendingPromotion?.checkout?.mode === 'test'" class="ms-2 mt-4 rounded-sm border border-primary-700 px-4 py-2 text-sm font-semibold text-primary-700 disabled:opacity-50" :disabled="promotionBusy" @click="confirmPromotionTest">{{ L('Confirm test payment', 'أكّد الدفع التجريبي') }}</button>
    </section>

    <div class="grid gap-4 sm:grid-cols-3">
      <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">{{ L('Protected bookings value', 'قيمة الحجوزات المحمية') }}</p><b>{{ egp(vendor.protected_finance?.protected_gmv) }}</b></div>
      <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">{{ L('Pending payout', 'مستحقات معلّقة') }}</p><b>{{ egp(vendor.protected_finance?.pending_payout) }}</b></div>
      <div class="rounded-md border border-line-200 bg-surface-100 p-4"><p class="text-[12px] text-ink-500">{{ L('Paid out', 'اتصرف') }}</p><b>{{ egp(vendor.protected_finance?.released_payout) }}</b></div>
    </div>

    <div class="overflow-x-auto rounded-md border border-line-200 bg-surface-100">
      <table class="w-full text-[14px]">
        <thead><tr class="border-b border-line-200 text-start text-[12px] uppercase text-ink-500"><th class="px-5 py-3 text-start">{{ L('Booking', 'الحجز') }}</th><th class="px-5 py-3 text-start">{{ L('Amount', 'المبلغ') }}</th><th class="px-5 py-3 text-start">{{ L('Rate', 'النسبة') }}</th><th class="px-5 py-3 text-start">{{ L('Farahna fee', 'عمولة فرحنا') }}</th><th class="px-5 py-3 text-start">{{ L('Status', 'الحالة') }}</th></tr></thead>
        <tbody><tr v-for="row in vendor.commission || []" :key="row.booking" class="border-b border-line-200 last:border-0"><td class="px-5 py-3 font-medium">{{ row.booking }}</td><td class="px-5 py-3">{{ egp(row.amount) }}</td><td class="px-5 py-3">{{ row.rate }}%</td><td class="px-5 py-3">{{ egp(row.commission) }}</td><td class="px-5 py-3 capitalize">{{ sl(row.status) }}</td></tr></tbody>
      </table>
    </div>
  </div>
</template>
