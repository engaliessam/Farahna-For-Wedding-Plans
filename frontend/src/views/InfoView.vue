<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useL } from '@/i18n'
import SvgIcon from '@/components/ui/SvgIcon.vue'

const L = useL()
const route = useRoute()
const page = computed(() => route.params.page)
const supportEmail = 'hello@farahna.eg'
</script>

<template>
  <!-- About -->
  <section v-if="page === 'about'" class="mx-auto max-w-3xl space-y-5 py-6">
    <h1 class="font-display text-h1 font-semibold text-ink-900">{{ L('About Farahna', 'عن فرحنا') }}</h1>
    <p class="text-[16px] text-ink-700">{{ L('Farahna helps couples in Mansoura find and book wedding halls, photographers, makeup artists and dress shops in one place, with clear prices and protected deposits.', 'فرحنا بتساعد العرسان في المنصورة يلاقوا ويحجزوا قاعات الأفراح والمصوّرين وخبيرات التجميل ومحلات الفساتين في مكان واحد، بأسعار واضحة وعربون محمي.') }}</p>
    <ul class="space-y-3 text-[15px] text-ink-700">
      <li class="flex gap-3"><SvgIcon name="check" :size="20" class="mt-0.5 shrink-0 text-primary-700" />{{ L('Every vendor is checked before they are listed.', 'كل مورّد بيتراجع قبل ما يظهر على الموقع.') }}</li>
      <li class="flex gap-3"><SvgIcon name="shield" :size="20" class="mt-0.5 shrink-0 text-primary-700" />{{ L('Deposits paid through Farahna are held until your event day.', 'العربون اللي بتدفعيه عن طريق فرحنا محفوظ لحد يوم المناسبة.') }}</li>
      <li class="flex gap-3"><SvgIcon name="star" :size="20" class="mt-0.5 shrink-0 text-secondary-500" />{{ L('Reviews come only from couples with a completed booking.', 'التقييمات من عرسان حجزوا فعلاً بس.') }}</li>
    </ul>
    <RouterLink to="/halls" class="inline-block rounded-pill bg-primary-700 px-6 py-2.5 font-semibold text-white hover:bg-primary-900">{{ L('Start browsing', 'ابدئي التصفّح') }}</RouterLink>
  </section>

  <!-- For vendors -->
  <section v-else-if="page === 'for-vendors'" class="mx-auto max-w-3xl space-y-6 py-6">
    <h1 class="font-display text-h1 font-semibold text-ink-900">{{ L('List your business on Farahna', 'سجّلي نشاطك على فرحنا') }}</h1>
    <p class="text-[16px] text-ink-700">{{ L('Reach couples planning their wedding in Mansoura. Get inquiries with the date, guest count and budget already filled in, and manage quotes and bookings from one dashboard.', 'وصّلي لعرسان بيخطّطوا لفرحهم في المنصورة. استقبلي استفسارات فيها التاريخ وعدد المعازيم والميزانية، وتابعي العروض والحجوزات من لوحة واحدة.') }}</p>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
      <div class="rounded-md border border-line-200 bg-surface-100 p-4">
        <p class="font-semibold text-ink-900">{{ L('1. Create an account', '١. اعملي حساب') }}</p>
        <p class="mt-1 text-[14px] text-ink-500">{{ L('Choose “Vendor” when you sign up.', 'اختاري "مورّد" وانتي بتسجّلي.') }}</p>
      </div>
      <div class="rounded-md border border-line-200 bg-surface-100 p-4">
        <p class="font-semibold text-ink-900">{{ L('2. Claim or add your profile', '٢. استلمي أو أضيفي صفحتك') }}</p>
        <p class="mt-1 text-[14px] text-ink-500">{{ L('Add photos, packages and prices.', 'أضيفي الصور والباقات والأسعار.') }}</p>
      </div>
      <div class="rounded-md border border-line-200 bg-surface-100 p-4">
        <p class="font-semibold text-ink-900">{{ L('3. Get verified', '٣. اتوثّقي') }}</p>
        <p class="mt-1 text-[14px] text-ink-500">{{ L('Our team reviews your listing before it goes live.', 'فريقنا بيراجع صفحتك قبل ما تتنشر.') }}</p>
      </div>
    </div>
    <div class="flex flex-wrap gap-3">
      <RouterLink :to="{ path: '/login', query: { mode: 'register', role: 'vendor' } }" class="inline-block rounded-pill bg-primary-700 px-6 py-2.5 font-semibold text-white hover:bg-primary-900">{{ L('Sign up as a vendor', 'سجّلي كمورّد') }}</RouterLink>
      <RouterLink :to="{ path: '/login', query: { redirect: '/claim' } }" class="inline-block rounded-pill border border-line-200 px-6 py-2.5 font-semibold text-primary-700 hover:border-primary-500">{{ L('Already listed? Claim your profile', 'صفحتك موجودة؟ استلميها') }}</RouterLink>
    </div>
  </section>

  <!-- Help -->
  <section v-else-if="page === 'help'" class="mx-auto max-w-3xl space-y-5 py-6">
    <h1 class="font-display text-h1 font-semibold text-ink-900">{{ L('Help', 'المساعدة') }}</h1>
    <details class="rounded-md border border-line-200 bg-surface-100 p-4" open>
      <summary class="cursor-pointer font-semibold text-ink-900">{{ L('How do I ask a vendor about my date?', 'إزاي أسأل مورّد عن ميعادي؟') }}</summary>
      <p class="mt-2 text-[15px] text-ink-700">{{ L('Open the vendor’s page and tap “Inquire now”. You need an account with a verified phone number. The vendor replies with a quote inside Farahna.', 'افتحي صفحة المورّد واضغطي "استفسري الآن". محتاجة حساب برقم موبايل متأكَّد منه. المورّد بيرد بعرض سعر جوه فرحنا.') }}</p>
    </details>
    <details class="rounded-md border border-line-200 bg-surface-100 p-4">
      <summary class="cursor-pointer font-semibold text-ink-900">{{ L('Is my deposit safe?', 'العربون بتاعي في أمان؟') }}</summary>
      <p class="mt-2 text-[15px] text-ink-700">{{ L('Deposits paid through Farahna are held until your event day. If something goes wrong you can open a dispute from your account.', 'العربون اللي بيتدفع عن طريق فرحنا بيفضل محفوظ لحد يوم المناسبة. لو حصلت مشكلة تقدري تفتحي شكوى من حسابك.') }}</p>
    </details>
    <details class="rounded-md border border-line-200 bg-surface-100 p-4">
      <summary class="cursor-pointer font-semibold text-ink-900">{{ L('I forgot my password', 'نسيت كلمة السر') }}</summary>
      <p class="mt-2 text-[15px] text-ink-700">{{ L('Use “Forgot password?” on the sign-in page to get a reset code by email.', 'استخدمي "نسيتي كلمة السر؟" في صفحة تسجيل الدخول وهيوصلك كود على الإيميل.') }}</p>
    </details>
  </section>

  <!-- Contact -->
  <section v-else class="mx-auto max-w-3xl space-y-5 py-6">
    <h1 class="font-display text-h1 font-semibold text-ink-900">{{ L('Contact us', 'تواصلي معانا') }}</h1>
    <p class="text-[16px] text-ink-700">{{ L('Questions about a booking, a vendor or your account? Email us and we reply within one working day. Signed-in users can also open a support ticket from their account.', 'عندك سؤال عن حجز أو مورّد أو حسابك؟ ابعتيلنا إيميل وهنرد خلال يوم عمل. ولو مسجّلة دخول تقدري تفتحي تذكرة دعم من حسابك.') }}</p>
    <a :href="`mailto:${supportEmail}`" class="inline-flex items-center gap-2 rounded-pill bg-primary-700 px-6 py-2.5 font-semibold text-white hover:bg-primary-900" dir="ltr">{{ supportEmail }}</a>
  </section>
</template>
