<script setup>
import { toast } from '@/lib/toast'

// [label, route|null]. null → no page yet, show a friendly toast.
const cols = [
  { title: 'Categories', items: [
    ['Wedding Halls', '/halls'], ['Makeup', '/makeup'], ['Photography', '/photographers'], ['Dresses', '/dress-stores'],
  ] },
  { title: 'Cities', items: [
    ['Cairo', '/halls'], ['Giza', '/halls'], ['Alexandria', '/halls'], ['North Coast', '/halls'],
  ] },
  { title: 'Company', items: [
    ['About', null], ['For vendors', '/login'], ['Help', null], ['Contact', null],
  ] },
]
</script>

<template>
  <footer class="mt-16 bg-primary-900 text-surface-100">
    <div class="mx-auto grid max-w-[1240px] grid-cols-1 gap-8 px-5 py-12 sm:grid-cols-2 lg:grid-cols-4">
      <div>
        <div class="font-display text-h3 font-bold">Farahna</div>
        <p class="mt-2 text-[14px] text-primary-100">Egypt's wedding-services marketplace.</p>
      </div>
      <div v-for="c in cols" :key="c.title">
        <div class="mb-3 text-[14px] font-semibold text-secondary-500">{{ c.title }}</div>
        <ul class="space-y-2 text-[14px] text-primary-100">
          <li v-for="i in c.items" :key="i[0]">
            <RouterLink v-if="i[1]" :to="i[1]" class="hover:text-white">{{ i[0] }}</RouterLink>
            <button v-else type="button" class="hover:text-white" @click="toast('Coming soon')">{{ i[0] }}</button>
          </li>
        </ul>
      </div>
    </div>
    <div class="border-t border-white/10 px-4 py-4 text-center text-[12px] text-primary-100">© 2026 Farahna · فرحنا</div>
  </footer>
</template>
