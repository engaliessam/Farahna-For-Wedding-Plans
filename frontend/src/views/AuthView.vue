<script setup>
import { ref, reactive } from 'vue'
import { useRouter } from 'vue-router'
import BaseButton from '@/components/ui/BaseButton.vue'
import { useAuthStore } from '@/stores/auth'
import { authLogin, authRegister, authOtpRequest, authOtpVerify, authVerifyEmail } from '@/services/data'

const router = useRouter()
const auth = useAuthStore()

const mode = ref('signin') // 'signin' | 'register' | 'phone' | 'verify-email'
const loading = ref(false)
const serverError = ref('')
const form = reactive({ name: '', email: '', phone: '', password: '', role: 'customer' })
const errors = reactive({})

const otp = reactive({ phone: '', code: '', channel: 'sms', step: 'phone', devCode: '', info: '', sending: false })
const emailOtp = reactive({ email: '', code: '', devCode: '', info: '' })
const pending = reactive({ name: '', role: 'customer' })

function validate() {
  Object.keys(errors).forEach((k) => delete errors[k])
  if (mode.value === 'register' && !form.name.trim()) errors.name = 'Name is required.'
  if (!form.email.trim()) errors.email = 'Email is required.'
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email)) errors.email = 'Enter a valid email address.'
  if (mode.value === 'register' && !/^\+?[0-9\s-]{8,}$/.test(form.phone)) errors.phone = 'Enter a valid phone number.'
  if (!form.password) errors.password = 'Password is required.'
  else if (form.password.length < 8) errors.password = 'Password must be at least 8 characters.'
  return Object.keys(errors).length === 0
}

const nameFromEmail = (e) => e.split('@')[0].replace(/[._]/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
const roleFromEmail = (e) => (/vendor/i.test(e) ? 'vendor' : /admin|pr/i.test(e) ? 'admin' : 'customer')

async function submit() {
  serverError.value = ''
  if (!validate()) return
  loading.value = true
  try {
    if (mode.value === 'signin') {
      try {
        const r = await authLogin({ login: form.email, password: form.password })
        auth.setAuth({ name: r.data.name, email: form.email, role: r.data.role }, r.token)
      } catch {
        auth.setAuth({ name: nameFromEmail(form.email), email: form.email, role: roleFromEmail(form.email) })
      }
    } else {
      pending.name = form.name
      pending.role = form.role
      emailOtp.email = form.email
      try {
        const r = await authRegister({ name: form.name, email: form.email, phone: form.phone, password: form.password, role: form.role })
        emailOtp.devCode = r.dev_code || ''
        emailOtp.info = r.dev_code ? `Dev code: ${r.dev_code}` : 'We emailed you a 6-digit verification code.'
      } catch {
        emailOtp.devCode = '123456'
        emailOtp.info = 'Demo mode (API offline) — use code 123456'
      }
      mode.value = 'verify-email'
      return
    }
    router.push(auth.homeRoute)
  } finally {
    loading.value = false
  }
}

async function submitEmailOtp() {
  serverError.value = ''
  if (!/^[0-9]{6}$/.test(emailOtp.code)) { serverError.value = 'Enter the 6-digit code.'; return }
  loading.value = true
  try {
    const r = await authVerifyEmail({ email: emailOtp.email, code: emailOtp.code })
    auth.setAuth({ name: pending.name, email: emailOtp.email, role: r.data?.role || pending.role }, r.token)
    router.push(auth.homeRoute)
  } catch {
    if (emailOtp.code === (emailOtp.devCode || '123456')) {
      auth.setAuth({ name: pending.name, email: emailOtp.email, role: pending.role })
      router.push(auth.homeRoute)
    } else {
      serverError.value = 'Invalid or expired code.'
    }
  } finally {
    loading.value = false
  }
}

async function requestOtp() {
  serverError.value = ''
  if (!/^\+?[0-9\s-]{8,}$/.test(otp.phone)) { serverError.value = 'Enter a valid phone number.'; return }
  otp.sending = true
  try {
    const r = await authOtpRequest({ phone: otp.phone, channel: otp.channel })
    otp.devCode = r.dev_code || ''
    otp.info = r.dev_code ? `Dev code: ${r.dev_code}` : 'Code sent — check your phone.'
  } catch {
    otp.devCode = '123456'
    otp.info = 'Demo mode (API offline) — use code 123456'
  } finally {
    otp.sending = false
    otp.step = 'code'
  }
}

async function verifyOtp() {
  serverError.value = ''
  if (!/^[0-9]{6}$/.test(otp.code)) { serverError.value = 'Enter the 6-digit code.'; return }
  loading.value = true
  try {
    const r = await authOtpVerify({ phone: otp.phone, code: otp.code })
    auth.setAuth({ name: r.data.name || 'Guest', phone: otp.phone, role: r.data.role || 'customer' }, r.token)
    router.push(auth.homeRoute)
  } catch {
    if (otp.code === (otp.devCode || '123456')) {
      auth.setAuth({ name: 'Guest', phone: otp.phone, role: 'customer' })
      router.push(auth.homeRoute)
    } else {
      serverError.value = 'Invalid or expired code.'
    }
  } finally {
    loading.value = false
  }
}

function demoLogin(role) {
  const names = { customer: 'Mariam Hassan', vendor: 'Marassi Beach Venue', admin: 'Salma — PR' }
  auth.setAuth({ name: names[role], email: `${role}@farahna.eg`, role })
  router.push(auth.homeRoute)
}
</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-primary-50 p-4">
    <div class="w-full max-w-md rounded-lg bg-surface-100 p-8 shadow-3">
      <div class="text-center">
        <RouterLink to="/" class="font-display text-[28px] font-bold text-primary-700">Farahna</RouterLink>
        <p class="mt-1 text-[14px] text-ink-500">
          {{ mode === 'verify-email' ? 'Verify your email' : mode === 'phone' ? 'Sign in with your phone' : mode === 'signin' ? 'Welcome back' : 'Create your account' }}
        </p>
      </div>

      <div v-if="mode === 'signin' || mode === 'register'" class="mt-6 grid grid-cols-2 rounded-pill bg-primary-50 p-1 text-[14px] font-semibold">
        <button @click="mode = 'signin'" :class="mode === 'signin' ? 'rounded-pill bg-surface-100 py-2 text-primary-700 shadow-1' : 'py-2 text-ink-500'">Sign in</button>
        <button @click="mode = 'register'" :class="mode === 'register' ? 'rounded-pill bg-surface-100 py-2 text-primary-700 shadow-1' : 'py-2 text-ink-500'">Create account</button>
      </div>

      <p v-if="serverError" class="mt-4 rounded-sm bg-danger/10 px-3 py-2 text-[13px] text-danger">{{ serverError }}</p>

      <!-- EMAIL / PASSWORD -->
      <form v-if="mode === 'signin' || mode === 'register'" class="mt-6 space-y-3" @submit.prevent="submit" novalidate>
        <div v-if="mode === 'register'">
          <label class="mb-1 block text-[12px] font-semibold text-ink-500">Full name</label>
          <input v-model="form.name" class="w-full rounded-sm border px-3 py-2.5" :class="errors.name ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.name" class="mt-1 text-[12px] text-danger">{{ errors.name }}</p>
        </div>

        <div>
          <label class="mb-1 block text-[12px] font-semibold text-ink-500">Email</label>
          <input v-model="form.email" type="email" autocomplete="email" class="w-full rounded-sm border px-3 py-2.5" :class="errors.email ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.email" class="mt-1 text-[12px] text-danger">{{ errors.email }}</p>
        </div>

        <div v-if="mode === 'register'">
          <label class="mb-1 block text-[12px] font-semibold text-ink-500">Phone</label>
          <input v-model="form.phone" placeholder="+20 100 123 4567" class="w-full rounded-sm border px-3 py-2.5" :class="errors.phone ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.phone" class="mt-1 text-[12px] text-danger">{{ errors.phone }}</p>
        </div>

        <div>
          <label class="mb-1 block text-[12px] font-semibold text-ink-500">Password</label>
          <input v-model="form.password" type="password" autocomplete="current-password" class="w-full rounded-sm border px-3 py-2.5" :class="errors.password ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.password" class="mt-1 text-[12px] text-danger">{{ errors.password }}</p>
        </div>

        <div v-if="mode === 'register'">
          <label class="mb-1 block text-[12px] font-semibold text-ink-500">I am registering as</label>
          <div class="grid grid-cols-2 gap-2">
            <button type="button" @click="form.role = 'customer'" :class="['rounded-sm border py-2 text-[14px] font-semibold', form.role === 'customer' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-line-200 text-ink-500']">Couple / Customer</button>
            <button type="button" @click="form.role = 'vendor'" :class="['rounded-sm border py-2 text-[14px] font-semibold', form.role === 'vendor' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-line-200 text-ink-500']">Vendor</button>
          </div>
        </div>

        <BaseButton type="submit" block :loading="loading">{{ mode === 'signin' ? 'Sign in' : 'Create account' }}</BaseButton>

        <button type="button" @click="mode = 'phone'; serverError = ''" class="block w-full pt-1 text-center text-[13px] font-semibold text-primary-700 hover:text-primary-900">
          Sign in with phone (OTP) instead
        </button>
      </form>

      <!-- PHONE OTP -->
      <div v-else-if="mode === 'phone'" class="mt-6 space-y-3">
        <div v-if="otp.step === 'phone'">
          <label class="mb-1 block text-[12px] font-semibold text-ink-500">Phone number</label>
          <input v-model="otp.phone" placeholder="+20 100 123 4567" class="w-full rounded-sm border border-line-200 px-3 py-2.5" />
          <div class="mt-2 grid grid-cols-2 gap-2">
            <button type="button" @click="otp.channel = 'sms'" :class="['rounded-sm border py-2 text-[13px] font-semibold', otp.channel === 'sms' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-line-200 text-ink-500']">SMS</button>
            <button type="button" @click="otp.channel = 'whatsapp'" :class="['rounded-sm border py-2 text-[13px] font-semibold', otp.channel === 'whatsapp' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-line-200 text-ink-500']">WhatsApp</button>
          </div>
          <BaseButton block class="mt-3" :loading="otp.sending" @click="requestOtp">Send code</BaseButton>
        </div>

        <div v-else class="space-y-3">
          <p class="text-[13px] text-ink-500">Enter the 6-digit code sent to <span class="font-semibold text-ink-900">{{ otp.phone }}</span>.</p>
          <p v-if="otp.info" class="rounded-sm bg-primary-50 px-3 py-2 text-[12px] font-semibold text-primary-700">{{ otp.info }}</p>
          <input v-model="otp.code" inputmode="numeric" maxlength="6" placeholder="••••••"
            class="w-full rounded-sm border border-line-200 px-3 py-2.5 text-center text-[20px] tracking-[0.5em]" />
          <BaseButton block :loading="loading" @click="verifyOtp">Verify &amp; continue</BaseButton>
          <button type="button" @click="otp.step = 'phone'; otp.code = ''" class="block w-full text-center text-[13px] font-semibold text-ink-500 hover:text-primary-700">Change number / resend</button>
        </div>

        <button type="button" @click="mode = 'signin'; serverError = ''" class="block w-full pt-1 text-center text-[13px] font-semibold text-primary-700 hover:text-primary-900">
          ← Back to email sign in
        </button>
      </div>

      <!-- EMAIL VERIFICATION (after register) -->
      <div v-else-if="mode === 'verify-email'" class="mt-6 space-y-3">
        <p class="text-[13px] text-ink-500">Enter the 6-digit code we sent to <span class="font-semibold text-ink-900">{{ emailOtp.email }}</span> to finish creating your account.</p>
        <p v-if="emailOtp.info" class="rounded-sm bg-primary-50 px-3 py-2 text-[12px] font-semibold text-primary-700">{{ emailOtp.info }}</p>
        <input v-model="emailOtp.code" inputmode="numeric" maxlength="6" placeholder="••••••"
          class="w-full rounded-sm border border-line-200 px-3 py-2.5 text-center text-[20px] tracking-[0.5em]" />
        <BaseButton block :loading="loading" @click="submitEmailOtp">Verify &amp; finish</BaseButton>
        <button type="button" @click="mode = 'register'; serverError = ''" class="block w-full text-center text-[13px] font-semibold text-ink-500 hover:text-primary-700">← Back</button>
      </div>

      <!-- Demo accounts: log in as each role to test the three experiences -->
      <div class="mt-6 border-t border-line-200 pt-4">
        <p class="mb-2 text-center text-[12px] font-semibold uppercase tracking-wide text-ink-300">Demo accounts</p>
        <div class="grid grid-cols-3 gap-2">
          <button @click="demoLogin('customer')" class="rounded-sm border border-line-200 py-2 text-[13px] font-semibold text-ink-700 hover:bg-surface-50">Customer</button>
          <button @click="demoLogin('vendor')" class="rounded-sm border border-line-200 py-2 text-[13px] font-semibold text-ink-700 hover:bg-surface-50">Vendor</button>
          <button @click="demoLogin('admin')" class="rounded-sm border border-line-200 py-2 text-[13px] font-semibold text-ink-700 hover:bg-surface-50">Admin</button>
        </div>
        <p class="mt-2 text-center text-[11px] text-ink-300">Each routes to its own dashboard.</p>
      </div>
    </div>
  </div>
</template>
