<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { setLocale } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import NotificationBell from '@/components/layout/NotificationBell.vue'

const props = defineProps({
  brand: { type: String, default: 'Farahna' },
  role: { type: String, default: 'Vendor' },
  roleAr: { type: String, default: '' },
  // [{ label, labelAr?, key?, active? }] — `label` (English) stays the section id;
  // `labelAr` is only what Arabic readers see.
  nav: { type: Array, required: true },
})
const route = useRoute()
const sectionOf = (item) => item.key || item.label.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '')
const selectedFromRoute = () => props.nav.find((item) => sectionOf(item) === route.query.section)?.label
const active = ref(selectedFromRoute() || props.nav.find((n) => n.active)?.label || props.nav[0].label)
const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
const shown = (item) => (locale.value === 'ar' && item.labelAr) || item.label
const activeItem = computed(() => props.nav.find((n) => n.label === active.value))
const router = useRouter()
const auth = useAuthStore()
const toggle = () => setLocale(locale.value === 'ar' ? 'en' : 'ar')
const logout = async () => {
  await auth.logout()
  await router.replace('/login')
}
const select = (item) => {
  active.value = item.label
  router.replace({ query: { ...route.query, section: sectionOf(item), conversation: undefined } })
}
watch(() => route.query.section, () => {
  const selected = selectedFromRoute()
  if (selected) active.value = selected
})
</script>

<template>
  <div class="flex min-h-screen bg-surface-50">
    <!-- sidebar -->
    <aside class="hidden w-60 shrink-0 flex-col border-e border-line-200 bg-surface-100 lg:flex">
      <div class="flex items-center gap-2 border-b border-line-200 px-5 py-4">
        <RouterLink to="/" class="font-display text-h3 font-bold text-primary-700">{{ L(brand, 'فرحنا') }}</RouterLink>
      </div>
      <p class="px-5 pt-4 text-[11px] font-semibold uppercase tracking-wide text-ink-300">{{ L(role, roleAr || role) }}</p>
      <nav class="flex-1 space-y-1 p-3">
        <button v-for="n in nav" :key="n.label" @click="select(n)"
          class="block w-full rounded-sm px-3 py-2 text-start text-[14px] font-medium transition"
          :class="active === n.label ? 'bg-primary-100 text-primary-700' : 'text-ink-700 hover:bg-surface-50'">
          {{ shown(n) }}
        </button>
      </nav>
      <div class="border-t border-line-200 p-3">
        <RouterLink to="/" class="block rounded-sm px-3 py-2 text-[13px] font-medium text-ink-500 hover:bg-surface-50">{{ L('← Back to site', 'الرجوع للموقع →') }}</RouterLink>
      </div>
    </aside>

    <!-- content -->
    <div class="flex min-w-0 flex-1 flex-col">
      <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 bg-surface-100 px-4 py-3 sm:px-6 sm:py-4">
        <div class="flex min-w-0 items-center gap-3">
          <RouterLink to="/" class="font-display text-[1.2rem] font-bold text-primary-700 lg:hidden">{{ L(brand, 'فرحنا') }}</RouterLink>
          <h1 class="truncate text-h3 font-semibold text-ink-900">{{ activeItem ? shown(activeItem) : active }}</h1>
        </div>
        <div class="flex items-center gap-2 sm:gap-3">
          <NotificationBell />
          <span class="hidden text-[13px] text-ink-500 sm:inline">{{ auth.user?.name }}</span>
          <button @click="toggle" class="rounded-pill border border-line-200 px-3 py-1 text-[13px] font-semibold text-primary-700">
            {{ locale === 'ar' ? 'EN' : 'ع' }}
          </button>
          <button :disabled="auth.loggingOut" @click="logout" class="rounded-pill border border-line-200 px-3 py-1 text-[13px] font-semibold text-ink-600 hover:border-danger hover:text-danger disabled:opacity-50">{{ auth.loggingOut ? L('Logging out…', 'بنسجّل الخروج…') : L('Log out', 'خروج') }}</button>
          <div class="hidden h-9 w-9 items-center justify-center rounded-pill bg-primary-700 font-semibold text-white sm:flex">{{ (auth.user?.name || 'U').charAt(0) }}</div>
        </div>
      </header>
      <!-- phones and tablets: the sidebar is hidden, so sections scroll sideways here -->
      <nav class="flex gap-2 overflow-x-auto border-b border-line-200 bg-surface-100 px-4 py-2 lg:hidden" :aria-label="L('Sections', 'الأقسام')">
        <button v-for="n in nav" :key="n.label" @click="select(n)"
          class="shrink-0 rounded-pill px-3 py-1.5 text-[13px] font-semibold transition"
          :class="active === n.label ? 'bg-primary-500 text-white' : 'bg-surface-50 text-ink-700'">
          {{ shown(n) }}
        </button>
      </nav>
      <main class="flex-1 overflow-auto p-4 sm:p-6"><slot :active="active" /></main>
    </div>
  </div>
</template>
