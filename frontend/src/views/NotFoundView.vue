<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useL } from '@/i18n'
import SvgIcon from '@/components/ui/SvgIcon.vue'

const L = useL()
const router = useRouter()
const q = ref('')
const search = () => router.push({ path: '/halls', query: q.value ? { q: q.value } : {} })
</script>

<template>
  <section class="mx-auto max-w-xl py-16 text-center">
    <p class="font-display text-[64px] font-semibold leading-none text-primary-500">404</p>
    <h1 class="mt-4 font-display text-h2 font-semibold text-ink-900">{{ L('We couldn’t find that page', 'لم نجد هذه الصفحة') }}</h1>
    <p class="mt-2 text-ink-500">{{ L('The link may be old or mistyped. Search for a vendor or browse a category instead.', 'ربما الرابط قديم أو فيه خطأ. ابحثي عن مورّد أو تصفّحي الفئات.') }}</p>
    <form class="mx-auto mt-6 flex max-w-md items-center gap-2 rounded-pill border border-line-200 bg-surface-100 py-1.5 pe-1.5 ps-4" @submit.prevent="search">
      <SvgIcon name="search" :size="18" class="text-ink-300" />
      <input v-model="q" type="search" :placeholder="L('Search halls, districts…', 'ابحثي عن قاعة أو حي…')" class="min-w-0 flex-1 bg-transparent py-2 outline-none" />
      <button class="rounded-pill bg-primary-700 px-4 py-2 text-[14px] font-semibold text-white hover:bg-primary-900">{{ L('Search', 'ابحثي') }}</button>
    </form>
    <div class="mt-6 flex flex-wrap justify-center gap-2 text-[14px] font-semibold">
      <RouterLink to="/" class="rounded-pill border border-line-200 px-4 py-2 text-ink-700 hover:border-primary-500">{{ L('Home', 'الرئيسية') }}</RouterLink>
      <RouterLink to="/halls" class="rounded-pill border border-line-200 px-4 py-2 text-ink-700 hover:border-primary-500">{{ L('Wedding halls', 'قاعات الأفراح') }}</RouterLink>
      <RouterLink to="/photographers" class="rounded-pill border border-line-200 px-4 py-2 text-ink-700 hover:border-primary-500">{{ L('Photographers', 'المصوّرون') }}</RouterLink>
    </div>
  </section>
</template>
