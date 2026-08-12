<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import SvgIcon from '@/components/ui/SvgIcon.vue'

const router = useRouter()
const { locale } = useI18n()
const q = ref('')
const go = () => router.push({ path: '/halls', query: q.value ? { q: q.value } : {} })

const cats = [
  { to: '/halls', icon: 'hall', en: 'Wedding halls', ar: 'قاعات الأفراح' },
  { to: '/photographers', icon: 'camera', en: 'Photographers', ar: 'مصوّرون' },
  { to: '/dress-stores', icon: 'dress', en: 'Wedding dresses', ar: 'فساتين الزفاف' },
  { to: '/makeup', icon: 'makeup', en: 'Makeup artists', ar: 'خبيرات تجميل' },
]
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
</script>

<template>
  <section class="py-10 text-center sm:py-14">
    <h1 class="mx-auto max-w-3xl font-display font-medium leading-[1.08] text-ink-900"
        style="font-size: clamp(2.2rem, 5vw, 3.4rem);">
      {{ L('Plan the wedding, beautifully', 'نخطّط لفرحكم بكل تفصيل جميل') }}
    </h1>

    <form @submit.prevent="go"
      class="mx-auto mt-7 flex max-w-xl items-center gap-3 rounded-pill border border-line-200 bg-surface-100 py-1.5 pe-1.5 ps-5 shadow-2 focus-within:border-primary-500">
      <SvgIcon name="search" :size="20" class="text-ink-300" />
      <input v-model="q" :placeholder="L('Search venues, artists, districts…', 'ابحثي عن قاعة، مصوّر، حي…')"
        class="flex-1 bg-transparent py-2 text-[1rem] text-ink-900 outline-none placeholder:text-ink-300" />
      <button type="submit"
        class="rounded-pill bg-primary-700 px-5 py-2.5 text-[14px] font-semibold text-white transition hover:bg-primary-900">
        {{ L('Search', 'ابحثي') }}
      </button>
    </form>

    <div class="mt-6 flex flex-wrap justify-center gap-2.5">
      <RouterLink v-for="c in cats" :key="c.to" :to="c.to"
        class="inline-flex items-center gap-2 rounded-pill border border-line-200 bg-surface-100 px-4 py-2.5 text-[14px] font-semibold text-ink-500 transition hover:-translate-y-0.5 hover:border-primary-500 hover:text-primary-700">
        <SvgIcon :name="c.icon" :size="17" />{{ L(c.en, c.ar) }}
      </RouterLink>
    </div>
  </section>
</template>
