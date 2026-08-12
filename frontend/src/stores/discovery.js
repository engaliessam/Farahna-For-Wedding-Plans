import { defineStore } from 'pinia'
import { searchVendors } from '@/services/api'
import { searchLocal } from '@/data/mock'
import { demoDataEnabled } from '@/services/data'

// Discovery state: category + sort + q drive the results. Tries the live API;
// falls back to client-side filtered + sorted mock data so it works offline too.
export const useDiscoveryStore = defineStore('discovery', {
  state: () => ({
    category: 'hall',
    sort: 'recommended',
    q: '',
    view: 'grid', // grid | map
    results: [],
    total: 0,
    loading: false,
    live: false,
    error: '',
  }),
  actions: {
    async load() {
      this.loading = true
      this.error = ''
      const params = { category: this.category, sort: this.sort, q: this.q }
      try {
        const res = await searchVendors(params)
        const data = res?.data || []
        this.results = data
        this.total = res.meta?.total ?? data.length
        this.live = true
      } catch (error) {
        this.results = demoDataEnabled ? searchLocal(params) : []
        this.total = this.results.length
        this.live = false
        this.error = demoDataEnabled ? '' : (error.response?.data?.message || 'Marketplace data is temporarily unavailable.')
      } finally {
        this.loading = false
      }
    },
  },
})
