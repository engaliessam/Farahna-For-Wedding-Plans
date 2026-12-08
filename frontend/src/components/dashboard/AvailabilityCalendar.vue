<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import {
  createAppointment, createAvailability, deleteAppointment, deleteAvailability,
  getVendorCalendar, updateAppointment, updateAvailability,
} from '@/services/data'
import { toast } from '@/lib/toast'
import { useI18n } from 'vue-i18n'
import { useL } from '@/i18n'
import { statusLabel } from '@/lib/labels'

const L = useL()
const { locale } = useI18n()
const sl = (value) => statusLabel(value, locale.value)

const loading = ref(true)
const error = ref('')
const calendar = ref({ availability: [], appointments: [], reservations: [], holds: [] })
const cursor = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1))
const editor = ref(null)
const editingId = ref(null)
const weekdays = computed(() => L(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], ['حد', 'اتنين', 'تلات', 'أربع', 'خميس', 'جمعة', 'سبت']))
const slotLabels = computed(() => L({ daytime: 'Daytime', evening: 'Evening', full_day: 'Full day' }, { daytime: 'نهاري', evening: 'مسائي', full_day: 'يوم كامل' }))

const pad = (n) => String(n).padStart(2, '0')
const iso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
const monthLabel = computed(() => cursor.value.toLocaleDateString(L('en-GB', 'ar-EG'), { month: 'long', year: 'numeric' }))
const range = computed(() => {
  const from = new Date(cursor.value.getFullYear(), cursor.value.getMonth(), 1)
  const to = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + 1, 0)
  return { from: iso(from), to: iso(to) }
})
const days = computed(() => {
  const first = new Date(cursor.value.getFullYear(), cursor.value.getMonth(), 1)
  const count = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + 1, 0).getDate()
  return [
    ...Array.from({ length: first.getDay() }, () => null),
    ...Array.from({ length: count }, (_, index) => {
      const date = iso(new Date(cursor.value.getFullYear(), cursor.value.getMonth(), index + 1))
      return {
        day: index + 1, date,
        availability: calendar.value.availability.filter((item) => item.date === date),
        appointments: calendar.value.appointments.filter((item) => item.date?.slice(0, 10) === date && item.status !== 'cancelled'),
        reservations: calendar.value.reservations.filter((item) => item.event_date?.slice(0, 10) === date),
        holds: calendar.value.holds.filter((item) => item.event_date?.slice(0, 10) === date),
      }
    }),
  ]
})
const stats = computed(() => [
  [L('Free periods', 'أوقات متاحة'), calendar.value.availability.filter((item) => item.status === 'available').length],
  [L('Appointments', 'مواعيد'), calendar.value.appointments.filter((item) => item.status === 'scheduled').length],
  [L('Reservations', 'حجوزات'), calendar.value.reservations.length],
  [L('Temporary holds', 'حجز مؤقت'), calendar.value.holds.length],
])

const availabilityForm = reactive({ date: '', time_slot: 'evening', starts_at: '17:00', ends_at: '23:00', status: 'available', price_override: '', note: '' })
const appointmentForm = reactive({ title: '', client_name: '', client_phone: '', date: '', time_slot: 'daytime', starts_at: '10:00', ends_at: '11:00', status: 'scheduled', notes: '' })

async function load() {
  loading.value = true
  error.value = ''
  try { calendar.value = await getVendorCalendar(range.value) }
  catch (e) { error.value = e.response?.data?.message || L('Could not load the calendar.', 'ماقدرناش نحمّل المواعيد.') }
  finally { loading.value = false }
}
function move(delta) {
  cursor.value = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + delta, 1)
  editor.value = null
  load()
}
function openAvailability(date = iso(new Date()), item = null) {
  editor.value = 'availability'; editingId.value = item?.id || null
  Object.assign(availabilityForm, item || { date, time_slot: 'evening', starts_at: '17:00', ends_at: '23:00', status: 'available', price_override: '', note: '' })
}
function openAppointment(date = iso(new Date()), item = null) {
  editor.value = 'appointment'; editingId.value = item?.id || null
  Object.assign(appointmentForm, item || { title: '', client_name: '', client_phone: '', date, time_slot: 'daytime', starts_at: '10:00', ends_at: '11:00', status: 'scheduled', notes: '' })
}
async function saveAvailability() {
  try {
    const payload = { ...availabilityForm, price_override: availabilityForm.price_override || null }
    if (editingId.value) await updateAvailability(editingId.value, payload)
    else await createAvailability(payload)
    toast(editingId.value ? L('Availability updated', 'الموعد اتحدّث') : L('Free time published', 'الوقت المتاح اتنشر'))
    editor.value = null; await load()
  } catch (e) { toast(e.response?.data?.message || Object.values(e.response?.data?.errors || {})[0]?.[0] || L('Could not save availability.', 'ماقدرناش نحفظ الوقت.'), 'error') }
}
async function saveAppointment() {
  try {
    if (editingId.value) await updateAppointment(editingId.value, appointmentForm)
    else await createAppointment(appointmentForm)
    toast(editingId.value ? L('Appointment updated', 'الموعد اتحدّث') : L('Appointment added', 'الموعد اتضاف'))
    editor.value = null; await load()
  } catch (e) { toast(e.response?.data?.message || Object.values(e.response?.data?.errors || {})[0]?.[0] || L('Could not save appointment.', 'ماقدرناش نحفظ الموعد.'), 'error') }
}
async function removeAvailability(item) {
  if (!window.confirm(L('Remove this period from your public calendar?', 'تشيل الفترة دي من جدولك؟'))) return
  try { await deleteAvailability(item.id); toast(L('Calendar period removed', 'الفترة اتشالت')); await load() }
  catch (e) { toast(e.response?.data?.message || L('Could not remove the period.', 'ماقدرناش نشيل الفترة.'), 'error') }
}
async function removeAppointment(item) {
  if (!window.confirm(L('Delete this private appointment?', 'تمسح الموعد ده؟'))) return
  try { await deleteAppointment(item.id); toast(L('Appointment deleted', 'الموعد اتمسح')); await load() }
  catch (e) { toast(e.response?.data?.message || L('Could not delete the appointment.', 'ماقدرناش نمسح الموعد.'), 'error') }
}
const chip = (type) => ({
  available: 'bg-success/10 text-success', blocked: 'bg-line-200 text-ink-500',
  appointment: 'bg-warning/10 text-warning', reservation: 'bg-primary-100 text-primary-700', hold: 'bg-info/10 text-info',
}[type])

onMounted(load)
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <p class="text-[11px] font-semibold uppercase tracking-wide text-primary-700">{{ L('Calendar', 'الجدول') }}</p>
        <h2 class="text-h3 font-semibold text-ink-900">{{ L('Reservations & availability', 'الحجوزات والأوقات المتاحة') }}</h2>
        <p class="mt-1 text-[13px] text-ink-500">{{ L('Published free times appear instantly on your public profile. Appointments and client details stay private.', 'الأوقات المتاحة بتظهر على طول في صفحتك. المواعيد وبيانات العملاء بتفضل خاصة بيك.') }}</p>
      </div>
      <div class="flex gap-2">
        <button class="rounded-sm border border-line-200 px-3 py-2 text-[13px] font-semibold text-ink-700" @click="openAppointment()">{{ L('+ Appointment', '+ موعد') }}</button>
        <button class="rounded-sm bg-primary-700 px-3 py-2 text-[13px] font-semibold text-white" @click="openAvailability()">{{ L('+ Free time', '+ وقت متاح') }}</button>
      </div>
    </div>

    <p v-if="error" class="rounded-md border border-danger/30 bg-danger/5 px-4 py-3 text-danger">{{ error }}</p>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
      <div v-for="stat in stats" :key="stat[0]" class="rounded-md border border-line-200 bg-surface-100 p-4">
        <p class="text-[12px] text-ink-500">{{ stat[0] }}</p><p class="mt-1 text-h3 font-bold text-ink-900">{{ stat[1] }}</p>
      </div>
    </div>

    <form v-if="editor === 'availability'" class="rounded-md border border-primary-100 bg-primary-050 p-4" @submit.prevent="saveAvailability">
      <div class="mb-3 flex items-center justify-between"><h3 class="font-semibold text-ink-900">{{ editingId ? L('Edit calendar period', 'عدّل الفترة') : L('Publish free time', 'انشر وقت متاح') }}</h3><button type="button" @click="editor = null">✕</button></div>
      <div class="grid gap-3 md:grid-cols-3">
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Date', 'التاريخ') }}<input v-model="availabilityForm.date" required type="date" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Period', 'الفترة') }}<select v-model="availabilityForm.time_slot" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900"><option v-for="(text, value) in slotLabels" :key="value" :value="value">{{ text }}</option></select></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Visibility', 'الظهور') }}<select v-model="availabilityForm.status" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900"><option value="available">{{ L('Available to customers', 'متاح للعملاء') }}</option><option value="blocked">{{ L('Blocked / unavailable', 'مقفول / مش متاح') }}</option></select></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Starts', 'من') }}<input v-model="availabilityForm.starts_at" type="time" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Ends', 'لحد') }}<input v-model="availabilityForm.ends_at" type="time" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Special price', 'سعر خاص') }}<input v-model="availabilityForm.price_override" type="number" min="0" :placeholder="L('Optional', 'اختياري')" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
      </div>
      <input v-model="availabilityForm.note" maxlength="255" :placeholder="L('Internal note (optional)', 'ملاحظة داخلية (اختياري)')" class="mt-3 w-full rounded-sm border border-line-200 px-3 py-2" />
      <button class="mt-3 rounded-sm bg-primary-700 px-4 py-2 text-[13px] font-semibold text-white">{{ L('Save', 'حفظ') }}</button>
    </form>

    <form v-if="editor === 'appointment'" class="rounded-md border border-warning/30 bg-warning/5 p-4" @submit.prevent="saveAppointment">
      <div class="mb-3 flex items-center justify-between"><h3 class="font-semibold text-ink-900">{{ editingId ? L('Edit appointment', 'عدّل الموعد') : L('Add private appointment', 'أضف موعد خاص') }}</h3><button type="button" @click="editor = null">✕</button></div>
      <div class="grid gap-3 md:grid-cols-3">
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Title', 'العنوان') }}<input v-model="appointmentForm.title" required maxlength="160" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Client name', 'اسم العميل') }}<input v-model="appointmentForm.client_name" maxlength="120" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Client phone', 'تليفون العميل') }}<input v-model="appointmentForm.client_phone" maxlength="30" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Date', 'التاريخ') }}<input v-model="appointmentForm.date" required type="date" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Period', 'الفترة') }}<select v-model="appointmentForm.time_slot" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900"><option v-for="(text, value) in slotLabels" :key="value" :value="value">{{ text }}</option></select></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Status', 'الحالة') }}<select v-model="appointmentForm.status" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900"><option value="scheduled">{{ L('Scheduled', 'محدد') }}</option><option value="completed">{{ L('Completed', 'تم') }}</option><option value="cancelled">{{ L('Cancelled', 'اتلغى') }}</option></select></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Starts', 'من') }}<input v-model="appointmentForm.starts_at" type="time" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">{{ L('Ends', 'لحد') }}<input v-model="appointmentForm.ends_at" type="time" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
      </div>
      <textarea v-model="appointmentForm.notes" rows="2" maxlength="2000" :placeholder="L('Private notes', 'ملاحظات خاصة')" class="mt-3 w-full rounded-sm border border-line-200 px-3 py-2"></textarea>
      <button class="mt-3 rounded-sm bg-warning px-4 py-2 text-[13px] font-semibold text-white">{{ L('Save appointment', 'احفظ الموعد') }}</button>
    </form>

    <div class="rounded-md border border-line-200 bg-surface-100 p-4">
      <div class="mb-4 flex items-center justify-between">
        <button class="rounded-sm border border-line-200 px-3 py-1.5" @click="move(-1)" :aria-label="L('Previous month', 'الشهر اللي فات')"><span class="inline-block rtl:rotate-180">‹</span></button>
        <h3 class="font-semibold text-ink-900">{{ monthLabel }}</h3>
        <button class="rounded-sm border border-line-200 px-3 py-1.5" @click="move(1)" :aria-label="L('Next month', 'الشهر الجاي')"><span class="inline-block rtl:rotate-180">›</span></button>
      </div>
      <div v-if="loading" class="py-12 text-center text-ink-500">{{ L('Loading calendar…', 'بنحمّل الجدول…') }}</div>
      <div v-else class="grid grid-cols-7 gap-1.5">
        <div v-for="weekday in weekdays" :key="weekday" class="pb-1 text-center text-[11px] font-semibold uppercase text-ink-500">{{ weekday }}</div>
        <div v-for="(day, index) in days" :key="day?.date || `blank-${index}`" class="min-h-24 rounded-sm border p-1.5" :class="day ? 'border-line-200 hover:border-primary-100' : 'border-transparent bg-line-050'" @dblclick="day && openAvailability(day.date)">
          <template v-if="day">
            <span class="text-[12px] font-semibold text-ink-700">{{ day.day }}</span>
            <button v-for="item in day.availability" :key="`a-${item.id}`" class="mt-1 block w-full truncate rounded px-1 py-0.5 text-start text-[9px] font-semibold" :class="chip(item.status)" @click="openAvailability(day.date, item)">{{ slotLabels[item.time_slot] }} · {{ item.status === 'available' ? L('available', 'متاح') : L('blocked', 'مقفول') }}</button>
            <button v-for="item in day.appointments" :key="`p-${item.id}`" class="mt-1 block w-full truncate rounded px-1 py-0.5 text-start text-[9px] font-semibold" :class="chip('appointment')" @click="openAppointment(day.date, item)">{{ item.starts_at?.slice(0, 5) }} {{ item.title }}</button>
            <span v-for="item in day.reservations" :key="`r-${item.id}`" class="mt-1 block truncate rounded px-1 py-0.5 text-[9px] font-semibold" :class="chip('reservation')">{{ item.reference }} · {{ slotLabels[item.time_slot] }}</span>
            <span v-for="item in day.holds" :key="`h-${item.id}`" class="mt-1 block truncate rounded px-1 py-0.5 text-[9px] font-semibold" :class="chip('hold')">{{ L('Temporary hold', 'حجز مؤقت') }}</span>
          </template>
        </div>
      </div>
      <p class="mt-3 text-[11px] text-ink-500">{{ L('Double-click a day to publish availability. Bookings and temporary holds are managed automatically.', 'دوس مرتين على أي يوم عشان تنشر وقت متاح. الحجوزات والحجز المؤقت بيتظبطوا تلقائي.') }}</p>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
      <section class="rounded-md border border-line-200 bg-surface-100 p-4">
        <h3 class="font-semibold text-ink-900">{{ L('Published and blocked periods', 'الفترات المتاحة والمقفولة') }}</h3>
        <div v-for="item in calendar.availability" :key="item.id" class="mt-3 flex items-center justify-between gap-3 border-b border-line-200 pb-3 text-[13px]">
          <div><p class="font-semibold text-ink-900">{{ item.date }} · {{ slotLabels[item.time_slot] }}</p><p class="text-ink-500">{{ item.starts_at }}–{{ item.ends_at }} · {{ item.status === 'available' ? L('available', 'متاح') : L('blocked', 'مقفول') }}</p></div>
          <div class="flex gap-2"><button class="font-semibold text-primary-700" @click="openAvailability(item.date, item)">{{ L('Edit', 'تعديل') }}</button><button class="font-semibold text-danger" @click="removeAvailability(item)">{{ L('Delete', 'مسح') }}</button></div>
        </div>
        <p v-if="!calendar.availability.length" class="mt-4 text-[13px] text-ink-500">{{ L('No periods published for this month.', 'مافيش فترات منشورة الشهر ده.') }}</p>
      </section>
      <section class="rounded-md border border-line-200 bg-surface-100 p-4">
        <h3 class="font-semibold text-ink-900">{{ L('Private appointments', 'المواعيد الخاصة') }}</h3>
        <div v-for="item in calendar.appointments" :key="item.id" class="mt-3 flex items-center justify-between gap-3 border-b border-line-200 pb-3 text-[13px]">
          <div><p class="font-semibold text-ink-900">{{ item.title }}</p><p class="text-ink-500">{{ item.date?.slice(0, 10) }} · {{ item.starts_at?.slice(0, 5) }}–{{ item.ends_at?.slice(0, 5) }} · {{ item.client_name || L('No client', 'من غير عميل') }}</p></div>
          <div class="flex gap-2"><button class="font-semibold text-primary-700" @click="openAppointment(item.date?.slice(0, 10), item)">{{ L('Edit', 'تعديل') }}</button><button class="font-semibold text-danger" @click="removeAppointment(item)">{{ L('Delete', 'مسح') }}</button></div>
        </div>
        <p v-if="!calendar.appointments.length" class="mt-4 text-[13px] text-ink-500">{{ L('No private appointments for this month.', 'مافيش مواعيد خاصة الشهر ده.') }}</p>
      </section>
    </div>
  </div>
</template>
