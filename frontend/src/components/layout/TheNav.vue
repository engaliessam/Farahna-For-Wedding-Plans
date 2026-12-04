<script setup>
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { setLocale } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import { useCompareStore } from '@/stores/compare'
import SvgIcon from '@/components/ui/SvgIcon.vue'
import NotificationBell from '@/components/layout/NotificationBell.vue'

const { locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const compare = useCompareStore()
const menuOpen = ref(false)
const toggle = () => setLocale(locale.value === 'ar' ? 'en' : 'ar')
const logout = async () => {
  menuOpen.value = false
  await auth.logout()
  await router.replace('/')
}
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
const roleLabel = () => ({
  customer: L('My account', 'حسابي'),
  vendor: L('Vendor console', 'لوحة المورّد'),
  admin: L('Admin', 'الإدارة'),
  pr_agent: L('Admin', 'الإدارة'),
}[auth.role] || L('Account', 'الحساب'))

// Close the phone menu after any navigation.
watch(() => route.fullPath, () => { menuOpen.value = false })
</script>

<template>
  <header class="sticky top-0 z-40 border-b border-line-200 bg-surface-050/90 backdrop-blur-md">
    <div class="mx-auto flex max-w-[1240px] items-center gap-2 px-4 py-3 sm:gap-5 sm:px-5 sm:py-3.5">
      <RouterLink to="/" class="flex min-w-0 shrink items-center gap-2">
        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-pill text-white shadow-1 sm:h-9 sm:w-9"
          style="background: linear-gradient(135deg, var(--color-primary-500), var(--color-primary-700));">
          <SvgIcon name="heart" :size="17" />
        </span>
        <span class="truncate font-display text-[1.35rem] font-semibold text-ink-900 sm:text-[1.6rem]">{{ L('Farahna', 'فرحنا') }}</span>
      </RouterLink>

      <!-- desktop links -->
      <nav class="hidden items-center gap-1 sm:flex">
        <RouterLink to="/halls"
          class="rounded-pill px-3.5 py-2 text-[14px] font-semibold text-ink-500 hover:bg-primary-050 hover:text-ink-900">
          {{ L('Discover', 'اكتشفي') }}
        </RouterLink>
        <RouterLink to="/planner"
          class="rounded-pill px-3.5 py-2 text-[14px] font-semibold text-ink-500 hover:bg-primary-050 hover:text-ink-900">
          {{ L('Plan my wedding', 'خطّطي فرحك') }}
        </RouterLink>
        <RouterLink to="/compare"
          class="flex items-center gap-1.5 rounded-pill px-3.5 py-2 text-[14px] font-semibold text-ink-500 hover:bg-primary-050 hover:text-ink-900">
          {{ L('Compare', 'قارني') }}
          <span v-if="compare.count"
            class="grid min-w-[19px] place-items-center rounded-pill bg-primary-500 px-1.5 text-[12px] font-bold text-white">{{ compare.count }}</span>
        </RouterLink>
        <RouterLink to="/for-vendors"
          class="rounded-pill px-3.5 py-2 text-[14px] font-semibold text-ink-500 hover:bg-primary-050 hover:text-ink-900">
          {{ L('For vendors', 'للموردين') }}
        </RouterLink>
      </nav>

      <div class="ms-auto flex shrink-0 items-center gap-2 text-[14px] sm:gap-3">
        <template v-if="auth.isAuthenticated">
          <NotificationBell />
          <RouterLink :to="auth.homeRoute" class="hidden font-semibold text-primary-700 hover:text-primary-900 sm:inline">{{ roleLabel() }}</RouterLink>
          <button :disabled="auth.loggingOut" @click="logout" class="hidden font-semibold text-ink-500 hover:text-danger disabled:opacity-50 sm:inline">{{ auth.loggingOut ? L('Logging out…', 'جارٍ تسجيل الخروج…') : L('Log out', 'تسجيل الخروج') }}</button>
          <div class="hidden h-8 w-8 place-items-center rounded-pill bg-primary-700 text-[13px] font-semibold text-white sm:grid">{{ (auth.user?.name || '?').charAt(0) }}</div>
        </template>
        <RouterLink v-else to="/login"
          class="whitespace-nowrap rounded-pill bg-primary-700 px-3 py-1.5 font-semibold text-white transition hover:bg-primary-900 sm:px-4 sm:py-2">
          {{ L('Sign in', 'تسجيل الدخول') }}
        </RouterLink>

        <button @click="toggle" :aria-label="locale === 'ar' ? 'Switch to English' : 'التبديل إلى العربية'"
          class="flex items-center gap-1.5 rounded-pill border border-line-200 bg-surface-100 px-2.5 py-1.5 font-semibold text-ink-700 hover:border-primary-500 hover:text-primary-700 sm:px-3">
          <SvgIcon name="globe" :size="15" class="hidden sm:block" /><span class="sm:hidden">{{ locale === 'ar' ? 'EN' : 'ع' }}</span><span class="hidden sm:inline">{{ locale === 'ar' ? 'EN' : 'العربية' }}</span>
        </button>

        <!-- phone menu button -->
        <button class="relative grid h-9 w-9 place-items-center rounded-pill border border-line-200 bg-surface-100 text-ink-700 sm:hidden"
          :aria-expanded="menuOpen" aria-controls="mobile-menu" :aria-label="L('Menu', 'القائمة')" @click="menuOpen = !menuOpen">
          <SvgIcon :name="menuOpen ? 'x' : 'menu'" :size="18" />
          <span v-if="compare.count && !menuOpen" class="absolute -top-1 grid min-w-[17px] place-items-center rounded-pill bg-primary-500 px-1 text-[11px] font-bold text-white" style="inset-inline-end: -4px;">{{ compare.count }}</span>
        </button>
      </div>
    </div>

    <!-- phone menu -->
    <nav v-if="menuOpen" id="mobile-menu" class="border-t border-line-200 bg-surface-050 px-4 pb-4 pt-2 sm:hidden">
      <RouterLink to="/halls" class="block rounded-md px-3 py-3 font-semibold text-ink-700 hover:bg-primary-050">{{ L('Discover vendors', 'اكتشفي الموردين') }}</RouterLink>
      <RouterLink to="/planner" class="block rounded-md px-3 py-3 font-semibold text-ink-700 hover:bg-primary-050">{{ L('Plan my wedding', 'خطّطي فرحك') }}</RouterLink>
      <RouterLink to="/compare" class="flex items-center justify-between rounded-md px-3 py-3 font-semibold text-ink-700 hover:bg-primary-050">
        {{ L('Compare', 'قارني') }}
        <span v-if="compare.count" class="grid min-w-[19px] place-items-center rounded-pill bg-primary-500 px-1.5 text-[12px] font-bold text-white">{{ compare.count }}</span>
      </RouterLink>
      <RouterLink to="/for-vendors" class="block rounded-md px-3 py-3 font-semibold text-ink-700 hover:bg-primary-050">{{ L('List your business', 'سجّلي نشاطك') }}</RouterLink>
      <template v-if="auth.isAuthenticated">
        <RouterLink :to="auth.homeRoute" class="block rounded-md px-3 py-3 font-semibold text-primary-700 hover:bg-primary-050">{{ roleLabel() }}</RouterLink>
        <button :disabled="auth.loggingOut" @click="logout" class="block w-full rounded-md px-3 py-3 text-start font-semibold text-ink-500 hover:bg-primary-050 disabled:opacity-50">{{ L('Log out', 'تسجيل الخروج') }}</button>
      </template>
    </nav>
  </header>
</template>
