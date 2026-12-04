<script setup>
import { ref, reactive, computed } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { createInquiry } from '@/services/data'
import { track } from '@/lib/analytics'
import { useAuthStore } from '@/stores/auth'
import { useL } from '@/i18n'

const auth = useAuthStore()
const L = useL()
const tomorrow = (() => { const d = new Date(); d.setDate(d.getDate() + 1); return d.toISOString().slice(0, 10) })()
const stepOneError = ref('')

const props = defineProps({
  vendor: { type: Object, required: true },
  packages: { type: Array, default: () => [] },
  initialPackageId: { type: [Number, null], default: null },
  initialDate: { type: String, default: '' },
  initialTimeSlot: { type: String, default: 'evening' },
})
const emit = defineEmits(['close'])

const step = ref(1) // 1 Details · 2 Package · 3 Contact · 4 Success
const form = reactive({
  event_type: 'wedding', event_date: props.initialDate, time_slot: props.initialTimeSlot, guests: 300,
  package_id: props.initialPackageId, budget_min: '', budget_max: '', message: '', consent: false,
})
const reference = ref('')
const submitting = ref(false)
const error = ref('')
const idempotencyKey = globalThis.crypto?.randomUUID?.() || `inquiry-${Date.now()}-${Math.random().toString(36).slice(2)}`

const detailsValid = computed(() => Boolean(form.event_date) && form.event_date >= tomorrow && Number(form.guests) >= 1)
const next = () => {
  if (step.value === 1 && !detailsValid.value) {
    stepOneError.value = !form.event_date ? L('Choose your event date to continue.', 'اختاري تاريخ المناسبة عشان تكمّلي.') : form.event_date < tomorrow ? L('The event date must be in the future.', 'تاريخ المناسبة لازم يكون بعد النهارده.') : L('Enter the number of guests.', 'اكتبي عدد المعازيم.')
    return
  }
  stepOneError.value = ''
  step.value += 1
}
const back = () => (step.value -= 1)
async function submit() {
  if (submitting.value) return
  submitting.value = true
  error.value = ''
  try {
    const res = await createInquiry({
      vendor_id: props.vendor.id,
      package_id: form.package_id,
      event_type: form.event_type,
      event_date: form.event_date || null,
      time_slot: form.time_slot,
      guest_count: Number(form.guests),
      budget_min: form.budget_min === '' ? null : Number(form.budget_min),
      budget_max: form.budget_max === '' ? null : Number(form.budget_max),
      message: form.message,
      contact_consent: form.consent,
    }, idempotencyKey)
    reference.value = res.reference
    track('inquiry_submitted', { vendor_id: props.vendor.id })
    step.value = 4
  } catch (exception) {
    error.value = Object.values(exception.response?.data?.errors || {})[0]?.[0]
      || (exception.response?.status === 401 ? L('Sign in before sending an inquiry.', 'سجّلي دخول الأول.') : null)
      || (exception.response?.status === 403 ? L('Verify your phone number before sending an inquiry.', 'أكّدي رقم موبايلك الأول.') : null)
      || exception.response?.data?.message
      || L('The inquiry could not be sent. Check your connection and try again.', 'الاستفسار مااتبعتش. اتأكدي من النت وجرّبي تاني.')
  } finally {
    submitting.value = false
  }
}
const labels = computed(() => [L('Details', 'التفاصيل'), L('Package', 'الباقة'), L('Send', 'الإرسال')])
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" @click.self="emit('close')" role="dialog" aria-modal="true">
    <div class="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-t-lg bg-surface-100 shadow-3 sm:rounded-lg">
      <!-- header -->
      <div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
        <div>
          <p v-if="step < 4" class="text-[11px] font-semibold uppercase tracking-wide text-warning">{{ L('Step', 'خطوة') }} {{ step }} {{ L('of', 'من') }} 3 · {{ labels[step - 1] }}</p>
          <p v-else class="text-[11px] font-semibold uppercase tracking-wide text-success">{{ L('Confirmation', 'تم') }}</p>
          <h3 class="text-h4 font-semibold text-ink-900">{{ vendor.business_name }}</h3>
        </div>
        <button class="text-ink-300 hover:text-ink-700" @click="emit('close')" :aria-label="L('Close', 'إغلاق')">✕</button>
      </div>

      <div class="p-5">
        <!-- step 1 -->
        <div v-if="step === 1" class="space-y-3">
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Event type', 'نوع المناسبة') }}</span>
            <select v-model="form.event_type" class="w-full rounded-sm border border-line-200 px-3 py-2.5">
              <option value="wedding">{{ L('Wedding', 'فرح') }}</option><option value="katb_ktab">{{ L('Katb el-ketab', 'كتب كتاب') }}</option><option value="engagement">{{ L('Engagement', 'خطوبة') }}</option><option value="henna">{{ L('Henna', 'حنة') }}</option><option value="other">{{ L('Other', 'مناسبة تانية') }}</option>
            </select></label>
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Event date', 'تاريخ المناسبة') }} <span class="text-danger">*</span></span>
            <input v-model="form.event_date" type="date" required :min="tomorrow" class="w-full rounded-sm border px-3 py-2.5" :class="stepOneError && !form.event_date ? 'border-danger' : 'border-line-200'" /></label>
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Time', 'الميعاد') }}</span>
            <select v-model="form.time_slot" class="w-full rounded-sm border border-line-200 px-3 py-2.5">
              <option value="evening">{{ L('Evening', 'مسائي') }}</option><option value="daytime">{{ L('Daytime', 'نهاري') }}</option><option value="full_day">{{ L('Full day', 'اليوم كله') }}</option><option value="flexible">{{ L('Flexible', 'مرن') }}</option>
            </select></label>
          <div>
            <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Guests', 'عدد المعازيم') }}</span>
              <input v-model="form.guests" type="number" min="1" max="5000" inputmode="numeric" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
          </div>
          <p v-if="stepOneError" class="rounded-sm bg-danger/10 px-3 py-2 text-sm text-danger" role="alert">{{ stepOneError }}</p>
          <BaseButton block class="mt-2" @click="next">{{ L('Continue', 'كمّلي') }}</BaseButton>
        </div>

        <!-- step 2 -->
        <div v-else-if="step === 2" class="space-y-3">
          <label v-for="p in packages" :key="p.id"
            class="flex cursor-pointer items-center gap-3 rounded-md border p-4"
            :class="form.package_id === p.id ? 'border-primary-700 bg-primary-50 border-2' : 'border-line-200'">
            <input type="radio" :value="p.id" v-model="form.package_id" class="accent-primary-700" />
            <span><span class="block font-semibold text-ink-900">{{ p.name }}</span>
              <span class="text-[14px] font-semibold text-primary-700">{{ L('EGP', 'ج.م') }} {{ Number(p.price).toLocaleString() }}</span></span>
          </label>
          <label class="flex cursor-pointer items-center gap-3 rounded-md border border-line-200 p-4">
            <input type="radio" :value="null" v-model="form.package_id" class="accent-primary-700" />
            <span class="font-semibold text-ink-900">{{ L('Let the vendor advise', 'خلّي المورّد يقترح') }}</span>
          </label>
          <div class="flex gap-3 pt-1">
            <BaseButton variant="ghost" @click="back">{{ L('Back', 'رجوع') }}</BaseButton>
            <BaseButton block @click="next">{{ L('Continue', 'كمّلي') }}</BaseButton>
          </div>
        </div>

        <!-- step 3 -->
        <div v-else-if="step === 3" class="space-y-3">
          <div class="rounded-sm bg-surface-50 px-3 py-2 text-sm text-ink-600">{{ L('Contact', 'التواصل') }}: <strong>{{ auth.user?.name }}</strong> · <span dir="ltr">{{ auth.user?.phone || L('no verified phone', 'مفيش رقم متأكَّد منه') }}</span></div>
          <div class="grid grid-cols-2 gap-3"><label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Budget from', 'الميزانية من') }}</span><input v-model.number="form.budget_min" min="0" type="number" inputmode="numeric" :placeholder="L('EGP', 'ج.م')" class="w-full rounded-sm border border-line-200 px-3 py-2.5"></label><label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Budget to', 'الميزانية لحد') }}</span><input v-model.number="form.budget_max" :min="form.budget_min || 0" type="number" inputmode="numeric" :placeholder="L('EGP', 'ج.م')" class="w-full rounded-sm border border-line-200 px-3 py-2.5"></label></div>
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Message (optional)', 'رسالة (اختياري)') }}</span>
            <textarea v-model="form.message" rows="2" class="w-full rounded-sm border border-line-200 px-3 py-2.5"></textarea></label>
          <label class="flex items-center gap-2 text-[13px] text-ink-500">
            <input v-model="form.consent" type="checkbox" class="accent-primary-700" /> {{ L('I agree that Farahna may share my verified phone with this vendor for this inquiry.', 'موافقة إن فرحنا تدّي رقمي للمورّد ده عشان الاستفسار ده بس.') }}
          </label>
          <p v-if="error" class="rounded-sm bg-danger/10 px-3 py-2 text-sm text-danger" role="alert">{{ error }}</p>
          <div class="flex gap-3 pt-1">
            <BaseButton variant="ghost" @click="back">{{ L('Back', 'رجوع') }}</BaseButton>
            <BaseButton block :disabled="!form.consent || submitting || !auth.user?.phone_verified" @click="submit">{{ submitting ? L('Sending…', 'بنبعت…') : L('Send inquiry', 'ابعتي الاستفسار') }}</BaseButton>
          </div>
        </div>

        <!-- step 4 -->
        <div v-else class="py-4 text-center">
          <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-pill" style="background: var(--avail-available-bg)">
            <span class="text-2xl" style="color: var(--avail-available-fg)">✓</span>
          </div>
          <h3 class="mt-4 text-h3 font-bold text-ink-900">{{ L('Inquiry sent!', 'الاستفسار اتبعت!') }}</h3>
          <p class="mt-1 font-semibold text-primary-700">{{ L('Reference', 'الرقم المرجعي') }} <span dir="ltr">{{ reference }}</span></p>
          <p class="mt-2 text-[14px] text-ink-500">{{ L(`${vendor.business_name} received your request. We will notify you in Farahna when the vendor responds.`, `${vendor.business_name} استلم طلبك. هنبلّغك على فرحنا أول ما يرد.`) }}</p>
          <p class="mx-auto mt-3 max-w-xs rounded-pill bg-primary-050 px-3 py-1.5 text-[12px] font-semibold text-primary-700">{{ L('Any deposit you pay is protected by Farahna until your event day.', 'أي عربون تدفعيه محمي مع فرحنا لحد يوم المناسبة.') }}</p>
          <BaseButton block class="mt-5" @click="emit('close')">{{ L('Done', 'تمام') }}</BaseButton>
        </div>
      </div>
    </div>
  </div>
</template>
