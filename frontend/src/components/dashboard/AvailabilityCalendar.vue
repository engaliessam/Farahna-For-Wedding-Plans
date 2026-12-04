<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import {
  createAppointment, createAvailability, deleteAppointment, deleteAvailability,
  getVendorCalendar, updateAppointment, updateAvailability,
} from '@/services/data'
import { toast } from '@/lib/toast'

const loading = ref(true)
const error = ref('')
const calendar = ref({ availability: [], appointments: [], reservations: [], holds: [] })
const cursor = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1))
const editor = ref(null)
const editingId = ref(null)
const weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const slotLabels = { daytime: 'Daytime', evening: 'Evening', full_day: 'Full day' }

const pad = (n) => String(n).padStart(2, '0')
const iso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
const monthLabel = computed(() => cursor.value.toLocaleDateString('en-EG', { month: 'long', year: 'numeric' }))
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
  ['Free periods', calendar.value.availability.filter((item) => item.status === 'available').length],
  ['Appointments', calendar.value.appointments.filter((item) => item.status === 'scheduled').length],
  ['Reservations', calendar.value.reservations.length],
  ['Temporary holds', calendar.value.holds.length],
])

const availabilityForm = reactive({ date: '', time_slot: 'evening', starts_at: '17:00', ends_at: '23:00', status: 'available', price_override: '', note: '' })
const appointmentForm = reactive({ title: '', client_name: '', client_phone: '', date: '', time_slot: 'daytime', starts_at: '10:00', ends_at: '11:00', status: 'scheduled', notes: '' })

async function load() {
  loading.value = true
  error.value = ''
  try { calendar.value = await getVendorCalendar(range.value) }
  catch (e) { error.value = e.response?.data?.message || 'Could not load the CRM calendar.' }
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
    toast(editingId.value ? 'Availability updated' : 'Free time published')
    editor.value = null; await load()
  } catch (e) { toast(e.response?.data?.message || Object.values(e.response?.data?.errors || {})[0]?.[0] || 'Could not save availability.', 'error') }
}
async function saveAppointment() {
  try {
    if (editingId.value) await updateAppointment(editingId.value, appointmentForm)
    else await createAppointment(appointmentForm)
    toast(editingId.value ? 'Appointment updated' : 'Appointment added')
    editor.value = null; await load()
  } catch (e) { toast(e.response?.data?.message || Object.values(e.response?.data?.errors || {})[0]?.[0] || 'Could not save appointment.', 'error') }
}
async function removeAvailability(item) {
  if (!window.confirm('Remove this free/blocked period from the public calendar?')) return
  try { await deleteAvailability(item.id); toast('Calendar period removed'); await load() }
  catch (e) { toast(e.response?.data?.message || 'Could not remove the period.', 'error') }
}
async function removeAppointment(item) {
  if (!window.confirm('Delete this private appointment?')) return
  try { await deleteAppointment(item.id); toast('Appointment deleted'); await load() }
  catch (e) { toast(e.response?.data?.message || 'Could not delete the appointment.', 'error') }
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
        <p class="text-[11px] font-semibold uppercase tracking-wide text-primary-700">Vendor CRM</p>
        <h2 class="text-h3 font-semibold text-ink-900">Reservations &amp; availability</h2>
        <p class="mt-1 text-[13px] text-ink-500">Published free times appear instantly on your public profile. Appointments and client details stay private.</p>
      </div>
      <div class="flex gap-2">
        <button class="rounded-sm border border-line-200 px-3 py-2 text-[13px] font-semibold text-ink-700" @click="openAppointment()">+ Appointment</button>
        <button class="rounded-sm bg-primary-700 px-3 py-2 text-[13px] font-semibold text-white" @click="openAvailability()">+ Free time</button>
      </div>
    </div>

    <p v-if="error" class="rounded-md border border-danger/30 bg-danger/5 px-4 py-3 text-danger">{{ error }}</p>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
      <div v-for="stat in stats" :key="stat[0]" class="rounded-md border border-line-200 bg-surface-100 p-4">
        <p class="text-[12px] text-ink-500">{{ stat[0] }}</p><p class="mt-1 text-h3 font-bold text-ink-900">{{ stat[1] }}</p>
      </div>
    </div>

    <form v-if="editor === 'availability'" class="rounded-md border border-primary-100 bg-primary-050 p-4" @submit.prevent="saveAvailability">
      <div class="mb-3 flex items-center justify-between"><h3 class="font-semibold text-ink-900">{{ editingId ? 'Edit calendar period' : 'Publish free time' }}</h3><button type="button" @click="editor = null">✕</button></div>
      <div class="grid gap-3 md:grid-cols-3">
        <label class="text-[12px] font-semibold text-ink-500">Date<input v-model="availabilityForm.date" required type="date" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">Period<select v-model="availabilityForm.time_slot" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900"><option value="daytime">Daytime</option><option value="evening">Evening</option><option value="full_day">Full day</option></select></label>
        <label class="text-[12px] font-semibold text-ink-500">Visibility<select v-model="availabilityForm.status" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900"><option value="available">Available to customers</option><option value="blocked">Blocked / unavailable</option></select></label>
        <label class="text-[12px] font-semibold text-ink-500">Starts<input v-model="availabilityForm.starts_at" type="time" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">Ends<input v-model="availabilityForm.ends_at" type="time" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">Price override<input v-model="availabilityForm.price_override" type="number" min="0" placeholder="Optional" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
      </div>
      <input v-model="availabilityForm.note" maxlength="255" placeholder="Internal note (optional)" class="mt-3 w-full rounded-sm border border-line-200 px-3 py-2" />
      <button class="mt-3 rounded-sm bg-primary-700 px-4 py-2 text-[13px] font-semibold text-white">Save calendar period</button>
    </form>

    <form v-if="editor === 'appointment'" class="rounded-md border border-warning/30 bg-warning/5 p-4" @submit.prevent="saveAppointment">
      <div class="mb-3 flex items-center justify-between"><h3 class="font-semibold text-ink-900">{{ editingId ? 'Edit appointment' : 'Add private appointment' }}</h3><button type="button" @click="editor = null">✕</button></div>
      <div class="grid gap-3 md:grid-cols-3">
        <label class="text-[12px] font-semibold text-ink-500">Title<input v-model="appointmentForm.title" required maxlength="160" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">Client name<input v-model="appointmentForm.client_name" maxlength="120" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">Client phone<input v-model="appointmentForm.client_phone" maxlength="30" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">Date<input v-model="appointmentForm.date" required type="date" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">Period<select v-model="appointmentForm.time_slot" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900"><option value="daytime">Daytime</option><option value="evening">Evening</option><option value="full_day">Full day</option></select></label>
        <label class="text-[12px] font-semibold text-ink-500">Status<select v-model="appointmentForm.status" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900"><option value="scheduled">Scheduled</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option></select></label>
        <label class="text-[12px] font-semibold text-ink-500">Starts<input v-model="appointmentForm.starts_at" type="time" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
        <label class="text-[12px] font-semibold text-ink-500">Ends<input v-model="appointmentForm.ends_at" type="time" class="mt-1 w-full rounded-sm border border-line-200 px-3 py-2 text-ink-900" /></label>
      </div>
      <textarea v-model="appointmentForm.notes" rows="2" maxlength="2000" placeholder="Private notes" class="mt-3 w-full rounded-sm border border-line-200 px-3 py-2"></textarea>
      <button class="mt-3 rounded-sm bg-warning px-4 py-2 text-[13px] font-semibold text-white">Save appointment</button>
    </form>

    <div class="rounded-md border border-line-200 bg-surface-100 p-4">
      <div class="mb-4 flex items-center justify-between">
        <button class="rounded-sm border border-line-200 px-3 py-1.5" @click="move(-1)">‹</button>
        <h3 class="font-semibold text-ink-900">{{ monthLabel }}</h3>
        <button class="rounded-sm border border-line-200 px-3 py-1.5" @click="move(1)">›</button>
      </div>
      <div v-if="loading" class="py-12 text-center text-ink-500">Loading calendar…</div>
      <div v-else class="grid grid-cols-7 gap-1.5">
        <div v-for="weekday in weekdays" :key="weekday" class="pb-1 text-center text-[11px] font-semibold uppercase text-ink-500">{{ weekday }}</div>
        <div v-for="(day, index) in days" :key="day?.date || `blank-${index}`" class="min-h-24 rounded-sm border p-1.5" :class="day ? 'border-line-200 hover:border-primary-100' : 'border-transparent bg-line-050'" @dblclick="day && openAvailability(day.date)">
          <template v-if="day">
            <span class="text-[12px] font-semibold text-ink-700">{{ day.day }}</span>
            <button v-for="item in day.availability" :key="`a-${item.id}`" class="mt-1 block w-full truncate rounded px-1 py-0.5 text-start text-[9px] font-semibold" :class="chip(item.status)" @click="openAvailability(day.date, item)">{{ slotLabels[item.time_slot] }} · {{ item.status }}</button>
            <button v-for="item in day.appointments" :key="`p-${item.id}`" class="mt-1 block w-full truncate rounded px-1 py-0.5 text-start text-[9px] font-semibold" :class="chip('appointment')" @click="openAppointment(day.date, item)">{{ item.starts_at?.slice(0, 5) }} {{ item.title }}</button>
            <span v-for="item in day.reservations" :key="`r-${item.id}`" class="mt-1 block truncate rounded px-1 py-0.5 text-[9px] font-semibold" :class="chip('reservation')">{{ item.reference }} · {{ slotLabels[item.time_slot] }}</span>
            <span v-for="item in day.holds" :key="`h-${item.id}`" class="mt-1 block truncate rounded px-1 py-0.5 text-[9px] font-semibold" :class="chip('hold')">Temporary hold</span>
          </template>
        </div>
      </div>
      <p class="mt-3 text-[11px] text-ink-500">Double-click a day to publish availability. Reservations and protected holds are system-managed and cannot be deleted here.</p>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
      <section class="rounded-md border border-line-200 bg-surface-100 p-4">
        <h3 class="font-semibold text-ink-900">Published and blocked periods</h3>
        <div v-for="item in calendar.availability" :key="item.id" class="mt-3 flex items-center justify-between gap-3 border-b border-line-200 pb-3 text-[13px]">
          <div><p class="font-semibold text-ink-900">{{ item.date }} · {{ slotLabels[item.time_slot] }}</p><p class="text-ink-500">{{ item.starts_at }}–{{ item.ends_at }} · {{ item.status }}</p></div>
          <div class="flex gap-2"><button class="font-semibold text-primary-700" @click="openAvailability(item.date, item)">Edit</button><button class="font-semibold text-danger" @click="removeAvailability(item)">Delete</button></div>
        </div>
        <p v-if="!calendar.availability.length" class="mt-4 text-[13px] text-ink-500">No periods published for this month.</p>
      </section>
      <section class="rounded-md border border-line-200 bg-surface-100 p-4">
        <h3 class="font-semibold text-ink-900">Private appointments</h3>
        <div v-for="item in calendar.appointments" :key="item.id" class="mt-3 flex items-center justify-between gap-3 border-b border-line-200 pb-3 text-[13px]">
          <div><p class="font-semibold text-ink-900">{{ item.title }}</p><p class="text-ink-500">{{ item.date?.slice(0, 10) }} · {{ item.starts_at?.slice(0, 5) }}–{{ item.ends_at?.slice(0, 5) }} · {{ item.client_name || 'No client' }}</p></div>
          <div class="flex gap-2"><button class="font-semibold text-primary-700" @click="openAppointment(item.date?.slice(0, 10), item)">Edit</button><button class="font-semibold text-danger" @click="removeAppointment(item)">Delete</button></div>
        </div>
        <p v-if="!calendar.appointments.length" class="mt-4 text-[13px] text-ink-500">No private appointments for this month.</p>
      </section>
    </div>
  </div>
</template>
