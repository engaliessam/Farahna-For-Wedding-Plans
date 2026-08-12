import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const routes = [
  { path: '/', name: 'home', component: () => import('@/views/HomeView.vue') },
  { path: '/:category(halls|makeup|photographers|dress-stores)', name: 'category', component: () => import('@/views/DiscoveryView.vue') },
  { path: '/vendor/:slug', name: 'vendor', component: () => import('@/views/VendorProfileView.vue') },
  { path: '/compare', name: 'compare', component: () => import('@/views/CompareView.vue') },
  { path: '/claim', name: 'claim', component: () => import('@/views/ClaimView.vue'), meta: { auth: 'vendor' } },
  { path: '/login', name: 'login', component: () => import('@/views/AuthView.vue'), meta: { bare: true } },
  { path: '/account', name: 'account', component: () => import('@/views/CustomerDashboard.vue'), meta: { bare: true, auth: 'customer' } },
  { path: '/dashboard', name: 'vendor-dashboard', component: () => import('@/views/VendorDashboard.vue'), meta: { bare: true, auth: 'vendor' } },
  { path: '/admin', name: 'admin', component: () => import('@/views/AdminDashboard.vue'), meta: { bare: true, auth: 'admin' } },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

// Auth guard: protect dashboards; send unauthenticated users to login, and
// already-authenticated users away from the login page to their own home.
router.beforeEach((to) => {
  const auth = useAuthStore()
  if (to.meta.auth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  if (to.name === 'login' && auth.isAuthenticated) {
    return auth.homeRoute
  }
})

export default router
