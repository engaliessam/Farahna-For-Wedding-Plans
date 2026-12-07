<script setup>
import { computed, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BaseButton from '@/components/ui/BaseButton.vue'
import { setLocale, useL } from '@/i18n'
import { useI18n } from 'vue-i18n'
import { demoAuthEnabled, useAuthStore } from '@/stores/auth'
import {
  authForgotPassword,
  authLogin,
  authOtpRequest,
  authOtpVerify,
  authRegister,
  authResendEmailVerification,
  authResetPassword,
  authVerifyEmail,
} from '@/services/data'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const L = useL()
const { locale } = useI18n()
const toggleLocale = () => setLocale(locale.value === 'ar' ? 'en' : 'ar')

// /login?mode=register&role=vendor opens the vendor sign-up directly.
const mode = ref(route.query.mode === 'register' ? 'register' : 'signin')
const loading = ref(false)
const serverError = ref('')
const successMessage = ref('')
const errors = reactive({})
const form = reactive({
  name: '',
  login: '',
  email: '',
  phone: '',
  password: '',
  passwordConfirmation: '',
  role: route.query.role === 'vendor' ? 'vendor' : 'customer',
  acceptTerms: false,
})
const pending = reactive({ name: '', role: 'customer' })
const otp = reactive({
  phone: '',
  code: '',
  channel: 'sms',
  step: 'phone',
  devCode: '',
  info: '',
  sending: false,
  demo: false,
})
const emailOtp = reactive({
  email: '',
  code: '',
  devCode: '',
  info: '',
  resending: false,
  demo: false,
})
const recovery = reactive({
  email: '',
  code: '',
  password: '',
  passwordConfirmation: '',
  devCode: '',
  info: '',
  demo: false,
})

const subtitle = computed(() => ({
  signin: L('Welcome back', 'أهلاً بعودتك'),
  register: L('Create your account', 'اعملي حسابك'),
  phone: L('Sign in with your phone', 'الدخول برقم الموبايل'),
  'verify-email': L('Verify your email', 'تأكيد الإيميل'),
  forgot: L('Recover your account', 'استرجاع الحساب'),
  reset: L('Choose a new password', 'اختاري كلمة سر جديدة'),
}[mode.value]))

function clearFeedback() {
  serverError.value = ''
  successMessage.value = ''
  Object.keys(errors).forEach((key) => delete errors[key])
}

function switchMode(nextMode) {
  clearFeedback()
  mode.value = nextMode
}

function isEmail(value) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)
}

function isPhone(value) {
  return /^\+?[0-9\s-]{8,}$/.test(value)
}

function validatePassword(password, confirmation) {
  if (!password) errors.password = 'Password is required.'
  else if (password.length < 10) errors.password = 'Password must be at least 10 characters.'
  else if (!/[A-Za-z]/.test(password) || !/[0-9]/.test(password)) errors.password = 'Password must contain letters and numbers.'
  if (password !== confirmation) errors.password_confirmation = 'The password confirmation does not match.'
}

function validateCredentials() {
  clearFeedback()

  if (mode.value === 'signin') {
    if (!form.login.trim()) errors.login = 'Email or phone is required.'
    if (!form.password) errors.password = 'Password is required.'
    return Object.keys(errors).length === 0
  }

  if (!form.name.trim()) errors.name = 'Name is required.'
  if (!isEmail(form.email.trim())) errors.email = 'Enter a valid email address.'
  if (form.phone.trim() && !isPhone(form.phone)) errors.phone = 'Enter a valid phone number.'
  validatePassword(form.password, form.passwordConfirmation)
  if (!form.acceptTerms) errors.accept_terms = L('Please accept the Terms of Use to continue.', 'من فضلك وافقي على شروط الاستخدام للمتابعة.')

  return Object.keys(errors).length === 0
}

function applyApiError(error) {
  Object.keys(errors).forEach((key) => delete errors[key])
  const response = error?.response?.data

  if (response?.errors && typeof response.errors === 'object') {
    Object.entries(response.errors).forEach(([field, messages]) => {
      errors[field] = Array.isArray(messages) ? messages[0] : String(messages)
    })
  }

  if (!error?.response) {
    serverError.value = 'We could not reach the server. Check your connection and try again.'
  } else {
    serverError.value = response?.message || 'The request could not be completed.'
  }
}

function canUseOfflineDemo(error) {
  return demoAuthEnabled && !error?.response
}

function deviceName() {
  const platform = navigator.userAgentData?.platform || navigator.platform || 'browser'
  return `Farahna web · ${platform}`.slice(0, 80)
}

function developmentCode(response) {
  return demoAuthEnabled ? response?.dev_code || '' : ''
}

function newOfflineDemoCode() {
  if (!demoAuthEnabled) return ''
  const random = crypto.getRandomValues(new Uint32Array(1))[0]
  return String(100000 + (random % 900000))
}

function nameFromLogin(value) {
  const source = value.includes('@') ? value.split('@')[0] : 'Guest'
  return source.replace(/[._-]/g, ' ').replace(/\b\w/g, (character) => character.toUpperCase())
}

function roleFromLogin(value) {
  if (/vendor/i.test(value)) return 'vendor'
  if (/admin|pr/i.test(value)) return 'admin'
  return 'customer'
}

function safeRedirect() {
  const redirect = route.query.redirect
  if (typeof redirect !== 'string' || !redirect.startsWith('/') || redirect.startsWith('//')) return null
  return router.resolve(redirect).matched.length ? redirect : null
}

async function finishAuthentication(response) {
  auth.acceptAuthResponse(response)
  await router.replace(safeRedirect() || auth.homeRoute)
}

async function finishDemoAuthentication(user) {
  if (!auth.setDemoAuth(user)) return
  await router.replace(safeRedirect() || auth.homeRoute)
}

async function submit() {
  if (!validateCredentials()) return
  loading.value = true

  try {
    if (mode.value === 'signin') {
      const response = await authLogin({
        login: form.login.trim(),
        password: form.password,
        device_name: deviceName(),
      })
      await finishAuthentication(response)
      return
    }

    pending.name = form.name.trim()
    pending.role = form.role
    emailOtp.email = form.email.trim()
    emailOtp.demo = false
    const response = await authRegister({
      name: pending.name,
      email: emailOtp.email,
      phone: form.phone.trim() || null,
      password: form.password,
      password_confirmation: form.passwordConfirmation,
      role: form.role,
      accept_terms: form.acceptTerms,
    })
    emailOtp.devCode = developmentCode(response)
    emailOtp.info = emailOtp.devCode
      ? `Development code: ${emailOtp.devCode}`
      : response.message || 'We emailed you a 6-digit verification code.'
    switchMode('verify-email')
  } catch (error) {
    if (canUseOfflineDemo(error)) {
      if (mode.value === 'signin') {
        await finishDemoAuthentication({
          name: nameFromLogin(form.login),
          email: form.login.includes('@') ? form.login.trim() : null,
          phone: form.login.includes('@') ? null : form.login.trim(),
          role: roleFromLogin(form.login),
          capabilities: [],
        })
      } else {
        emailOtp.email = form.email.trim()
        emailOtp.devCode = newOfflineDemoCode()
        emailOtp.info = `Offline development demo — use code ${emailOtp.devCode}.`
        emailOtp.demo = true
        pending.name = form.name.trim()
        pending.role = form.role
        switchMode('verify-email')
      }
    } else if (
      mode.value === 'signin'
      && error?.response?.data?.error_code === 'EMAIL_VERIFICATION_REQUIRED'
      && isEmail(form.login.trim())
    ) {
      emailOtp.email = form.login.trim()
      emailOtp.code = ''
      emailOtp.devCode = ''
      emailOtp.demo = false
      pending.name = nameFromLogin(form.login)
      switchMode('verify-email')
      emailOtp.info = 'Your email still needs verification. Request a new code below.'
    } else {
      applyApiError(error)
    }
  } finally {
    loading.value = false
  }
}

async function submitEmailOtp() {
  clearFeedback()
  if (!/^\d{6}$/.test(emailOtp.code)) {
    errors.code = 'Enter the 6-digit code.'
    return
  }

  if (emailOtp.demo) {
    if (demoAuthEnabled && emailOtp.code === emailOtp.devCode) {
      await finishDemoAuthentication({
        name: pending.name,
        email: emailOtp.email,
        phone: form.phone.trim() || null,
        role: pending.role,
        capabilities: [],
      })
    } else {
      serverError.value = 'Invalid or expired code.'
    }
    return
  }

  loading.value = true
  try {
    const response = await authVerifyEmail({
      email: emailOtp.email,
      code: emailOtp.code,
      device_name: deviceName(),
    })
    await finishAuthentication(response)
  } catch (error) {
    applyApiError(error)
  } finally {
    loading.value = false
  }
}

async function resendEmailVerification() {
  clearFeedback()
  emailOtp.resending = true
  emailOtp.demo = false

  try {
    const response = await authResendEmailVerification({ email: emailOtp.email })
    emailOtp.devCode = developmentCode(response)
    emailOtp.info = emailOtp.devCode
      ? `Development code: ${emailOtp.devCode}`
      : response.message || 'If the address is eligible, a new code has been sent.'
  } catch (error) {
    if (canUseOfflineDemo(error)) {
      emailOtp.devCode = newOfflineDemoCode()
      emailOtp.info = `Offline development demo — use code ${emailOtp.devCode}.`
      emailOtp.demo = true
    } else {
      applyApiError(error)
    }
  } finally {
    emailOtp.resending = false
  }
}

async function requestOtp() {
  clearFeedback()
  if (!isPhone(otp.phone)) {
    errors.phone = 'Enter a valid phone number.'
    return
  }

  otp.sending = true
  otp.demo = false
  try {
    const response = await authOtpRequest({ phone: otp.phone, channel: otp.channel })
    otp.devCode = developmentCode(response)
    otp.info = otp.devCode ? `Development code: ${otp.devCode}` : response.message || 'Code sent — check your phone.'
    otp.step = 'code'
  } catch (error) {
    if (canUseOfflineDemo(error)) {
      otp.devCode = newOfflineDemoCode()
      otp.info = `Offline development demo — use code ${otp.devCode}.`
      otp.demo = true
      otp.step = 'code'
    } else {
      applyApiError(error)
    }
  } finally {
    otp.sending = false
  }
}

async function verifyOtp() {
  clearFeedback()
  if (!/^\d{6}$/.test(otp.code)) {
    errors.code = 'Enter the 6-digit code.'
    return
  }

  if (otp.demo) {
    if (demoAuthEnabled && otp.code === otp.devCode) {
      await finishDemoAuthentication({ name: 'Guest', phone: otp.phone, role: 'customer', capabilities: [] })
    } else {
      serverError.value = 'Invalid or expired code.'
    }
    return
  }

  loading.value = true
  try {
    const response = await authOtpVerify({
      phone: otp.phone,
      accept_terms: true,
      code: otp.code,
      device_name: deviceName(),
    })
    await finishAuthentication(response)
  } catch (error) {
    applyApiError(error)
  } finally {
    loading.value = false
  }
}

function openForgotPassword() {
  recovery.email = form.login.includes('@') ? form.login.trim() : form.email.trim()
  switchMode('forgot')
}

async function requestPasswordReset() {
  clearFeedback()
  if (!isEmail(recovery.email.trim())) {
    errors.email = 'Enter a valid email address.'
    return
  }

  loading.value = true
  recovery.demo = false
  try {
    const response = await authForgotPassword({ email: recovery.email.trim() })
    recovery.devCode = developmentCode(response)
    recovery.info = recovery.devCode
      ? `Development code: ${recovery.devCode}`
      : response.message || 'If an account exists, a reset code has been sent.'
    switchMode('reset')
  } catch (error) {
    if (canUseOfflineDemo(error)) {
      recovery.devCode = newOfflineDemoCode()
      recovery.info = `Offline development demo — use code ${recovery.devCode}.`
      recovery.demo = true
      switchMode('reset')
    } else {
      applyApiError(error)
    }
  } finally {
    loading.value = false
  }
}

async function resetPassword() {
  clearFeedback()
  if (!/^\d{6}$/.test(recovery.code)) errors.code = 'Enter the 6-digit code.'
  validatePassword(recovery.password, recovery.passwordConfirmation)
  if (Object.keys(errors).length) return

  if (recovery.demo) {
    if (!demoAuthEnabled || recovery.code !== recovery.devCode) {
      serverError.value = 'Invalid or expired code.'
      return
    }
    form.login = recovery.email
    form.password = ''
    switchMode('signin')
    successMessage.value = 'Demo password reset completed. Use a demo account to continue.'
    return
  }

  loading.value = true
  try {
    const response = await authResetPassword({
      email: recovery.email.trim(),
      code: recovery.code,
      password: recovery.password,
      password_confirmation: recovery.passwordConfirmation,
    })
    form.login = recovery.email.trim()
    form.password = ''
    switchMode('signin')
    successMessage.value = response.message || 'Password reset complete. Sign in with your new password.'
  } catch (error) {
    applyApiError(error)
  } finally {
    loading.value = false
  }
}

async function demoLogin(role) {
  if (!demoAuthEnabled) return
  const names = { customer: 'Mariam Hassan', vendor: 'Marassi Beach Venue', admin: 'Salma — PR' }
  await finishDemoAuthentication({
    name: names[role],
    email: `${role}@farahna.eg`,
    role,
    capabilities: role === 'admin' ? ['support.manage'] : [],
  })
}
</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-primary-50 p-4">
    <div class="w-full max-w-md rounded-lg bg-surface-100 p-6 shadow-3 sm:p-8">
      <div class="flex justify-end">
        <button type="button" class="rounded-pill border border-line-200 px-3 py-1 text-[13px] font-semibold text-ink-700 hover:border-primary-500" @click="toggleLocale">{{ locale === 'ar' ? 'English' : 'العربية' }}</button>
      </div>
      <div class="text-center">
        <RouterLink to="/" class="font-display text-[28px] font-bold text-primary-700">{{ L('Farahna', 'فرحنا') }}</RouterLink>
        <p class="mt-1 text-[14px] text-ink-500">{{ subtitle }}</p>
      </div>

      <div v-if="mode === 'signin' || mode === 'register'" class="mt-6 grid grid-cols-2 rounded-pill bg-primary-50 p-1 text-[14px] font-semibold">
        <button type="button" @click="switchMode('signin')" :class="mode === 'signin' ? 'rounded-pill bg-surface-100 py-2 text-primary-700 shadow-1' : 'py-2 text-ink-500'">{{ L('Sign in', 'تسجيل الدخول') }}</button>
        <button type="button" @click="switchMode('register')" :class="mode === 'register' ? 'rounded-pill bg-surface-100 py-2 text-primary-700 shadow-1' : 'py-2 text-ink-500'">{{ L('Create account', 'حساب جديد') }}</button>
      </div>

      <p v-if="serverError" role="alert" class="mt-4 rounded-sm bg-danger/10 px-3 py-2 text-[13px] text-danger">{{ serverError }}</p>
      <p v-if="successMessage" role="status" class="mt-4 rounded-sm bg-success/10 px-3 py-2 text-[13px] text-success">{{ successMessage }}</p>

      <form v-if="mode === 'signin' || mode === 'register'" class="mt-6 space-y-3" novalidate @submit.prevent="submit">
        <div v-if="mode === 'register'">
          <label for="auth-name" class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Full name', 'الاسم بالكامل') }}</label>
          <input id="auth-name" v-model="form.name" autocomplete="name" class="w-full rounded-sm border px-3 py-2.5" :class="errors.name ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.name" class="mt-1 text-[12px] text-danger">{{ errors.name }}</p>
        </div>

        <div v-if="mode === 'signin'">
          <label for="auth-login" class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Email or Egyptian phone', 'الإيميل أو رقم الموبايل') }}</label>
          <input id="auth-login" v-model="form.login" dir="ltr" autocomplete="username" class="w-full rounded-sm border px-3 py-2.5" :class="errors.login ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.login" class="mt-1 text-[12px] text-danger">{{ errors.login }}</p>
        </div>

        <div v-else>
          <label for="auth-email" class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Email', 'الإيميل') }}</label>
          <input id="auth-email" v-model="form.email" dir="ltr" type="email" autocomplete="email" class="w-full rounded-sm border px-3 py-2.5" :class="errors.email ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.email" class="mt-1 text-[12px] text-danger">{{ errors.email }}</p>
        </div>

        <div v-if="mode === 'register'">
          <label for="auth-phone" class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Phone', 'الموبايل') }} <span class="font-normal">{{ L('(optional)', '(اختياري)') }}</span></label>
          <input id="auth-phone" v-model="form.phone" type="tel" dir="ltr" inputmode="tel" autocomplete="tel" placeholder="+20 100 123 4567" class="w-full rounded-sm border px-3 py-2.5" :class="errors.phone ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.phone" class="mt-1 text-[12px] text-danger">{{ errors.phone }}</p>
        </div>

        <div>
          <label for="auth-password" class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Password', 'كلمة السر') }}</label>
          <input id="auth-password" v-model="form.password" type="password" :autocomplete="mode === 'register' ? 'new-password' : 'current-password'" class="w-full rounded-sm border px-3 py-2.5" :class="errors.password ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.password" class="mt-1 text-[12px] text-danger">{{ errors.password }}</p>
        </div>

        <div v-if="mode === 'register'">
          <label for="auth-password-confirmation" class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Confirm password', 'تأكيد كلمة السر') }}</label>
          <input id="auth-password-confirmation" v-model="form.passwordConfirmation" type="password" autocomplete="new-password" class="w-full rounded-sm border px-3 py-2.5" :class="errors.password_confirmation ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.password_confirmation" class="mt-1 text-[12px] text-danger">{{ errors.password_confirmation }}</p>
        </div>

        <div v-if="mode === 'register'">
          <span class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('I am registering as', 'بسجّل كـ') }}</span>
          <div class="grid grid-cols-2 gap-2">
            <button type="button" @click="form.role = 'customer'" :class="['rounded-sm border py-2 text-[14px] font-semibold', form.role === 'customer' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-line-200 text-ink-500']">{{ L('Couple / Customer', 'عروسة / عريس') }}</button>
            <button type="button" @click="form.role = 'vendor'" :class="['rounded-sm border py-2 text-[14px] font-semibold', form.role === 'vendor' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-line-200 text-ink-500']">{{ L('Vendor', 'مورّد') }}</button>
          </div>
        </div>

        <div v-if="mode === 'register'">
          <label class="flex items-start gap-2 text-[13px] text-ink-700">
            <input id="auth-accept-terms" v-model="form.acceptTerms" type="checkbox" class="mt-0.5 h-4 w-4 shrink-0 accent-primary-700" />
            <span>{{ L('I agree to the', 'أوافق على') }} <RouterLink to="/terms" target="_blank" class="font-semibold text-primary-700 underline">{{ L('Terms of Use', 'شروط الاستخدام') }}</RouterLink> {{ L('and have read the', 'واطّلعت على') }} <RouterLink to="/privacy" target="_blank" class="font-semibold text-primary-700 underline">{{ L('Privacy Policy', 'سياسة الخصوصية') }}</RouterLink>.</span>
          </label>
          <p v-if="errors.accept_terms" class="mt-1 text-[12px] text-danger">{{ errors.accept_terms }}</p>
        </div>

        <button v-if="mode === 'signin'" type="button" class="block w-full text-end text-[12px] font-semibold text-primary-700 hover:text-primary-900" @click="openForgotPassword">{{ L('Forgot password?', 'نسيتي كلمة السر؟') }}</button>
        <BaseButton type="submit" block :loading="loading">{{ mode === 'signin' ? L('Sign in', 'تسجيل الدخول') : L('Create account', 'إنشاء الحساب') }}</BaseButton>
        <button type="button" class="block w-full pt-1 text-center text-[13px] font-semibold text-primary-700 hover:text-primary-900" @click="switchMode('phone')">{{ L('Sign in with phone (OTP) instead', 'الدخول بكود على الموبايل') }}</button>
      </form>

      <div v-else-if="mode === 'phone'" class="mt-6 space-y-3">
        <div v-if="otp.step === 'phone'">
          <label for="otp-phone" class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Phone number', 'رقم الموبايل') }}</label>
          <input id="otp-phone" v-model="otp.phone" type="tel" dir="ltr" inputmode="tel" autocomplete="tel" placeholder="+20 100 123 4567" class="w-full rounded-sm border px-3 py-2.5" :class="errors.phone ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.phone" class="mt-1 text-[12px] text-danger">{{ errors.phone }}</p>
          <div class="mt-2 grid grid-cols-2 gap-2">
            <button type="button" @click="otp.channel = 'sms'" :class="['rounded-sm border py-2 text-[13px] font-semibold', otp.channel === 'sms' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-line-200 text-ink-500']">SMS</button>
            <button type="button" @click="otp.channel = 'whatsapp'" :class="['rounded-sm border py-2 text-[13px] font-semibold', otp.channel === 'whatsapp' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-line-200 text-ink-500']">WhatsApp</button>
          </div>
          <BaseButton type="button" block class="mt-3" :loading="otp.sending" @click="requestOtp">{{ L('Send code', 'ابعتي الكود') }}</BaseButton>
          <p class="mt-2 text-center text-[12px] text-ink-500">{{ L('By continuing you agree to the', 'بالمتابعة أنتِ موافقة على') }} <RouterLink to="/terms" target="_blank" class="font-semibold text-primary-700 underline">{{ L('Terms of Use', 'شروط الاستخدام') }}</RouterLink> {{ L('and', 'و') }} <RouterLink to="/privacy" target="_blank" class="font-semibold text-primary-700 underline">{{ L('Privacy Policy', 'سياسة الخصوصية') }}</RouterLink>.</p>
        </div>

        <div v-else class="space-y-3">
          <p class="text-[13px] text-ink-500">Enter the 6-digit code sent to <span class="font-semibold text-ink-900">{{ otp.phone }}</span>.</p>
          <p v-if="otp.info" class="rounded-sm bg-primary-50 px-3 py-2 text-[12px] font-semibold text-primary-700">{{ otp.info }}</p>
          <input v-model="otp.code" aria-label="One-time code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="••••••" class="w-full rounded-sm border px-3 py-2.5 text-center text-[20px] tracking-[0.5em]" :class="errors.code ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.code" class="text-[12px] text-danger">{{ errors.code }}</p>
          <BaseButton type="button" block :loading="loading" @click="verifyOtp">{{ L('Verify & continue', 'تأكيد ومتابعة') }}</BaseButton>
          <button type="button" class="block w-full text-center text-[13px] font-semibold text-primary-700 hover:text-primary-900" :disabled="otp.sending" @click="requestOtp">{{ L('Resend code', 'إعادة إرسال الكود') }}</button>
          <button type="button" class="block w-full text-center text-[13px] font-semibold text-ink-500 hover:text-primary-700" @click="otp.step = 'phone'; otp.code = ''; clearFeedback()">{{ L('Change number', 'تغيير الرقم') }}</button>
        </div>

        <button type="button" class="block w-full pt-1 text-center text-[13px] font-semibold text-primary-700 hover:text-primary-900" @click="switchMode('signin')">{{ L('← Back to email sign in', '← الرجوع للدخول بالإيميل') }}</button>
      </div>

      <div v-else-if="mode === 'verify-email'" class="mt-6 space-y-3">
        <p class="text-[13px] text-ink-500">Enter the 6-digit code sent to <span class="font-semibold text-ink-900">{{ emailOtp.email }}</span>.</p>
        <p v-if="emailOtp.info" class="rounded-sm bg-primary-50 px-3 py-2 text-[12px] font-semibold text-primary-700">{{ emailOtp.info }}</p>
        <input v-model="emailOtp.code" aria-label="Email verification code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="••••••" class="w-full rounded-sm border px-3 py-2.5 text-center text-[20px] tracking-[0.5em]" :class="errors.code ? 'border-danger' : 'border-line-200'" />
        <p v-if="errors.code" class="text-[12px] text-danger">{{ errors.code }}</p>
        <BaseButton type="button" block :loading="loading" @click="submitEmailOtp">Verify &amp; finish</BaseButton>
        <button type="button" class="block w-full text-center text-[13px] font-semibold text-primary-700 hover:text-primary-900" :disabled="emailOtp.resending" @click="resendEmailVerification">{{ emailOtp.resending ? 'Sending…' : 'Resend verification code' }}</button>
        <button type="button" class="block w-full text-center text-[13px] font-semibold text-ink-500 hover:text-primary-700" @click="switchMode('register')">← Change registration details</button>
      </div>

      <form v-else-if="mode === 'forgot'" class="mt-6 space-y-3" novalidate @submit.prevent="requestPasswordReset">
        <p class="text-[13px] text-ink-500">Enter your account email. The response stays intentionally generic to protect account privacy.</p>
        <div>
          <label for="recovery-email" class="mb-1 block text-[12px] font-semibold text-ink-500">{{ L('Email', 'الإيميل') }}</label>
          <input id="recovery-email" v-model="recovery.email" type="email" autocomplete="email" class="w-full rounded-sm border px-3 py-2.5" :class="errors.email ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.email" class="mt-1 text-[12px] text-danger">{{ errors.email }}</p>
        </div>
        <BaseButton type="submit" block :loading="loading">{{ L('Send reset code', 'ابعتي كود الاسترجاع') }}</BaseButton>
        <button type="button" class="block w-full text-center text-[13px] font-semibold text-ink-500 hover:text-primary-700" @click="switchMode('signin')">{{ L('← Back to sign in', '← الرجوع لتسجيل الدخول') }}</button>
      </form>

      <form v-else-if="mode === 'reset'" class="mt-6 space-y-3" novalidate @submit.prevent="resetPassword">
        <p class="text-[13px] text-ink-500">Enter the reset code sent to <span class="font-semibold text-ink-900">{{ recovery.email }}</span>.</p>
        <p v-if="recovery.info" class="rounded-sm bg-primary-50 px-3 py-2 text-[12px] font-semibold text-primary-700">{{ recovery.info }}</p>
        <div>
          <label for="reset-code" class="mb-1 block text-[12px] font-semibold text-ink-500">Reset code</label>
          <input id="reset-code" v-model="recovery.code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="w-full rounded-sm border px-3 py-2.5 text-center tracking-[0.35em]" :class="errors.code ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.code" class="mt-1 text-[12px] text-danger">{{ errors.code }}</p>
        </div>
        <div>
          <label for="reset-password" class="mb-1 block text-[12px] font-semibold text-ink-500">New password</label>
          <input id="reset-password" v-model="recovery.password" type="password" autocomplete="new-password" class="w-full rounded-sm border px-3 py-2.5" :class="errors.password ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.password" class="mt-1 text-[12px] text-danger">{{ errors.password }}</p>
        </div>
        <div>
          <label for="reset-password-confirmation" class="mb-1 block text-[12px] font-semibold text-ink-500">Confirm new password</label>
          <input id="reset-password-confirmation" v-model="recovery.passwordConfirmation" type="password" autocomplete="new-password" class="w-full rounded-sm border px-3 py-2.5" :class="errors.password_confirmation ? 'border-danger' : 'border-line-200'" />
          <p v-if="errors.password_confirmation" class="mt-1 text-[12px] text-danger">{{ errors.password_confirmation }}</p>
        </div>
        <BaseButton type="submit" block :loading="loading">{{ L('Reset password', 'تغيير كلمة السر') }}</BaseButton>
        <button type="button" class="block w-full text-center text-[13px] font-semibold text-primary-700 hover:text-primary-900" @click="requestPasswordReset">Resend reset code</button>
        <button type="button" class="block w-full text-center text-[13px] font-semibold text-ink-500 hover:text-primary-700" @click="switchMode('signin')">{{ L('← Back to sign in', '← الرجوع لتسجيل الدخول') }}</button>
      </form>

      <div v-if="demoAuthEnabled" class="mt-6 border-t border-line-200 pt-4">
        <p class="mb-2 text-center text-[12px] font-semibold uppercase tracking-wide text-ink-300">Development demo accounts</p>
        <div class="grid grid-cols-3 gap-2">
          <button type="button" @click="demoLogin('customer')" class="rounded-sm border border-line-200 py-2 text-[13px] font-semibold text-ink-700 hover:bg-surface-50">Customer</button>
          <button type="button" @click="demoLogin('vendor')" class="rounded-sm border border-line-200 py-2 text-[13px] font-semibold text-ink-700 hover:bg-surface-50">Vendor</button>
          <button type="button" @click="demoLogin('admin')" class="rounded-sm border border-line-200 py-2 text-[13px] font-semibold text-ink-700 hover:bg-surface-50">Admin</button>
        </div>
        <p class="mt-2 text-center text-[11px] text-ink-300">Only available when the explicit development demo flag is enabled.</p>
      </div>
    </div>
  </div>
</template>
