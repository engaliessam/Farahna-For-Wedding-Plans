import { defineStore } from 'pinia'

// Global auth state, persisted to localStorage so a refresh / navigation keeps you logged in.
// Works in demo mode (role chosen on the login screen) and with the real API (token from Sanctum).
export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: JSON.parse(localStorage.getItem('farahna_user') || 'null'), // { name, email, role }
    token: localStorage.getItem('token') || null,
  }),
  getters: {
    isAuthenticated: (s) => !!s.user,
    role: (s) => s.user?.role || null,
    isVendor: (s) => s.user?.role === 'vendor',
    isAdmin: (s) => s.user?.role === 'admin' || s.user?.role === 'pr_agent',
    // Where this role's "home" / dashboard lives.
    homeRoute: (s) => {
      if (s.user?.role === 'vendor') return '/dashboard'
      if (s.user?.role === 'admin' || s.user?.role === 'pr_agent') return '/admin'
      return '/account'
    },
  },
  actions: {
    setAuth(user, token = null) {
      this.user = user
      this.token = token
      localStorage.setItem('farahna_user', JSON.stringify(user))
      if (token) localStorage.setItem('token', token)
    },
    logout() {
      this.user = null
      this.token = null
      localStorage.removeItem('farahna_user')
      localStorage.removeItem('token')
    },
  },
})
