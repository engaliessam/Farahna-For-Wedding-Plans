import { createI18n } from 'vue-i18n'

const messages = {
  ar: {
    app: { name: 'فرحنا' },
    nav: { halls: 'قاعات أفراح', makeup: 'مكياج', photography: 'تصوير', dresses: 'فساتين' },
    discovery: { searchArea: 'ابحث عن قاعات بالقرب منك', results: 'نتيجة', noResults: 'لا توجد نتائج' },
    vendor: { from: 'يبدأ من', inquire: 'استفسر الآن', reviews: 'تقييم' },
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

const i18n = createI18n({
  legacy: false,
  locale: 'ar',
  fallbackLocale: 'en',
  messages,
})

/** Switch locale + document direction (RTL/LTR). */
export function setLocale(locale) {
  i18n.global.locale.value = locale
  document.documentElement.lang = locale
  document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr'
}

export default i18n
