<script setup>
import { ref, onMounted } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import { claimableVendors, claimRequestOtp, claimVendor } from '@/services/data'
import { toast } from '@/lib/toast'

const q = ref('')
const rows = ref([])
const loading = ref(false)
const loadError = ref('')
const claimedName = ref('')

const otpFor = ref(null) // vendor currently being verified
const code = ref('')
const otpInfo = ref('')
const verifying = ref(false)

async function search() {
  loading.value = true
  loadError.value = ''
  try {
    rows.value = await claimableVendors(q.value)
  } catch (error) {
    rows.value = []
    loadError.value = error.response?.data?.message || 'Business listings are temporarily unavailable.'
  } finally {
    loading.value = false
  }
}
onMounted(search)

async function startClaim(v) {
  try {
    const r = await claimRequestOtp(v.id)
    otpInfo.value = r.dev_code
      ? `Code sent to ${r.masked_phone || 'the listing'} · dev code ${r.dev_code}`
      : `We sent a code to the business number on this listing (${r.masked_phone || '••••'}).`
  } catch (e) {
    if (e?.response?.status === 409) { toast('That listing was just claimed.'); return }
    toast(e?.response?.data?.message || 'The verification code could not be sent.')
    return
  }
  code.value = ''
  otpFor.value = v
}

async function confirmClaim() {
  if (!/^[0-9]{6}$/.test(code.value)) { toast('Enter the 6-digit code'); return }
  verifying.value = true
  try {
    await claimVendor(otpFor.value.id, code.value)
  } catch (e) {
    toast(e?.response?.data?.message || 'Invalid or expired code')
    verifying.value = false
    return
  }
  claimedName.value = otpFor.value.name
  rows.value = rows.value.filter((x) => x.id !== otpFor.value.id)
  otpFor.value = null
  verifying.value = false
}
</script>

<template>
  <section class="mx-auto max-w-2xl py-8">
    <!-- success -->
    <div v-if="claimedName" class="rounded-lg border border-line-200 bg-surface-100 p-8 text-center shadow-1">
      <div class="mx-auto grid h-16 w-16 place-items-center rounded-pill" style="background: var(--avail-available-bg)">
        <SvgIcon name="check" :size="30" :style="{ color: 'var(--avail-available-fg)' }" />
      </div>
      <h1 class="mt-4 font-display text-h2 font-semibold text-ink-900">Claim submitted</h1>
      <p class="mt-2 text-ink-500"><span class="font-semibold text-ink-900">{{ claimedName }}</span> is now linked to your account and pending Farahna verification.</p>
      <RouterLink to="/dashboard" class="mt-5 inline-block rounded-pill bg-primary-700 px-6 py-2.5 font-semibold text-white transition hover:bg-primary-900">Go to my console</RouterLink>
    </div>

    <!-- ownership verification (OTP to the listing's own number) -->
    <div v-else-if="otpFor" class="rounded-lg border border-line-200 bg-surface-100 p-8 shadow-1">
      <h1 class="font-display text-h2 font-semibold text-ink-900">Verify ownership</h1>
      <p class="mt-1 text-ink-500">To claim <span class="font-semibold text-ink-900">{{ otpFor.name }}</span>, enter the code we sent to the business's listed phone number. Only the owner of that line can claim the listing.</p>
      <p v-if="otpInfo" class="mt-3 rounded-sm bg-primary-050 px-3 py-2 text-[13px] font-semibold text-primary-700">{{ otpInfo }}</p>
      <input v-model="code" inputmode="numeric" maxlength="6" placeholder="••••••"
        class="mt-4 w-full rounded-sm border border-line-200 px-3 py-2.5 text-center text-[20px] tracking-[0.5em]" />
      <div class="mt-4 flex gap-3">
        <BaseButton :loading="verifying" @click="confirmClaim">Verify &amp; claim</BaseButton>
        <BaseButton variant="ghost" @click="otpFor = null">Back</BaseButton>
      </div>
    </div>

    <!-- search + list -->
    <template v-else>
      <h1 class="font-display text-h1 font-semibold text-ink-900">Claim your business</h1>
      <p class="mt-1 text-ink-500">Already listed on Farahna? Find your business and claim it to manage your profile, inquiries, and bookings.</p>

      <div class="mt-5 flex items-center gap-2 rounded-pill border border-line-200 bg-surface-100 py-1.5 pe-1.5 ps-5 shadow-1 focus-within:border-primary-500">
        <SvgIcon name="search" :size="18" class="text-ink-300" />
        <input v-model="q" @keyup.enter="search" placeholder="Search your business name…" class="flex-1 bg-transparent py-2 text-[15px] text-ink-900 outline-none placeholder:text-ink-300" />
        <BaseButton @click="search">Search</BaseButton>
      </div>

      <div v-if="loading" class="mt-6 text-center text-ink-500">Searching…</div>

      <div v-else-if="loadError" class="mt-6 rounded-md border border-danger/30 bg-danger/10 p-4 text-center text-danger" role="alert">
        {{ loadError }}
      </div>

      <div v-else-if="!rows.length" class="mt-6 rounded-md border border-dashed border-line-200 p-8 text-center text-ink-500">
        No unclaimed listings match. Try a different name, or
        <RouterLink to="/dashboard" class="font-semibold text-primary-700">add a new listing</RouterLink>.
      </div>

      <div v-else class="mt-6 space-y-3">
        <div v-for="v in rows" :key="v.id" class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-line-200 bg-surface-100 p-4">
          <div>
            <div class="text-[11px] font-bold uppercase tracking-wider text-primary-700">{{ v.category }}</div>
            <h3 class="font-display text-[1.2rem] font-semibold text-ink-900">{{ v.name }}</h3>
            <p class="mt-0.5 flex items-center gap-1.5 text-[13px] text-ink-500">
              <SvgIcon name="pin" :size="13" /> {{ v.area }}<span v-if="v.address" class="text-ink-300"> · {{ v.address }}</span>
            </p>
          </div>
          <BaseButton variant="secondary" @click="startClaim(v)">This is my business</BaseButton>
        </div>
      </div>
    </template>
  </section>
</template>
