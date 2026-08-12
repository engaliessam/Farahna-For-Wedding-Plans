// Build a wa.me link from a phone string or a vendor-like object.
export function whatsappUrl(target, text = '') {
  const raw = typeof target === 'string' ? target : (target?.whatsapp || target?.phone || '')
  const digits = String(raw).replace(/\D/g, '')
  if (!digits) return null
  const q = text ? `?text=${encodeURIComponent(text)}` : ''
  return `https://wa.me/${digits}${q}`
}
