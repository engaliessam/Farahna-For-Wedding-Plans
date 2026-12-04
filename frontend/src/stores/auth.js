import { defineStore } from 'pinia'
import { authLogout, authMe } from '@/services/data'

const USER_KEY = 'farahna_user'
const TOKEN_KEY = 'token'
const TOKEN_EXPIRY_KEY = 'farahna_token_expires_at'

// Authentication is always authoritative. Public catalogue fixtures may still
// be enabled explicitly during UI work, but they can never create a session.
export const demoAuthEnabled = false

let hydrationPromise = null

function readJson(key) {
  try {
    const value = localStorage.getItem(key)
    return value ? JSON.parse(value) : null
  } catch {
    return null
  }
}

function readValue(key) {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

function writeValue(key, value) {
  try {
    if (value === null || value === undefined || value === '') localStorage.removeItem(key)
    else localStorage.setItem(key, typeof value === 'string' ? value : JSON.stringify(value))
  } catch {
    // Storage can be unavailable in hardened/private browser contexts.
  }
}

function tokenExpired(expiresAt) {
  if (!expiresAt) return true
  const timestamp = Date.parse(expiresAt)
  return !Number.isFinite(timestamp) || timestamp <= Date.now()
}

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: readJson(USER_KEY),
    token: readValue(TOKEN_KEY),
    tokenExpiresAt: readValue(TOKEN_EXPIRY_KEY),
    hydrated: false,
    hydrating: false,
    loggingOut: false,
    expiryTimer: null,
  }),
  getters: {
    isAuthenticated: (state) => Boolean(
      state.user
      && state.token
      && !tokenExpired(state.tokenExpiresAt),
    ),
    role: (state) => state.user?.role || null,
    capabilities: (state) => Array.isArray(state.user?.capabilities) ? state.user.capabilities : [],
    isVendor: (state) => state.user?.role === 'vendor',
    isAdmin: (state) => state.user?.role === 'admin' || state.user?.role === 'pr_agent',
    hasAnyRole: (state) => (roles) => {
      const allowed = Array.isArray(roles) ? roles : [roles]
      return allowed.includes(state.user?.role)
    },
    hasCapabilities: (state) => (capabilities) => {
      const required = Array.isArray(capabilities) ? capabilities : [capabilities]
      if (state.user?.role === 'admin') return true
      const granted = Array.isArray(state.user?.capabilities) ? state.user.capabilities : []
      return required.every((capability) => granted.includes(capability))
    },
    homeRoute: (state) => {
      if (state.user?.role === 'vendor') return '/dashboard'
      if (state.user?.role === 'admin' || state.user?.role === 'pr_agent') return '/admin'
      return '/account'
    },
  },
  actions: {
    acceptAuthResponse(response) {
      this.setAuth(response.data, response.token, response.token_expires_at)
    },
    setAuth(user, token = this.token, tokenExpiresAt = this.tokenExpiresAt) {
      this.user = user
      this.token = token
      this.tokenExpiresAt = tokenExpiresAt
      this.hydrated = true

      writeValue(USER_KEY, user)
      writeValue(TOKEN_KEY, this.token)
      writeValue(TOKEN_EXPIRY_KEY, this.tokenExpiresAt)
      this.scheduleExpiry()
    },
    setDemoAuth() {
      // Retained temporarily as a no-op for old UI bundles. A browser-only
      // identity must never satisfy authenticated route guards.
      return false
    },
    async hydrate() {
      if (this.hydrated) return this.isAuthenticated
      if (hydrationPromise) return hydrationPromise

      hydrationPromise = (async () => {
        this.hydrating = true

        try {
          if (!this.token || tokenExpired(this.tokenExpiresAt)) {
            this.clearLocalSession()
            this.hydrated = true
            return false
          }

          const tokenAtStart = this.token
          const user = await authMe()

          if (this.token !== tokenAtStart) return false

          this.user = user
          this.hydrated = true
          writeValue(USER_KEY, user)
          this.scheduleExpiry()

          return true
        } catch {
          this.clearLocalSession()
          this.hydrated = true
          return false
        } finally {
          this.hydrating = false
          hydrationPromise = null
        }
      })()

      return hydrationPromise
    },
    async logout() {
      if (this.loggingOut) return
      this.loggingOut = true

      try {
        if (this.token) await authLogout()
      } catch {
        // A revoked/expired token or an offline API must not trap the user in
        // the local session after the server logout was attempted.
      } finally {
        this.clearLocalSession()
        this.hydrated = true
        this.loggingOut = false
      }
    },
    clearLocalSession() {
      if (this.expiryTimer) window.clearTimeout(this.expiryTimer)
      this.user = null
      this.token = null
      this.tokenExpiresAt = null
      this.expiryTimer = null
      writeValue(USER_KEY, null)
      writeValue(TOKEN_KEY, null)
      writeValue(TOKEN_EXPIRY_KEY, null)
    },
    scheduleExpiry() {
      if (this.expiryTimer) window.clearTimeout(this.expiryTimer)
      this.expiryTimer = null

      if (!this.tokenExpiresAt) return

      const delay = Date.parse(this.tokenExpiresAt) - Date.now()
      if (delay <= 0) {
        this.clearLocalSession()
        return
      }

      this.expiryTimer = window.setTimeout(() => {
        if (tokenExpired(this.tokenExpiresAt)) this.clearLocalSession()
        else this.scheduleExpiry()
      }, Math.min(delay, 2_147_483_647))
    },
  },
})
