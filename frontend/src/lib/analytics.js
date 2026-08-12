import api from '@/services/api'

// Fire-and-forget product analytics. Records funnel events (vendor_view,
// inquiry_started, inquiry_submitted, …) against an anonymous session id.
// Never throws and never blocks the UI; silently no-ops when the API is offline.
const KEY = 'farahna_sid'

function sessionId() {
  let s = localStorage.getItem(KEY)
  if (!s) {
    s = (Math.random().toString(36).slice(2) + Date.now().toString(36)).slice(0, 32)
    try { localStorage.setItem(KEY, s) } catch { /* ignore */ }
  }
  return s
}

export function track(name, props = {}) {
  const { vendor_id = null, ...meta } = props
  try {
    api.post('/events', { name, session_id: sessionId(), vendor_id, meta }).catch(() => {})
  } catch { /* ignore */ }
}
