<script setup>
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { setLocale } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import { useCompareStore } from '@/stores/compare'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import NotificationBell from '@/components/layout/NotificationBell.vue'

const { t, locale } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const compare = useCompareStore()
const toggle = () => setLocale(locale.value === 'ar' ? 'en' : 'ar')
const logout = () => { auth.logout(); router.push('/') }
const roleLabel = { customer: 'My account', vendor: 'Vendor console', admin: 'Admin', pr_agent: 'Admin' }
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
</script>

<template>
  <header class="sticky top-0 z-40 border-b border-line-200 bg-surface-050/80 backdrop-blur-md">
    <div class="mx-auto flex max-w-[1240px] items-center gap-5 px-5 py-3.5">
      <RouterLink to="/" class="flex items-center gap-2.5">
        <span class="grid h-9 w-9 place-items-center rounded-pill text-white shadow-1"
          style="background: linear-gradient(135deg, var(--color-primary-500), var(--color-primary-700));">
          <SvgIcon name="heart" :size="18" />
        </span>
        <span class="font-display text-[1.6rem] font-semibold text-ink-900">{{ t('app.name') }}</span>
      </RouterLink>

      <nav class="flex items-center gap-1">
        <RouterLink to="/halls"
          class="rounded-pill px-3.5 py-2 text-[14px] font-semibold text-ink-500 hover:bg-primary-050 hover:text-ink-900">
          {{ L('Discover', 'اكتشفي') }}
        </RouterLink>
        <RouterLink to="/compare"
          class="flex items-center gap-1.5 rounded-pill px-3.5 py-2 text-[14px] font-semibold text-ink-500 hover:bg-primary-050 hover:text-ink-900">
          {{ L('Compare', 'قارني') }}
          <span v-if="compare.count"
            class="grid min-w-[19px] place-items-center rounded-pill bg-primary-500 px-1.5 text-[12px] font-bold text-white">{{ compare.count }}</span>
        </RouterLink>
      </nav>

      <div class="ms-auto flex items-center gap-3 text-[14px]">
        <template v-if="auth.isAuthenticated">
          <NotificationBell />
          <RouterLink :to="auth.homeRoute" class="hidden font-semibold text-primary-700 hover:text-primary-900 sm:inline">{{ roleLabel[auth.role] || 'Account' }}</RouterLink>
          <button @click="logout" class="hidden font-semibold text-ink-500 hover:text-danger sm:inline">{{ L('Log out', 'تسجيل الخروج') }}</button>
          <div class="grid h-8 w-8 place-items-center rounded-pill bg-primary-700 text-[13px] font-semibold text-white">{{ (auth.user?.name || '?').charAt(0) }}</div>
        </template>
        <RouterLink v-else to="/login"
          class="rounded-pill bg-primary-700 px-4 py-2 font-semibold text-white transition hover:bg-primary-900">
          {{ L('Sign in', 'تسجيل الدخول') }}
        </RouterLink>

        <button @click="toggle" :aria-label="locale === 'ar' ? 'Switch to English' : 'التبديل إلى العربية'"
          class="flex items-center gap-1.5 rounded-pill border border-line-200 bg-surface-100 px-3 py-1.5 font-semibold text-ink-700 hover:border-primary-500 hover:text-primary-700">
          <SvgIcon name="globe" :size="15" />{{ locale === 'ar' ? 'EN' : 'العربية' }}
        </button>
      </div>
    </div>
  </header>
</template>
