<script setup>
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useCompareStore } from '@/stores/compare'
import SvgIcon from '@/components/ui/SvgIcon.vue'

const compare = useCompareStore()
const router = useRouter()
const route = useRoute()
const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
</script>

<template>
  <transition name="cmpbar">
    <div v-if="compare.count && route.path !== '/compare'"
      class="fixed inset-x-0 bottom-0 z-40 border-t border-line-200 bg-surface-100/95 shadow-3 backdrop-blur"
      :class="route.name === 'vendor' ? 'hidden sm:block' : ''">
      <div class="mx-auto flex max-w-[1240px] flex-wrap items-center gap-3 px-4 py-3 sm:px-5">
        <span class="text-[14px] font-semibold text-ink-900">
          {{ compare.count }}
          {{ compare.count === 1 ? L('vendor selected', 'عنصر مختار') : L('vendors selected', 'عناصر مختارة') }}
        </span>
        <div class="hidden items-center gap-1.5 sm:flex">
          <span v-for="v in compare.items" :key="v.slug"
            class="inline-flex items-center gap-1 rounded-pill bg-primary-050 py-1 pe-1 ps-3 text-[12px] font-semibold text-primary-700">
            {{ v.business_name }}
            <button @click="compare.remove(v.slug)" class="grid h-5 w-5 place-items-center rounded-pill hover:bg-primary-100">
              <SvgIcon name="x" :size="12" />
            </button>
          </span>
        </div>
        <div class="ms-auto flex items-center gap-2">
          <button @click="compare.clear()" class="rounded-pill px-3 py-2 text-[13px] font-semibold text-ink-500 hover:text-danger">{{ L('Clear', 'مسح') }}</button>
          <button @click="router.push('/compare')" :disabled="compare.count < 2"
            class="rounded-pill bg-primary-700 px-5 py-2 text-[14px] font-semibold text-white transition hover:bg-primary-900 disabled:opacity-50">
            {{ L('Compare now', 'قارني الآن') }}
          </button>
        </div>
      </div>
    </div>
  </transition>
</template>

<style scoped>
.cmpbar-enter-active, .cmpbar-leave-active { transition: transform .25s ease, opacity .25s ease; }
.cmpbar-enter-from, .cmpbar-leave-to { transform: translateY(100%); opacity: 0; }
</style>
