<script setup>
import { useL } from '@/i18n'

const L = useL()
const steps = [
  ['1', ['Discover', 'اكتشفي'], ['Search by district and budget, and compare verified vendors.', 'دوّري بالحي والميزانية وقارني بين موردين موثّقين.']],
  ['2', ['Inquire', 'استفسري'], ['Send your date and guest count, and get a quote.', 'ابعتي التاريخ وعدد المعازيم واستلمي عرض سعر.']],
  ['3', ['Celebrate', 'احتفلي'], ['Confirm your booking with a protected deposit and enjoy the day.', 'أكّدي الحجز بعربون محمي واستمتعي بيومك.']],
]
</script>

<template>
  <section>
    <h2 class="text-h2 font-semibold text-ink-900">{{ L('How Farahna works', 'فرحنا بتشتغل إزاي') }}</h2>
    <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-3">
      <div v-for="s in steps" :key="s[0]" class="flex gap-4">
        <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-pill bg-primary-700 font-display text-h3 font-bold text-white">{{ s[0] }}</div>
        <div>
          <h3 class="text-h4 font-semibold text-ink-900">{{ L(s[1][0], s[1][1]) }}</h3>
          <p class="mt-1 text-[14px] text-ink-500">{{ L(s[2][0], s[2][1]) }}</p>
        </div>
      </div>
    </div>
  </section>
</template>
