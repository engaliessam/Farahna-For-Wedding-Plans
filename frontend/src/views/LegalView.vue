<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useL } from '@/i18n'
import { legalDocs, LEGAL_VERSION } from '@/data/legal'

const L = useL()
const route = useRoute()
const doc = computed(() => legalDocs[route.params.doc] || legalDocs.privacy)
const other = computed(() => (route.params.doc === 'terms'
  ? { to: '/privacy', label: ['Privacy Policy', 'سياسة الخصوصية'] }
  : { to: '/terms', label: ['Terms of Use', 'شروط الاستخدام'] }))
const t = (pair) => L(pair[0], pair[1])
</script>

<template>
  <article class="mx-auto max-w-3xl space-y-6 py-6">
    <header class="space-y-2">
      <h1 class="font-display text-h1 font-semibold text-ink-900">{{ t(doc.title) }}</h1>
      <p class="text-[13px] text-ink-500">{{ L('Last updated', 'آخر تحديث') }}: <span dir="ltr">{{ LEGAL_VERSION }}</span></p>
      <p class="text-[16px] leading-relaxed text-ink-700">{{ t(doc.intro) }}</p>
    </header>

    <nav class="rounded-md border border-line-200 bg-surface-100 p-4" :aria-label="L('Contents', 'المحتويات')">
      <p class="mb-2 text-[14px] font-semibold text-ink-900">{{ L('Contents', 'المحتويات') }}</p>
      <ol class="grid gap-1 text-[14px] sm:grid-cols-2">
        <li v-for="s in doc.sections" :key="s.id"><a :href="`#${s.id}`" class="text-primary-700 hover:underline">{{ t(s.title) }}</a></li>
      </ol>
    </nav>

    <section v-for="s in doc.sections" :id="s.id" :key="s.id" class="scroll-mt-24 space-y-3">
      <h2 class="font-display text-h3 font-semibold text-ink-900">{{ t(s.title) }}</h2>
      <p v-for="(p, i) in s.paras || []" :key="`p${i}`" class="text-[15px] leading-relaxed text-ink-700">{{ t(p) }}</p>
      <ul v-if="s.items" class="list-disc space-y-2 ps-6 text-[15px] leading-relaxed text-ink-700">
        <li v-for="(item, i) in s.items" :key="`i${i}`">{{ t(item) }}</li>
      </ul>
      <p v-for="(p, i) in s.after || []" :key="`a${i}`" class="text-[15px] leading-relaxed text-ink-700">{{ t(p) }}</p>
    </section>

    <RouterLink :to="other.to" class="inline-block font-semibold text-primary-700 hover:underline">{{ t(other.label) }}</RouterLink>
  </article>
</template>
