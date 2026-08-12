<script setup>
import { ref, onMounted, watch, nextTick } from 'vue'

// Real interactive map via Leaflet + OpenStreetMap (no API key). Vendor pins are
// placed from their area name (the mock data has no lat/lng yet); the live API's
// real coordinates can be plugged into coordFor() later. Falls back gracefully
// if the CDN can't be reached.
const props = defineProps({ vendors: { type: Array, default: () => [] } })
const el = ref(null)
const failed = ref(false)
let map = null
let layer = null

const AREA = {
  'fifth settlement': [30.0074, 31.4913], 'new cairo': [30.0074, 31.4913], 'zamalek': [30.061, 31.219],
  'maadi': [29.96, 31.259], 'heliopolis': [30.09, 31.323], 'nasr city': [30.056, 31.33],
  'mohandessin': [30.054, 31.20], 'sheikh zayed': [30.0411, 30.976], '6th of october': [29.939, 30.914],
  'marassi': [30.9712, 28.716], 'marina': [30.83, 28.95], 'north coast': [30.97, 28.72],
  'smouha': [31.213, 29.945], 'alexandria': [31.2, 29.92], 'giza': [30.013, 31.21], 'cairo': [30.06, 31.25],
}
function coordFor(area, i) {
  const a = String(area || '').toLowerCase()
  let c = null
  for (const key in AREA) { if (a.includes(key)) { c = AREA[key]; break } }
  c = c || [30.06, 31.25]
  return [c[0] + (((i * 7) % 9) - 4) / 120, c[1] + (((i * 5) % 9) - 4) / 120] // jitter co-located pins
}

function loadLeaflet() {
  return new Promise((resolve, reject) => {
    if (window.L) return resolve(window.L)
    const css = document.createElement('link')
    css.rel = 'stylesheet'
    css.href = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css'
    document.head.appendChild(css)
    const s = document.createElement('script')
    s.src = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js'
    s.onload = () => resolve(window.L)
    s.onerror = reject
    document.head.appendChild(s)
  })
}

async function render() {
  try {
    const L = await loadLeaflet()
    await nextTick()
    if (!el.value) return
    if (!map) {
      map = L.map(el.value, { scrollWheelZoom: false }).setView([30.2, 30.9], 7)
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap', maxZoom: 18 }).addTo(map)
    }
    if (layer) layer.remove()
    layer = L.layerGroup().addTo(map)
    const bounds = []
    props.vendors.forEach((v, i) => {
      const c = coordFor(v.area, i)
      bounds.push(c)
      L.marker(c).addTo(layer).bindPopup(
        `<b>${v.business_name}</b><br>${v.area || ''}<br>EGP ${Number(v.price_from || 0).toLocaleString()}<br><a href="/vendor/${v.slug}">View profile →</a>`,
      )
    })
    if (bounds.length) map.fitBounds(bounds, { padding: [30, 30], maxZoom: 11 })
  } catch {
    failed.value = true
  }
}

onMounted(render)
watch(() => props.vendors, render, { deep: true })
</script>

<template>
  <div class="overflow-hidden rounded-lg border border-line-200 shadow-1">
    <div v-show="!failed" ref="el" style="height: 520px;" />
    <div v-if="failed" class="grid place-items-center bg-primary-050 p-10 text-center text-[14px] text-ink-500" style="height: 320px;">
      Map couldn't load on this network — the list beside it has every result.
    </div>
    <div class="flex flex-wrap items-center gap-4 border-t border-line-200 px-4 py-3 text-[12px] text-ink-500">
      <span class="font-semibold text-ink-700">{{ vendors.length }} on the map</span>
      <span class="text-ink-300">Tap a pin for details · drag to explore</span>
    </div>
  </div>
</template>
