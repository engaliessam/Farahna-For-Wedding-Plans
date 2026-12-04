import { createI18n, useI18n } from 'vue-i18n'

const messages = {
  ar: {
    app: { name: 'فرحنا' },
    nav: { halls: 'قاعات أفراح', makeup: 'مكياج', photography: 'تصوير', dresses: 'فساتين' },
    discovery: { searchArea: 'ابحث عن قاعات بالقرب منك', results: 'نتيجة', noResults: 'لا توجد نتائج' },
    vendor: { from: 'يبدأ من', inquire: 'استفسري الآن', reviews: 'تقييم' },
    availability: { available: 'متاح', limited: 'محدود', booked: 'محجوز' },
  },
  en: {
    app: { name: 'Farahna' },
    nav: { halls: 'Wedding Halls', makeup: 'Makeup', photography: 'Photography', dresses: 'Dresses' },
    discovery: { searchArea: 'Search venues near you', results: 'results', noResults: 'No results' },
    vendor: { from: 'from', inquire: 'Inquire now', reviews: 'reviews' },
    availability: { available: 'Available', limited: 'Limited', booked: 'Booked' },
  },
}

const STORAGE_KEY = 'farahna.locale'
const SUPPORTED = ['ar', 'en']

// The language choice survives reloads and new tabs. A ?lang= query (used by
// shared links) wins over the saved choice so the recipient sees that language.
function initialLocale() {
  try {
    const fromUrl = new URLSearchParams(window.location.search).get('lang')
    if (SUPPORTED.includes(fromUrl)) return fromUrl
    const saved = window.localStorage.getItem(STORAGE_KEY)
    if (SUPPORTED.includes(saved)) return saved
  } catch {
    // Storage can be unavailable (private mode); Arabic stays the default.
  }
  return 'ar'
}

function applyDocumentLocale(locale) {
  document.documentElement.lang = locale
  document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr'
}

const startLocale = initialLocale()

const i18n = createI18n({
  legacy: false,
  locale: startLocale,
  fallbackLocale: 'en',
  messages,
})

applyDocumentLocale(startLocale)

/** Switch locale + document direction (RTL/LTR), and remember the choice. */
export function setLocale(locale) {
  if (!SUPPORTED.includes(locale)) return
  i18n.global.locale.value = locale
  applyDocumentLocale(locale)
  try {
    window.localStorage.setItem(STORAGE_KEY, locale)
  } catch {
    // Ignore storage failures; the switch still applies to this page.
  }
}

/** Inline bilingual text helper: L('English', 'عربي'). */
export function useL() {
  const { locale } = useI18n()
  return (en, ar) => (locale.value === 'ar' ? ar : en)
}

/** Arabic count noun: 1 نتيجة، 2 نتيجتان، 3–10 نتائج، 11+ نتيجة. */
export function arabicCount(n, one, two, few, many) {
  const count = Number(n) || 0
  if (count === 1) return one
  if (count === 2) return two
  if (count >= 3 && count <= 10) return few
  return many
}

export default i18n
