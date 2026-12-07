import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const routes = [
  { path: '/', name: 'home', component: () => import('@/views/HomeView.vue') },
  { path: '/:category(halls|makeup|photographers|dress-stores)', name: 'category', component: () => import('@/views/DiscoveryView.vue') },
  { path: '/vendor/:slug', name: 'vendor', component: () => import('@/views/VendorProfileView.vue') },
  { path: '/planner', name: 'planner', component: () => import('@/views/PlannerView.vue') },
  { path: '/compare', name: 'compare', component: () => import('@/views/CompareView.vue') },
  { path: '/join', name: 'vendor-join', component: () => import('@/views/VendorApplyView.vue'), meta: { requiresAuth: true, roles: ['vendor'] } },
  { path: '/claim', name: 'claim', component: () => import('@/views/ClaimView.vue'), meta: { requiresAuth: true, roles: ['vendor'] } },
  { path: '/login', name: 'login', component: () => import('@/views/AuthView.vue'), meta: { bare: true, guestOnly: true } },
  { path: '/account', name: 'account', component: () => import('@/views/CustomerDashboard.vue'), meta: { bare: true, requiresAuth: true, roles: ['customer'] } },
  { path: '/dashboard', name: 'vendor-dashboard', component: () => import('@/views/VendorDashboard.vue'), meta: { bare: true, requiresAuth: true, roles: ['vendor'] } },
  { path: '/admin', name: 'admin', component: () => import('@/views/AdminDashboard.vue'), meta: { bare: true, requiresAuth: true, roles: ['admin', 'pr_agent'] } },
  { path: '/:page(about|for-vendors|help|contact)', name: 'info', component: () => import('@/views/InfoView.vue') },
  { path: '/:doc(privacy|terms)', name: 'legal', component: () => import('@/views/LegalView.vue') },
  { path: '/favorites', redirect: { path: '/account', query: { section: 'favourites' } } },
  { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/views/NotFoundView.vue') },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

// Hydrate the persisted bearer session from Laravel before trusting cached
// role/capability data. Client guards improve UX; backend authorization remains
// the security boundary.
router.beforeEach(async (to) => {
  const auth = useAuthStore()

  await auth.hydrate()

  if (to.meta.guestOnly && auth.isAuthenticated) return auth.homeRoute

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.roles && !auth.hasAnyRole(to.meta.roles)) {
    return to.path === auth.homeRoute ? { name: 'home' } : auth.homeRoute
  }

  if (to.meta.capabilities && !auth.hasCapabilities(to.meta.capabilities)) {
    return to.path === auth.homeRoute ? { name: 'home' } : auth.homeRoute
  }
})

export default router
