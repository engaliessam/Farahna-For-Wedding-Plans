<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import { buildTimeline, plannerTurn } from '@/services/ai'
import VendorCard from '@/components/vendor/VendorCard.vue'
import { track } from '@/lib/analytics'

const { locale } = useI18n()
const L = (en, ar) => (locale.value === 'ar' ? ar : en)
const STORE = 'farahna.planner'
const DONE = 'farahna.checklist'
const CATEGORIES = [
  ['hall', 'Hall', 'قاعة'], ['photography', 'Photography', 'تصوير'], ['makeup', 'Makeup', 'مكياج'], ['dress', 'Dress', 'فستان'],
]

const saved = (() => { try { return JSON.parse(localStorage.getItem(STORE) || '{}') } catch { return {} } })()
const greeting = () => ({ role: 'assistant', content: L(
  "Hi! I'm Farahna's wedding planner. Tell me your budget, guest count, date and preferred district, and I'll split the budget and pick real Mansoura vendors for you.",
  'أهلاً بيكي! أنا مساعدة فرحنا لتخطيط الفرح. قوليلي الميزانية، عدد المعازيم، الميعاد والمنطقة اللي تحبيها، وأنا هقسم لك الميزانية وأرشح لك موردين حقيقيين في المنصورة.',
) })

const messages = ref(saved.messages?.length ? saved.messages : [greeting()])
const brief = reactive({ budget: null, guests: null, wedding_date: null, area_id: null, categories: null, ...(saved.brief || {}) })
const plan = ref({ breakdown: [], extras: [], warnings: [], shortlist: [] })
const aiOn = ref(false)
const draft = ref('')
const sending = ref(false)
const error = ref('')
const areas = ref([])
const chatBox = ref(null)

const timeline = reactive({ katb_date: saved.katb_date || '', henna_date: saved.henna_date || '', tasks: [], loading: false, error: '' })
const done = ref((() => { try { return JSON.parse(localStorage.getItem(DONE) || '{}') } catch { return {} } })())

const fmt = (n) => Number(n || 0).toLocaleString(locale.value === 'ar' ? 'ar-EG' : 'en-US')
const egp = (n) => (locale.value === 'ar' ? `${fmt(n)} ج.م` : `EGP ${fmt(n)}`)
const today = new Date().toISOString().slice(0, 10)

function persist() {
  localStorage.setItem(STORE, JSON.stringify({ messages: messages.value.slice(-30), brief: { ...brief }, katb_date: timeline.katb_date, henna_date: timeline.henna_date }))
}

function applyResult(result, { withReply }) {
  aiOn.value = result.ai
  Object.assign(brief, result.brief)
  plan.value = { breakdown: result.breakdown, extras: result.extras, warnings: result.warnings, shortlist: result.shortlist }
  if (withReply && result.reply) messages.value.push({ role: 'assistant', content: result.reply })
  persist()
}

async function send(text = draft.value) {
  const content = text.trim()
  if (!content || sending.value) return
  messages.value.push({ role: 'user', content })
  draft.value = ''
  sending.value = true
  error.value = ''
  scrollChat()
  try {
    applyResult(await plannerTurn({ messages: messages.value, brief: { ...brief }, locale: locale.value }), { withReply: true })
    track('planner_message', { ai: aiOn.value })
  } catch (exception) {
    error.value = exception.response?.status === 429
      ? L('Too many messages, please wait a minute.', 'رسايل كتير ورا بعض، استني دقيقة وجربي تاني.')
      : L('The planner is unavailable right now.', 'المساعدة مش متاحة دلوقتي، جربي كمان شوية.')
  } finally {
    sending.value = false
    scrollChat()
  }
}

// Editing the brief directly recalculates the plan without a chat turn.
let refreshTimer = null
async function refreshPlan() {
  window.clearTimeout(refreshTimer)
  refreshTimer = window.setTimeout(async () => {
    try {
      applyResult(await plannerTurn({ messages: [], brief: { ...brief }, locale: locale.value }), { withReply: false })
    } catch {
      // Keep the previous plan; the chat still works.
    }
  }, 400)
}

function toggleCategory(slug) {
  const current = brief.categories?.length ? [...brief.categories] : CATEGORIES.map((c) => c[0])
  const next = current.includes(slug) ? current.filter((c) => c !== slug) : [...current, slug]
  brief.categories = next.length === CATEGORIES.length ? null : next
  refreshPlan()
}
const wants = (slug) => !brief.categories?.length || brief.categories.includes(slug)

function restart() {
  messages.value = [greeting()]
  Object.assign(brief, { budget: null, guests: null, wedding_date: null, area_id: null, categories: null })
  plan.value = { breakdown: [], extras: [], warnings: [], shortlist: [] }
  persist()
}

function scrollChat() {
  nextTick(() => { if (chatBox.value) chatBox.value.scrollTop = chatBox.value.scrollHeight })
}

const suggestions = computed(() => locale.value === 'ar'
  ? ['ميزانيتنا 400 ألف و 250 معزوم', 'الفرح يوم 2027-06-15 في المشاية', 'إزاي أوفر في القاعة؟']
  : ['Our budget is EGP 400,000 for 250 guests', 'The wedding is on 2027-06-15 in El Mashaya', 'How can we save on the hall?'])

const barColor = { hall: 'var(--color-primary-700, #7a1f3d)', photography: '#c08a2b', makeup: '#c2577a', dress: '#6b7fa8', other: '#9aa0a6' }

// Timeline (#8)
async function loadTimeline() {
  if (!brief.wedding_date) return
  timeline.loading = true
  timeline.error = ''
  try {
    const result = await buildTimeline({ wedding_date: brief.wedding_date, katb_date: timeline.katb_date || null, henna_date: timeline.henna_date || null })
    timeline.tasks = result.tasks
    persist()
  } catch (exception) {
    timeline.error = Object.values(exception.response?.data?.errors || {})[0]?.[0] || L('The checklist could not be built.', 'معرفناش نعمل القائمة.')
  } finally {
    timeline.loading = false
  }
}
watch(() => brief.wedding_date, loadTimeline)
watch(done, (value) => localStorage.setItem(DONE, JSON.stringify(value)), { deep: true })

const PHASES = {
  '12-6_months': ['12–6 months before', 'من سنة لـ6 شهور قبل الفرح'],
  '6-3_months': ['6–3 months before', 'من 6 لـ3 شهور قبل'],
  '3-1_months': ['3–1 months before', 'من 3 شهور لشهر قبل'],
  last_month: ['Last month', 'الشهر الأخير'],
  last_week: ['Last week', 'الأسبوع الأخير'],
  big_days: ['The big days', 'الأيام الكبيرة'],
}
const phases = computed(() => Object.keys(PHASES)
  .map((key) => ({ key, label: L(...PHASES[key]), tasks: timeline.tasks.filter((t) => t.phase === key) }))
  .filter((p) => p.tasks.length))
const progress = computed(() => timeline.tasks.length ? Math.round(timeline.tasks.filter((t) => done.value[t.key]).length * 100 / timeline.tasks.length) : 0)
const CATEGORY_PATH = { hall: '/halls', photography: '/photographers', makeup: '/makeup', dress: '/dress-stores' }
const dateLabel = (value) => new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-EG' : 'en-GB', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(value))

onMounted(async () => {
  try {
    const { data } = await api.get('/geo/areas')
    areas.value = data.data || []
  } catch {
    areas.value = []
  }
  if (brief.budget) refreshPlan()
  if (brief.wedding_date) loadTimeline()
  scrollChat()
})
</script>

<template>
  <div class="space-y-10">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="font-display text-h1 font-bold text-ink-900">{{ L('Plan your wedding', 'خطّطي فرحك') }}</h1>
        <p class="mt-1 text-[15px] text-ink-500">{{ L('Chat, get a budget split in EGP and a shortlist of real Mansoura vendors.', 'اتكلمي معانا، وخدي تقسيم للميزانية بالجنيه وترشيحات لموردين حقيقيين في المنصورة.') }}</p>
      </div>
      <span v-if="aiOn" class="rounded-pill bg-primary-050 px-3 py-1 text-[12px] font-semibold text-primary-700">✦ {{ L('AI assistant', 'مساعدة بالذكاء الاصطناعي') }}</span>
    </header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
      <!-- chat -->
      <section class="flex h-[34rem] flex-col rounded-md border border-line-200 bg-surface-100 lg:col-span-2" :aria-label="L('Planner chat', 'شات التخطيط')">
        <div ref="chatBox" class="flex-1 space-y-3 overflow-y-auto p-4" aria-live="polite">
          <div v-for="(m, i) in messages" :key="i" class="flex" :class="m.role === 'user' ? 'justify-end' : 'justify-start'">
            <p class="max-w-[85%] whitespace-pre-line rounded-md px-3.5 py-2.5 text-[14px] leading-6"
              :class="m.role === 'user' ? 'bg-primary-700 text-white' : 'bg-surface-50 text-ink-900 border border-line-200'">{{ m.content }}</p>
          </div>
          <p v-if="sending" class="text-[13px] text-ink-400">{{ L('Planning…', 'بنخطط…') }}</p>
        </div>
        <div v-if="messages.length <= 1" class="flex flex-wrap gap-2 px-4 pb-2">
          <button v-for="s in suggestions" :key="s" class="rounded-pill border border-primary-100 px-3 py-1 text-[12px] text-primary-700 hover:bg-primary-050" @click="send(s)">{{ s }}</button>
        </div>
        <p v-if="error" class="mx-4 mb-2 rounded-sm bg-danger/10 px-3 py-2 text-[13px] text-danger" role="alert">{{ error }}</p>
        <form class="flex gap-2 border-t border-line-200 p-3" @submit.prevent="send()">
          <input v-model="draft" maxlength="1500" class="min-w-0 flex-1 rounded-sm border border-line-200 px-3 py-2.5 text-[14px]"
            :placeholder="L('Type your message…', 'اكتبي رسالتك…')" :aria-label="L('Message', 'الرسالة')">
          <button class="rounded-sm bg-primary-700 px-4 text-[14px] font-semibold text-white disabled:opacity-50" :disabled="sending || !draft.trim()">{{ L('Send', 'إرسال') }}</button>
        </form>
      </section>

      <!-- plan -->
      <section class="space-y-6 lg:col-span-3">
        <div class="rounded-md border border-line-200 bg-surface-100 p-5">
          <div class="flex items-center justify-between">
            <h2 class="text-h4 font-semibold text-ink-900">{{ L('Your wedding brief', 'تفاصيل فرحك') }}</h2>
            <button class="text-[13px] font-semibold text-ink-500 hover:text-danger" @click="restart">{{ L('Start over', 'ابدئي من الأول') }}</button>
          </div>
          <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <label class="text-[12px] font-semibold text-ink-500">{{ L('Budget (EGP)', 'الميزانية (جنيه)') }}
              <input v-model.number="brief.budget" type="number" min="10000" step="5000" class="mt-1 block w-full rounded-sm border border-line-200 px-2.5 py-2 text-[14px] text-ink-900" @change="refreshPlan">
            </label>
            <label class="text-[12px] font-semibold text-ink-500">{{ L('Guests', 'المعازيم') }}
              <input v-model.number="brief.guests" type="number" min="10" class="mt-1 block w-full rounded-sm border border-line-200 px-2.5 py-2 text-[14px] text-ink-900" @change="refreshPlan">
            </label>
            <label class="text-[12px] font-semibold text-ink-500">{{ L('Wedding date', 'ميعاد الفرح') }}
              <input v-model="brief.wedding_date" type="date" :min="today" class="mt-1 block w-full rounded-sm border border-line-200 px-2.5 py-2 text-[14px] text-ink-900" @change="refreshPlan">
            </label>
            <label class="text-[12px] font-semibold text-ink-500">{{ L('District', 'المنطقة') }}
              <select v-model="brief.area_id" class="mt-1 block w-full rounded-sm border border-line-200 px-2.5 py-2 text-[14px] text-ink-900" @change="refreshPlan">
                <option :value="null">{{ L('Any', 'أي منطقة') }}</option>
                <option v-for="a in areas" :key="a.id" :value="a.id">{{ L(a.name_en, a.name_ar) }}</option>
              </select>
            </label>
          </div>
          <div class="mt-3 flex flex-wrap gap-2">
            <button v-for="c in CATEGORIES" :key="c[0]" class="rounded-pill border px-3 py-1 text-[13px] font-semibold"
              :class="wants(c[0]) ? 'border-primary-700 bg-primary-700 text-white' : 'border-line-200 text-ink-500'"
              :aria-pressed="wants(c[0])" @click="toggleCategory(c[0])">{{ L(c[1], c[2]) }}</button>
          </div>
        </div>

        <!-- budget split (#2) -->
        <div v-if="plan.breakdown.length" class="rounded-md border border-line-200 bg-surface-100 p-5">
          <h2 class="text-h4 font-semibold text-ink-900">{{ L('Budget split', 'تقسيم الميزانية') }} · {{ egp(brief.budget) }}</h2>
          <div class="mt-3 flex h-3 overflow-hidden rounded-pill" aria-hidden="true">
            <span v-for="b in plan.breakdown" :key="b.category" :style="{ width: b.pct + '%', background: barColor[b.category] }" />
          </div>
          <ul class="mt-4 space-y-2">
            <li v-for="b in plan.breakdown" :key="b.category" class="flex flex-wrap items-center justify-between gap-2 text-[14px]">
              <span class="flex items-center gap-2 text-ink-900"><span class="inline-block h-2.5 w-2.5 rounded-full" :style="{ background: barColor[b.category] }" />{{ L(b.label_en, b.label_ar) }}</span>
              <span class="text-ink-700"><strong>{{ egp(b.amount) }}</strong> <span class="text-ink-400">({{ b.pct }}%)</span>
                <span v-if="b.vendors_in_range !== undefined" class="ms-2 text-[12px]" :class="b.vendors_in_range ? 'text-success' : 'text-danger'">
                  {{ b.vendors_in_range ? L(`${b.vendors_in_range} fit`, `${b.vendors_in_range} مناسبين`) : L('none fit yet', 'مفيش مناسب لسه') }}
                </span>
              </span>
            </li>
          </ul>
          <details v-if="plan.extras.length" class="mt-3 text-[13px] text-ink-500">
            <summary class="cursor-pointer font-semibold">{{ L('What the extras cover', 'البنود الإضافية بتشمل إيه') }}</summary>
            <ul class="mt-2 grid grid-cols-1 gap-1 sm:grid-cols-2">
              <li v-for="e in plan.extras" :key="e.category">{{ L(e.label_en, e.label_ar) }}: {{ egp(e.amount) }}</li>
            </ul>
          </details>
          <p v-for="(w, i) in plan.warnings" :key="i" class="mt-3 rounded-sm px-3 py-2 text-[13px]" :style="{ color: 'var(--avail-limited-fg)', background: 'var(--avail-limited-bg)' }">{{ L(w.en, w.ar) }}</p>
        </div>

        <!-- shortlist -->
        <div v-for="group in plan.shortlist" :key="group.category">
          <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h3 class="text-h4 font-semibold text-ink-900">{{ L(group.label_en, group.label_ar) }}</h3>
            <span class="text-[13px] text-ink-500">{{ L('Allowance', 'المخصص') }}: {{ egp(group.allowance) }}</span>
          </div>
          <p v-if="group.over_budget" class="mt-1 text-[13px] text-danger">{{ L('Nothing fits this allowance yet. These are the closest options.', 'مفيش حاجة في حدود المبلغ ده لسه، دي أقرب اختيارات.') }}</p>
          <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <RouterLink v-for="v in group.vendors" :key="v.id" :to="`/vendor/${v.slug}`" @click="track('planner_vendor_click', { vendor_id: v.id })">
              <VendorCard :vendor="v" />
            </RouterLink>
          </div>
          <p v-if="!group.vendors.length" class="mt-2 text-[13px] text-ink-500">{{ L('No vendors listed in this category yet.', 'مفيش موردين في الفئة دي لسه.') }}</p>
        </div>
        <p v-if="!plan.breakdown.length" class="rounded-md border border-dashed border-line-200 p-6 text-center text-[14px] text-ink-500">
          {{ L('Tell the planner your budget to see the split and shortlist.', 'قولي للمساعدة الميزانية عشان تشوفي التقسيم والترشيحات.') }}
        </p>
      </section>
    </div>

    <!-- checklist (#8) -->
    <section class="rounded-md border border-line-200 bg-surface-100 p-5">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 class="text-h3 font-semibold text-ink-900">{{ L('Wedding checklist', 'قائمة تجهيزات الفرح') }}</h2>
          <p class="mt-1 text-[13px] text-ink-500">{{ L('Dated tasks from today to the big day, including katb el-ketab and the henna night.', 'مهام بمواعيدها من النهارده ليوم الفرح، ومعاها كتب الكتاب وليلة الحنة.') }}</p>
        </div>
        <div class="flex flex-wrap gap-3">
          <label class="text-[12px] font-semibold text-ink-500">{{ L('Wedding', 'الفرح') }}
            <input v-model="brief.wedding_date" type="date" :min="today" class="mt-1 block rounded-sm border border-line-200 px-2.5 py-2 text-[14px]" @change="refreshPlan">
          </label>
          <label class="text-[12px] font-semibold text-ink-500">{{ L('Katb el-ketab', 'كتب الكتاب') }}
            <input v-model="timeline.katb_date" type="date" :min="today" :max="brief.wedding_date || undefined" class="mt-1 block rounded-sm border border-line-200 px-2.5 py-2 text-[14px]" @change="loadTimeline">
          </label>
          <label class="text-[12px] font-semibold text-ink-500">{{ L('Henna night', 'ليلة الحنة') }}
            <input v-model="timeline.henna_date" type="date" :min="today" :max="brief.wedding_date || undefined" class="mt-1 block rounded-sm border border-line-200 px-2.5 py-2 text-[14px]" @change="loadTimeline">
          </label>
        </div>
      </div>
      <p v-if="!brief.wedding_date" class="mt-4 text-[14px] text-ink-500">{{ L('Pick your wedding date to build the checklist.', 'اختاري ميعاد الفرح عشان نعمل لك القائمة.') }}</p>
      <p v-if="timeline.error" class="mt-4 rounded-sm bg-danger/10 px-3 py-2 text-[13px] text-danger" role="alert">{{ timeline.error }}</p>
      <template v-if="timeline.tasks.length">
        <div class="mt-4 flex items-center gap-3">
          <div class="h-2 flex-1 overflow-hidden rounded-pill bg-surface-50"><div class="h-full bg-success" :style="{ width: progress + '%' }" /></div>
          <span class="text-[13px] font-semibold text-ink-700">{{ progress }}%</span>
        </div>
        <div class="mt-5 grid grid-cols-1 gap-6 md:grid-cols-2">
          <div v-for="phase in phases" :key="phase.key">
            <h3 class="text-[14px] font-semibold uppercase tracking-wide text-primary-700">{{ phase.label }}</h3>
            <ul class="mt-2 space-y-2">
              <li v-for="task in phase.tasks" :key="task.key" class="flex items-start gap-3 rounded-sm border border-line-200 bg-white px-3 py-2">
                <input :id="`task-${task.key}`" v-model="done[task.key]" type="checkbox" class="mt-1 h-4 w-4 accent-primary-700">
                <label :for="`task-${task.key}`" class="flex-1 text-[14px]" :class="done[task.key] ? 'text-ink-400 line-through' : 'text-ink-900'">
                  <span :class="task.milestone ? 'font-semibold' : ''">{{ L(task.title_en, task.title_ar) }}</span>
                  <span class="block text-[12px]" :class="task.urgent && !done[task.key] ? 'font-semibold text-danger' : 'text-ink-400'">
                    {{ dateLabel(task.due_date) }}<span v-if="task.urgent && !done[task.key]"> · {{ L('do it now', 'اعمليها دلوقتي') }}</span>
                  </span>
                </label>
                <RouterLink v-if="task.category" :to="CATEGORY_PATH[task.category]" class="whitespace-nowrap text-[12px] font-semibold text-primary-700">{{ L('Browse', 'تصفحي') }}</RouterLink>
              </li>
            </ul>
          </div>
        </div>
      </template>
    </section>
  </div>
</template>
