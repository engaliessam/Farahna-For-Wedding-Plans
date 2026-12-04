import { defineStore } from 'pinia'
import { addFavorite, getFavorites, removeFavorite } from '@/services/data'
import { useAuthStore } from '@/stores/auth'

let hydrationRequest = null

function messageFor(error, fallback) {
  return Object.values(error.response?.data?.errors || {})[0]?.[0]
    || error.response?.data?.message
    || fallback
}

export const useFavouritesStore = defineStore('favourites', {
  state: () => ({
    vendors: [],
    hydrated: false,
    hydratedUserId: null,
    loading: false,
    error: '',
    pendingIds: [],
  }),
  getters: {
    has: (state) => (vendorOrKey) => {
      const id = typeof vendorOrKey === 'object' ? vendorOrKey?.id : vendorOrKey
      const slug = typeof vendorOrKey === 'object' ? vendorOrKey?.slug : vendorOrKey
      return state.vendors.some((vendor) => (
        (Number.isFinite(Number(id)) && Number(vendor.id) === Number(id))
        || (typeof slug === 'string' && vendor.slug === slug)
      ))
    },
    count: (state) => state.vendors.length,
    isPending: (state) => (vendorId) => state.pendingIds.includes(Number(vendorId)),
  },
  actions: {
    clear() {
      this.vendors = []
      this.hydrated = false
      this.hydratedUserId = null
      this.loading = false
      this.error = ''
      this.pendingIds = []
    },
    async hydrate(force = false) {
      const auth = useAuthStore()
      const userId = Number(auth.user?.id)

      if (!auth.isAuthenticated || auth.role !== 'customer' || !Number.isFinite(userId)) {
        this.clear()
        return []
      }

      if (this.hydratedUserId !== userId) this.clear()
      if (this.hydrated && !force) return this.vendors
      // Do not let a manual refresh race an optimistic add/remove and replace it
      // with a response captured just before the mutation committed.
      if (this.pendingIds.length) return this.vendors
      if (hydrationRequest?.userId === userId) return hydrationRequest.promise

      this.hydratedUserId = userId
      this.loading = true
      this.error = ''

      const request = (async () => {
        const first = await getFavorites({ page: 1 })
        const pages = [first]
        const lastPage = Math.max(1, Number(first.meta?.last_page) || 1)

        for (let page = 2; page <= lastPage; page += 1) {
          pages.push(await getFavorites({ page }))
        }

        const unique = new Map()
        pages.flatMap((response) => response.data || []).forEach((vendor) => {
          if (vendor?.id !== null && vendor?.id !== undefined) unique.set(Number(vendor.id), vendor)
        })

        if (Number(useAuthStore().user?.id) === userId) {
          this.vendors = [...unique.values()]
          this.hydrated = true
        }

        return this.vendors
      })()

      hydrationRequest = { userId, promise: request }

      try {
        return await request
      } catch (error) {
        this.hydrated = false
        this.error = messageFor(error, 'Favourites could not be loaded.')
        throw error
      } finally {
        if (hydrationRequest?.promise === request) hydrationRequest = null
        if (this.hydratedUserId === userId) this.loading = false
      }
    },
    async toggle(vendor) {
      const auth = useAuthStore()
      if (!auth.isAuthenticated || auth.role !== 'customer') {
        throw new Error('Sign in with a customer account to save vendors.')
      }

      const vendorId = Number(vendor?.id)
      if (!Number.isFinite(vendorId)) throw new Error('This vendor cannot be saved right now.')

      await this.hydrate()
      if (this.isPending(vendorId)) return this.has(vendorId)

      const existing = this.vendors.find((item) => Number(item.id) === vendorId)
      this.pendingIds.push(vendorId)
      this.error = ''

      if (existing) this.vendors = this.vendors.filter((item) => Number(item.id) !== vendorId)
      else this.vendors.push(vendor)

      try {
        if (existing) {
          await removeFavorite(vendorId)
          return false
        }

        try {
          await addFavorite(vendorId)
        } catch (error) {
          // A duplicate response means another tab already saved it. The desired
          // state is satisfied, so keep the authoritative UI state as saved.
          if (error.response?.status !== 409) throw error
        }
        return true
      } catch (error) {
        if (existing) this.vendors.push(existing)
        else this.vendors = this.vendors.filter((item) => Number(item.id) !== vendorId)
        this.error = messageFor(error, 'Favourites could not be updated.')
        throw error
      } finally {
        this.pendingIds = this.pendingIds.filter((id) => id !== vendorId)
      }
    },
  },
})
