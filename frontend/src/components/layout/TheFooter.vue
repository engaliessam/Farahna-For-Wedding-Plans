<script setup>
import { useL } from '@/i18n'

const L = useL()

const cols = [
  { title: ['Categories', 'الفئات'], items: [
    [['Wedding halls', 'قاعات الأفراح'], '/halls'],
    [['Makeup artists', 'خبيرات التجميل'], '/makeup'],
    [['Photographers', 'المصوّرون'], '/photographers'],
    [['Wedding dresses', 'فساتين الزفاف'], '/dress-stores'],
  ] },
  { title: ['Mansoura districts', 'أحياء المنصورة'], items: [
    [['El Mashaya', 'المشاية'], { path: '/halls', query: { q: 'المشاية' } }],
    [['Toriel', 'توريل'], { path: '/halls', query: { q: 'توريل' } }],
    [['El Gomhoria', 'الجمهورية'], { path: '/halls', query: { q: 'الجمهورية' } }],
  ] },
  { title: ['Company', 'فرحنا'], items: [
    [['About', 'عن فرحنا'], '/about'],
    [['For vendors', 'للموردين'], '/for-vendors'],
    [['Help', 'المساعدة'], '/help'],
    [['Contact', 'تواصلي معانا'], '/contact'],
    [['Privacy Policy', 'سياسة الخصوصية'], '/privacy'],
    [['Terms of Use', 'شروط الاستخدام'], '/terms'],
  ] },
]
</script>

<template>
  <footer class="mt-16 bg-primary-900 text-surface-100">
    <div class="mx-auto grid max-w-[1240px] grid-cols-2 gap-8 px-5 py-12 lg:grid-cols-4">
      <div class="col-span-2 lg:col-span-1">
        <div class="font-display text-h3 font-bold">{{ L('Farahna', 'فرحنا') }}</div>
        <p class="mt-2 text-[14px] text-primary-100">{{ L('Wedding halls and services in Mansoura, in one place.', 'قاعات وخدمات الأفراح في المنصورة، في مكان واحد.') }}</p>
      </div>
      <div v-for="c in cols" :key="c.title[0]">
        <div class="mb-3 text-[14px] font-semibold text-secondary-500">{{ L(c.title[0], c.title[1]) }}</div>
        <ul class="space-y-2 text-[14px] text-primary-100">
          <li v-for="i in c.items" :key="i[0][0]">
            <RouterLink :to="i[1]" class="hover:text-white hover:underline">{{ L(i[0][0], i[0][1]) }}</RouterLink>
          </li>
        </ul>
      </div>
    </div>
    <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 border-t border-white/10 px-4 py-4 text-center text-[12px] text-primary-100">
      <span>© 2026 Farahna · فرحنا</span>
      <RouterLink to="/privacy" class="hover:text-white hover:underline">{{ L('Privacy', 'الخصوصية') }}</RouterLink>
      <RouterLink to="/terms" class="hover:text-white hover:underline">{{ L('Terms', 'الشروط') }}</RouterLink>
    </div>
  </footer>
</template>
