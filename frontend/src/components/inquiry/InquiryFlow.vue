<script setup>
import { ref, reactive, computed } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { createInquiry } from '@/services/data'
import { track } from '@/lib/analytics'
import { whatsappUrl } from '@/lib/contact'
import { useMarketplaceStore } from '@/stores/marketplace'

const marketplace = useMarketplaceStore()

const props = defineProps({
  vendor: { type: Object, required: true },
  packages: { type: Array, default: () => [] },
  initialPackageId: { type: [Number, null], default: null },
})
const emit = defineEmits(['close'])

const step = ref(1) // 1 Details · 2 Package · 3 Contact · 4 Success
const form = reactive({
  event_type: 'wedding', event_date: '', time_slot: 'evening', guests: 300, area: 'New Cairo',
  package_id: props.initialPackageId, name: '', phone: '', budget: '', message: '', consent: false,
})
const reference = ref('')

const next = () => (step.value += 1)
const back = () => (step.value -= 1)
async function submit() {
  try {
    const res = await createInquiry({
      vendor_id: props.vendor.id,
      package_id: form.package_id,
      event_type: form.event_type,
      event_date: form.event_date || null,
      time_slot: form.time_slot,
      guest_count: Number(form.guests),
      budget: form.budget,
      message: form.message,
    })
    reference.value = res.reference // real reference from the API
  } catch {
    // Offline demo fallback — generate a local reference.
    reference.value = 'INQ-2026-' + Math.floor(10000 + Math.random() * 89999)
  }
  marketplace.addInquiry({
    ref: reference.value,
    vendor: props.vendor.business_name,
    vendorSlug: props.vendor.slug,
    customer: form.name || 'You',
    date: form.event_date || 'Flexible',
    type: form.event_type.charAt(0).toUpperCase() + form.event_type.slice(1),
    guests: Number(form.guests) || null,
    status: 'new',
  })
  track('inquiry_submitted', { vendor_id: props.vendor.id })
  step.value = 4
}
const labels = ['Details', 'Package', 'Contact']

const waUrl = computed(() => whatsappUrl(props.vendor,
  `Hi ${props.vendor.business_name}, I just sent inquiry ${reference.value} via Farahna for a ${form.event_type}`
  + `${form.event_date ? ' on ' + form.event_date : ''}${form.guests ? ' (~' + form.guests + ' guests)' : ''}. Looking forward to your reply!`))
const openWa = () => { if (waUrl.value) window.open(waUrl.value, '_blank', 'noopener') }
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/40 p-4" @click.self="emit('close')">
    <div class="w-full max-w-md rounded-lg bg-surface-100 shadow-3">
      <!-- header -->
      <div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
        <div>
          <p v-if="step < 4" class="text-[11px] font-semibold uppercase tracking-wide text-warning">Step {{ step }} of 3 · {{ labels[step - 1] }}</p>
          <p v-else class="text-[11px] font-semibold uppercase tracking-wide text-success">Confirmation</p>
          <h3 class="text-h4 font-semibold text-ink-900">{{ vendor.business_name }}</h3>
        </div>
        <button class="text-ink-300 hover:text-ink-700" @click="emit('close')" aria-label="Close">✕</button>
      </div>

      <div class="p-5">
        <!-- step 1 -->
        <div v-if="step === 1" class="space-y-3">
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Event type</span>
            <select v-model="form.event_type" class="w-full rounded-sm border border-line-200 px-3 py-2.5">
              <option value="wedding">Wedding</option><option value="engagement">Engagement</option><option value="henna">Henna</option>
            </select></label>
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Event date</span>
            <input v-model="form.event_date" type="date" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Time slot</span>
            <select v-model="form.time_slot" class="w-full rounded-sm border border-line-200 px-3 py-2.5">
              <option value="daytime">Daytime</option><option value="evening">Evening</option><option value="full_day">Full day</option>
            </select></label>
          <div class="grid grid-cols-2 gap-3">
            <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Guests</span>
              <input v-model="form.guests" type="number" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
            <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Area</span>
              <input v-model="form.area" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
          </div>
          <BaseButton block class="mt-2" @click="next">Continue</BaseButton>
        </div>

        <!-- step 2 -->
        <div v-else-if="step === 2" class="space-y-3">
          <label v-for="p in packages" :key="p.id"
            class="flex cursor-pointer items-center gap-3 rounded-md border p-4"
            :class="form.package_id === p.id ? 'border-primary-700 bg-primary-50 border-2' : 'border-line-200'">
            <input type="radio" :value="p.id" v-model="form.package_id" class="accent-primary-700" />
            <span><span class="block font-semibold text-ink-900">{{ p.name }}</span>
              <span class="text-[14px] font-semibold text-primary-700">EGP {{ Number(p.price).toLocaleString() }}</span></span>
          </label>
          <label class="flex cursor-pointer items-center gap-3 rounded-md border border-line-200 p-4">
            <input type="radio" :value="null" v-model="form.package_id" class="accent-primary-700" />
            <span class="font-semibold text-ink-900">Let the vendor advise</span>
          </label>
          <div class="flex gap-3 pt-1">
            <BaseButton variant="ghost" @click="back">Back</BaseButton>
            <BaseButton block @click="next">Continue</BaseButton>
          </div>
        </div>

        <!-- step 3 -->
        <div v-else-if="step === 3" class="space-y-3">
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Full name</span>
            <input v-model="form.name" placeholder="Mariam Hassan" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Phone</span>
            <input v-model="form.phone" placeholder="+20 100 123 4567" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Budget range (optional)</span>
            <input v-model="form.budget" placeholder="EGP 250,000 – 350,000" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
          <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Message</span>
            <textarea v-model="form.message" rows="2" class="w-full rounded-sm border border-line-200 px-3 py-2.5"></textarea></label>
          <label class="flex items-center gap-2 text-[13px] text-ink-500">
            <input v-model="form.consent" type="checkbox" class="accent-primary-700" /> I agree to be contacted about this inquiry.
          </label>
          <div class="flex gap-3 pt-1">
            <BaseButton variant="ghost" @click="back">Back</BaseButton>
            <BaseButton block :disabled="!form.consent" @click="submit">Send inquiry</BaseButton>
          </div>
        </div>

        <!-- step 4 -->
        <div v-else class="py-4 text-center">
          <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-pill" style="background: var(--avail-available-bg)">
            <span class="text-2xl" style="color: var(--avail-available-fg)">✓</span>
          </div>
          <h3 class="mt-4 text-h3 font-bold text-ink-900">Inquiry sent!</h3>
          <p class="mt-1 font-semibold text-primary-700">Reference {{ reference }}</p>
          <p class="mt-2 text-[14px] text-ink-500">{{ vendor.business_name }} typically replies within 4 hours. We'll notify you here and on WhatsApp.</p>
          <p class="mx-auto mt-3 max-w-xs rounded-pill bg-primary-050 px-3 py-1.5 text-[12px] font-semibold text-primary-700">Any deposit you pay is protected by Farahna until your event day.</p>
          <BaseButton v-if="waUrl" block variant="secondary" class="mt-5" @click="openWa">Continue on WhatsApp</BaseButton>
          <BaseButton block :variant="waUrl ? 'ghost' : 'primary'" class="mt-2" @click="emit('close')">Done</BaseButton>
        </div>
      </div>
    </div>
  </div>
</template>
