<script setup>
import { ref, onMounted, watch, nextTick } from 'vue'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { useL } from '@/i18n'

// Leaflet is bundled into the application image; no executable map code is
// loaded from a third-party CDN at runtime.
const props = defineProps({ vendors: { type: Array, default: () => [] } })
const tr = useL()
const el = ref(null)
const failed = ref(false)
let map = null
let layer = null

// Mansoura is the launch city. The API sends each vendor's exact pin, or its
// district centre when no exact pin is set; these are only a last resort.
const MANSOURA = [31.0409, 31.3785]
const DISTRICT = {
  'el gomhoria': [31.0414, 31.3785], 'الجمهورية': [31.0414, 31.3785],
  'el mashaya': [31.0465, 31.3671], 'المشاية': [31.0465, 31.3671],
  'toriel': [31.0379, 31.392], 'توريل': [31.0379, 31.392],
}
function coordFor(vendor, i) {
  let c = null
  const lat = Number(vendor.latitude)
  const lng = Number(vendor.longitude)
  if (vendor.latitude != null && vendor.longitude != null && Number.isFinite(lat) && Number.isFinite(lng)) c = [lat, lng]
  if (!c) c = DISTRICT[String(vendor.area || '').toLowerCase()] || DISTRICT[String(vendor.area_ar || '')] || MANSOURA
  if (vendor.location_is_exact) return c
  // Several vendors share a district centre; spread them slightly so every pin can be tapped.
  return [c[0] + (((i * 7) % 9) - 4) / 900, c[1] + (((i * 5) % 9) - 4) / 900]
}

// A CSS pin: Leaflet's default PNG marker paths break once bundled.
const pin = L.divIcon({
  className: 'farahna-pin',
  html: '<span></span>',
  iconSize: [26, 26],
  iconAnchor: [13, 26],
  popupAnchor: [0, -24],
})

function popupFor(vendor) {
  const popup = document.createElement('div')
  const name = document.createElement('strong')
  name.textContent = String(vendor.business_name || '')
  const area = document.createElement('div')
  area.textContent = String((document.documentElement.lang === 'ar' && vendor.area_ar) || vendor.area || '')
  const price = document.createElement('div')
  price.textContent = `EGP ${Number(vendor.price_from || 0).toLocaleString()}`
  const link = document.createElement('a')
  link.href = `/vendor/${encodeURIComponent(String(vendor.slug || ''))}`
  link.textContent = document.documentElement.lang === 'ar' ? 'عرض الصفحة ←' : 'View profile →'
  popup.append(name, area, price, link)

  return popup
}

async function render() {
  try {
    await nextTick()
    if (!el.value) return
    if (!map) {
      map = L.map(el.value, { scrollWheelZoom: false }).setView(MANSOURA, 13)
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap', maxZoom: 18 }).addTo(map)
    }
    if (layer) layer.remove()
    layer = L.layerGroup().addTo(map)
    const bounds = []
    props.vendors.forEach((v, i) => {
      const c = coordFor(v, i)
      bounds.push(c)
      L.marker(c, { icon: pin, title: String(v.business_name || '') }).addTo(layer).bindPopup(popupFor(v))
    })
    if (bounds.length) map.fitBounds(bounds, { padding: [30, 30], maxZoom: 15 })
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
      {{ tr("Map couldn't load on this network. The list has every result.", 'الخريطة مش راضية تحمّل على الشبكة دي. القائمة فيها كل النتائج.') }}
    </div>
    <div class="flex flex-wrap items-center gap-4 border-t border-line-200 px-4 py-3 text-[12px] text-ink-500">
      <span class="font-semibold text-ink-700">{{ vendors.length }} {{ tr('on the map', 'على الخريطة') }}</span>
      <span class="text-ink-300">{{ tr('Tap a pin for details', 'اضغطي على العلامة للتفاصيل') }}</span>
    </div>
  </div>
</template>

<style>
.farahna-pin span {
  display: block;
  width: 26px;
  height: 26px;
  border-radius: 50% 50% 50% 0;
  transform: rotate(-45deg);
  background: var(--color-primary-700);
  border: 3px solid #fff;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.35);
}
</style>
