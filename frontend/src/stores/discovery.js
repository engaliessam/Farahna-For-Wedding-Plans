import { defineStore } from 'pinia'
import { searchVendors } from '@/services/api'

// Discovery state is authoritative: the URL query (q, sort and filters) is
// the source of truth, so results can be shared and survive Back/refresh.
export const FILTER_KEYS = ['q', 'sort', 'area_id', 'price_max', 'guests', 'available_on']

export const useDiscoveryStore = defineStore('discovery', {
  state: () => ({
    category: 'hall',
    sort: 'recommended',
    q: '',
    area_id: '',
    price_max: '',
    guests: '',
    available_on: '',
    view: 'grid', // grid | map
    results: [],
    total: 0,
    loading: false,
    live: false,
    error: '',
    requestId: 0,
  }),
  getters: {
    activeFilterCount: (s) => ['area_id', 'price_max', 'guests', 'available_on'].filter((key) => s[key] !== '' && s[key] != null).length,
  },
  actions: {
    fromQuery(query) {
      this.q = String(query.q || '')
      this.sort = String(query.sort || 'recommended')
      this.area_id = query.area_id ? String(query.area_id) : ''
      this.price_max = query.price_max ? String(query.price_max) : ''
      this.guests = query.guests ? String(query.guests) : ''
      this.available_on = query.available_on ? String(query.available_on) : ''
      this.view = query.view === 'map' ? 'map' : 'grid'
    },
    toQuery() {
      const query = {}
      for (const key of FILTER_KEYS) {
        const value = this[key]
        if (value === '' || value == null) continue
        if (key === 'sort' && value === 'recommended') continue
        query[key] = String(value)
      }
      // The map view is part of the link too, so a shared "?view=map" opens the map.
      if (this.view === 'map') query.view = 'map'
      return query
    },
    async load() {
      const requestId = ++this.requestId
      this.loading = true
      this.error = ''
      // The API rejects empty values (422), so only send filters that are set.
      const params = { category: this.category, sort: this.sort }
      if (this.q.trim()) params.q = this.q.trim()
      if (this.area_id) params.area_id = Number(this.area_id)
      if (this.price_max) params.price_max = Number(this.price_max)
      if (this.guests && this.category === 'hall') params.guests = Number(this.guests)
      if (this.available_on) params.available_on = this.available_on
      try {
        const res = await searchVendors(params)
        if (requestId !== this.requestId) return // a newer search already started
        const data = res?.data || []
        this.results = data
        this.total = res.meta?.total ?? data.length
        this.live = true
      } catch (error) {
        if (requestId !== this.requestId) return
        this.results = []
        this.total = 0
        this.live = false
        this.error = error.response?.data?.message || 'Marketplace data is temporarily unavailable.'
      } finally {
        if (requestId === this.requestId) this.loading = false
      }
    },
  },
})
