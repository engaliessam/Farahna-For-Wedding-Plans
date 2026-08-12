import { defineStore } from 'pinia'

// Side-by-side compare (the design's "Compare" feature). Holds up to 4 vendors,
// persisted to localStorage so the selection survives navigation/reloads.
const KEY = 'farahna_compare'
const MAX = 4
const load = () => {
  try { return JSON.parse(localStorage.getItem(KEY)) || [] } catch { return [] }
}

export const useCompareStore = defineStore('compare', {
  state: () => ({ items: load() }),
  getters: {
    count: (s) => s.items.length,
    isFull: (s) => s.items.length >= MAX,
    has: (s) => (slug) => s.items.some((v) => v.slug === slug),
  },
  actions: {
    toggle(v) {
      const i = this.items.findIndex((x) => x.slug === v.slug)
      if (i >= 0) this.items.splice(i, 1)
      else if (this.items.length < MAX) this.items.push(v)
      this.persist()
    },
    replace(items) {
      this.items = (items || []).slice(0, MAX)
      this.persist()
    },
    remove(slug) {
      this.items = this.items.filter((v) => v.slug !== slug)
      this.persist()
    },
    clear() {
      this.items = []
      this.persist()
    },
    persist() {
      try { localStorage.setItem(KEY, JSON.stringify(this.items)) } catch { /* ignore */ }
    },
  },
})
