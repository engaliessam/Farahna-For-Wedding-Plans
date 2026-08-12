// Sharing helpers — native share where available, WhatsApp + clipboard otherwise.
// Weddings are family decisions here, so easy WhatsApp sharing drives demand.

export function absoluteUrl(path) {
  if (typeof window === 'undefined') return path
  return window.location.origin + path
}

export async function copyText(text) {
  try { await navigator.clipboard.writeText(text); return true } catch { return false }
}

export function whatsappShare(text, url) {
  const msg = encodeURIComponent(url ? `${text}\n${url}` : text)
  window.open(`https://wa.me/?text=${msg}`, '_blank', 'noopener')
}

/** Try the native share sheet. Returns true if it handled the share. */
export async function nativeShare({ title, text, url }) {
  if (navigator.share) {
    try { await navigator.share({ title, text, url }) } catch { /* cancelled — still handled */ }
    return true
  }
  return false
}
