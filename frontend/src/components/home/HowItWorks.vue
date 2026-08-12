<script setup>
const steps = [
  ['1', 'Discover', 'Search by location and filters; compare verified vendors.'],
  ['2', 'Inquire', 'Send your event details, check the date, get a quote.'],
  ['3', 'Celebrate', 'Confirm your booking and enjoy the big day.'],
]
</script>

<template>
  <section>
    <h2 class="text-h2 font-semibold text-ink-900">How Farahna works</h2>
    <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-3">
      <div v-for="s in steps" :key="s[0]" class="flex gap-4">
        <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-pill bg-primary-700 font-display text-h3 font-bold text-white">{{ s[0] }}</div>
        <div>
          <h3 class="text-h4 font-semibold text-ink-900">{{ s[1] }}</h3>
          <p class="mt-1 text-[14px] text-ink-500">{{ s[2] }}</p>
        </div>
      </div>
    </div>
  </section>
</template>
