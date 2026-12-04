<script setup>
import { computed } from 'vue'

/* Inline icon set (paths from the prototype design). Stroke icons use
   currentColor outlines; `star` / `spark` are filled. */
const STROKE = {
  hall: '<path d="M4 21V11a8 8 0 0 1 16 0v10"/><path d="M3 21h18"/><path d="M9 21v-5a3 3 0 0 1 6 0v5"/>',
  camera: '<rect x="3" y="7" width="18" height="13" rx="3"/><circle cx="12" cy="13.5" r="3.5"/><path d="M8 7l1.5-2.5h5L16 7"/>',
  dress: '<path d="M9 3l3 2 3-2"/><path d="M9 3c0 2-1 3-2 5l2 1-2 9h10l-2-9 2-1c-1-2-2-3-2-5"/>',
  makeup: '<path d="M4 20l8-8"/><path d="M12 12l4-4 4 4-4 4z"/><path d="M14 6l2-2a2 2 0 0 1 3 3l-2 2"/>',
  pin: '<path d="M12 21s-7-6.2-7-11A7 7 0 0 1 19 10c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
  search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/>',
  sliders: '<path d="M4 7h11M19 7h1M4 12h4M12 12h8M4 17h9M17 17h3"/>',
  grid: '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
  map: '<path d="M9 4 4 6v14l5-2 6 2 5-2V4l-5 2-6-2z"/><path d="M9 4v14M15 6v14"/>',
  chevD: '<path d="M5 9l7 7 7-7"/>',
  chevL: '<path d="M15 5l-7 7 7 7"/>',
  chevR: '<path d="M9 5l7 7-7 7"/>',
  check: '<path d="M5 12.5l4.5 4.5L19 7"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  x: '<path d="M6 6l12 12M18 6L6 18"/>',
  cal: '<rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M3.5 9.5h17M8 3v4M16 3v4"/>',
  heart: '<path d="M12 20s-6.5-4.3-9-8.4C1.6 9 2.6 5.6 6 5.2c2-.2 3.3 1 4 2.3.7-1.3 2-2.5 4-2.3 3.4.4 4.4 3.8 3 6.4-2.5 4.1-9 8.4-9 8.4z"/>',
  globe: '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.5 2.4 2.5 14.6 0 17M12 3.5c-2.5 2.4-2.5 14.6 0 17"/>',
  bell: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
  shield: '<path d="M12 3l7 3v5c0 4.5-3 7.6-7 9-4-1.4-7-4.5-7-9V6z"/><path d="M9 12l2 2 4-4"/>',
  share: '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/>',
  menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
  users: '<circle cx="9" cy="8" r="3"/><path d="M3.5 19a5.5 5.5 0 0 1 11 0"/><path d="M16 6a3 3 0 0 1 0 6M21 19a5 5 0 0 0-3-4.6"/>',
}
const FILLED = {
  star: '<path d="M12 3l2.6 5.3 5.8.8-4.2 4.1 1 5.8L12 16.9 6.8 19l1-5.8L3.6 9.1l5.8-.8z"/>',
  spark: '<path d="M12 3c.5 4 1.8 5.5 6 6-4.2.5-5.5 2-6 6-.5-4-1.8-5.5-6-6 4.2-.5 5.5-2 6-6z"/>',
}

const props = defineProps({
  name: { type: String, required: true },
  size: { type: [Number, String], default: 20 },
  stroke: { type: [Number, String], default: 1.7 },
})
const filled = computed(() => props.name in FILLED)
const inner = computed(() => FILLED[props.name] || STROKE[props.name] || '')
</script>

<template>
  <svg viewBox="0 0 24 24" :width="size" :height="size" aria-hidden="true"
    :fill="filled ? 'currentColor' : 'none'"
    :stroke="filled ? 'none' : 'currentColor'"
    :stroke-width="filled ? 0 : stroke"
    stroke-linecap="round" stroke-linejoin="round"
    v-html="inner" />
</template>
