// Readable, bilingual labels for the status codes the API returns
// (inquiry/booking/payment/dispute/ticket states, time slots, event types).
// Unknown codes fall back to the code with underscores turned into spaces.
const AR = {
  // inquiries / quotes
  new: 'جديد', contacted: 'اتواصلنا', pending: 'في الانتظار', viewed: 'اتشاف', responded: 'اترد عليه', quoted: 'وصل عرض سعر',
  accepted: 'مقبول', declined: 'مرفوض', converted: 'اتحوّل لحجز', closed: 'مقفول', expired: 'منتهي',
  draft: 'مسودة', sent: 'اتبعت', superseded: 'اتغيّر', withdrawn: 'اتسحب',
  // bookings / payments
  confirmed: 'مؤكد', deposit_paid: 'العربون اتدفع', completed: 'تم', cancelled: 'ملغي', refunded: 'اترد',
  unpaid: 'لسه متدفعش', partial: 'مدفوع جزئياً', paid: 'مدفوع', failed: 'فشل', processing: 'جاري التنفيذ',
  held: 'محفوظ', protected: 'محمي', released: 'اتسلّم للمورّد', disputed: 'عليه نزاع', none: 'مفيش',
  not_protected: 'غير محمي', awaiting_payment: 'مستني الدفع', in_escrow: 'محفوظ لحد يوم المناسبة',
  // disputes / support
  open: 'مفتوح', under_review: 'تحت المراجعة', investigating: 'بنراجعه', resolved: 'اتحل', rejected: 'مرفوض',
  waiting_on_customer: 'مستنيين ردك', waiting_on_vendor: 'مستنيين المورّد', escalated: 'اتصعّد',
  pending_customer: 'مستنيين ردك', pending_staff: 'مع فريق فرحنا',
  service_scope: 'الخدمة مختلفة عن المتفق عليه', cancellation: 'إلغاء', vendor_no_show: 'المورّد مجاش',
  customer_no_show: 'العميل مجاش', quality: 'الجودة', payment: 'الدفع',
  account: 'الحساب', vendor: 'مورّد', booking: 'حجز', safety: 'الأمان',
  refund_approved: 'اتوافق على الاسترداد', payout_released: 'الفلوس اتسلّمت للمورّد', no_action: 'اتقفل من غير إجراء مالي',
  clean: 'سليم', infected: 'فيه مشكلة', scanning: 'بيتفحص',
  low: 'منخفض', normal: 'عادي', medium: 'متوسط', high: 'مهم', urgent: 'عاجل',
  // reviews / vendors
  published: 'منشور', hidden: 'مخفي', flagged: 'عليه بلاغ', approved: 'مقبول', active: 'نشط', suspended: 'موقوف',
  // time slots / event types
  daytime: 'نهاري', evening: 'مسائي', full_day: 'اليوم كله',
  wedding: 'فرح', katb_ktab: 'كتب كتاب', engagement: 'خطوبة', henna: 'حنة', other: 'مناسبة تانية',
  billable: 'مستحقة',
  invoiced: 'اتعملها فاتورة',
  waived: 'معفاة',
  trialing: 'فترة تجربة',
  unknown: 'غير معروف',
}

export function statusLabel(value, locale) {
  const code = String(value || 'unknown')
  if (locale === 'ar' && AR[code]) return AR[code]
  return code.replaceAll('_', ' ')
}
