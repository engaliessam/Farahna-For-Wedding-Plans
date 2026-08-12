import { defineStore } from 'pinia'

// Saved/favourite vendors, persisted to localStorage (works without a backend).
const KEY = 'farahna_favourites'
const load = () => {
  try { return JSON.parse(localStorage.getItem(KEY)) || [] } catch { return [] }
}

export const useFavouritesStore = defineStore('favourites', {
  state: () => ({ slugs: load() }),
  getters: {
    has: (s) => (slug) => s.slugs.includes(slug),
    count: (s) => s.slugs.length,
  },
  actions: {
    toggle(slug) {
      if (!slug) return
      const i = this.slugs.indexOf(slug)
      if (i >= 0) this.slugs.splice(i, 1)
      else this.slugs.push(slug)
      try { localStorage.setItem(KEY, JSON.stringify(this.slugs)) } catch { /* ignore */ }
    },
  },
})
