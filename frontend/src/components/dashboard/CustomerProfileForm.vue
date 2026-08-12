<script setup>
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import BaseButton from '@/components/ui/BaseButton.vue'
import { setLocale } from '@/i18n'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { locale } = useI18n()
const form = reactive({
  name: auth.user?.name || '',
  email: auth.user?.email || '',
  phone: '+20 100 123 4567',
  locale: locale.value,
  notif_email: true,
  notif_whatsapp: true,
  notif_sms: false,
})
const saved = ref(false)
function save() {
  setLocale(form.locale)
  if (form.name) auth.setAuth({ ...auth.user, name: form.name, email: form.email }, auth.token)
  saved.value = true
  setTimeout(() => (saved.value = false), 2500)
}
const notifs = [['notif_email', 'Email'], ['notif_whatsapp', 'WhatsApp'], ['notif_sms', 'SMS']]
</script>

<template>
  <div class="max-w-2xl space-y-6">
    <div class="rounded-md border border-line-200 bg-surface-100 p-6">
      <div class="flex items-center justify-between">
        <h3 class="text-h4 font-semibold text-ink-900">Profile</h3>
        <span v-if="saved" class="text-[13px] font-semibold text-success">Saved ✓</span>
      </div>
      <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Full name</span>
          <input v-model="form.name" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
        <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Email</span>
          <input v-model="form.email" type="email" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
        <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Phone</span>
          <input v-model="form.phone" class="w-full rounded-sm border border-line-200 px-3 py-2.5" /></label>
        <label class="block"><span class="mb-1 block text-[12px] font-semibold text-ink-500">Language</span>
          <select v-model="form.locale" class="w-full rounded-sm border border-line-200 px-3 py-2.5">
            <option value="ar">العربية (RTL)</option>
            <option value="en">English</option>
          </select></label>
      </div>
    </div>

    <div class="rounded-md border border-line-200 bg-surface-100 p-6">
      <h3 class="text-h4 font-semibold text-ink-900">Notification preferences</h3>
      <div class="mt-4 space-y-3">
        <label v-for="n in notifs" :key="n[0]" class="flex items-center justify-between">
          <span class="text-[14px] text-ink-700">{{ n[1] }}</span>
          <input type="checkbox" v-model="form[n[0]]" class="h-5 w-5 accent-primary-700" />
        </label>
      </div>
    </div>

    <BaseButton @click="save">Save changes</BaseButton>
  </div>
</template>
