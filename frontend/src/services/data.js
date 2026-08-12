// Data-access layer: calls the live Laravel API (Deliverable 3) and falls back
// to mock data when the backend isn't running — so the app works offline now
// and against the real API once `php artisan serve` is up. Each call returns
// { data, live } so views can show a "demo data" hint when offline.

import api from './api'
import * as mock from '@/data/mock'
import { vendor as mockVendor, admin as mockAdmin } from '@/data/dashboard'

export const demoDataEnabled = import.meta.env.DEV
  && import.meta.env.VITE_ENABLE_DEMO_DATA === 'true'

async function tryApi(fn, fallback) {
  try {
    return { data: await fn(), live: true }
  } catch (error) {
    if (!demoDataEnabled) throw error
    return { data: fallback, live: false }
  }
}

export const getCategories = () =>
  tryApi(() => api.get('/categories').then((r) => r.data.data), mock.categories)

export const getVendors = (params) =>
  tryApi(() => api.get('/vendors', { params }).then((r) => r.data.data), mock.vendors)

export const getVendor = (slug) =>
  tryApi(() => api.get(`/vendors/${slug}`).then((r) => r.data.data), mock.getVendorBySlug(slug))

export const getVendorContact = (vendorId) => api.get(`/vendors/${vendorId}/contact`).then((r) => r.data.data)

export const getVendorDashboard = () =>
  tryApi(() => api.get('/vendor/overview').then((r) => r.data.data), mockVendor)

export const getAdminDashboard = () =>
  tryApi(() => api.get('/admin/dashboard').then((r) => r.data.data), mockAdmin)

// Mutations have no offline fallback — they require the live API.
export const createInquiry = (payload) =>
  api.post('/inquiries', payload).then((r) => r.data.data)

// Auth (Sanctum). These reject when the API is offline; the UI handles a demo fallback.
export const authRegister = (p) => api.post('/auth/register', p).then((r) => r.data)
export const authLogin = (p) => api.post('/auth/login', p).then((r) => r.data)
export const authOtpRequest = (p) => api.post('/auth/otp/request', p).then((r) => r.data)
export const authOtpVerify = (p) => api.post('/auth/otp/verify', p).then((r) => r.data)
export const authVerifyEmail = (p) => api.post('/auth/email/verify', p).then((r) => r.data)

// Admin: funnel analytics + vendor management. Reads fall back to demo data;
// mutations require a real admin token (callers handle the offline/demo case).
const mockFunnel = {
  range_days: 30,
  steps: [
    { key: 'vendor_view', label: 'Vendor views', count: 1840, rate: null },
    { key: 'inquiry_started', label: 'Inquiries started', count: 412, rate: 22.4 },
    { key: 'inquiry_submitted', label: 'Inquiries sent', count: 286, rate: 69.4 },
    { key: 'booking', label: 'Bookings', count: 64, rate: 22.4 },
    { key: 'paid', label: 'Paid', count: 41, rate: 64.1 },
  ],
  top_vendors: [
    { vendor: 'Marassi Beach Venue', views: 320 },
    { vendor: 'Nile Pearl Ballroom', views: 268 },
    { vendor: 'Lumière Studio', views: 240 },
  ],
}
export const getFunnel = () => tryApi(() => api.get('/admin/funnel').then((r) => r.data.data), mockFunnel)
export const adminVendors = (q = '') => tryApi(() => api.get('/admin/vendors', { params: { q } }).then((r) => r.data.data), [])
export const adminApprove = (id) => api.patch(`/admin/vendors/${id}/approve`, { commission_rate: 10, roi_threshold: 0 }).then((r) => r.data.data)

export const getMarketplacePlans = () => api.get('/marketplace/plans').then((r) => r.data.data)
export const changeVendorPlan = (planCode) => api.post('/vendor/billing/subscription', { plan_code: planCode }).then((r) => r.data.data)
export const createPromotion = (payload) => api.post('/vendor/promotions', payload).then((r) => r.data.data)
export const adminReject = (id, reason = 'Rejected') => api.patch(`/admin/vendors/${id}/reject`, { reason }).then((r) => r.data.data)
export const adminFeature = (id) => api.patch(`/admin/vendors/${id}/feature`).then((r) => r.data.data)
export const adminSuspend = (id) => api.patch(`/admin/vendors/${id}/suspend`).then((r) => r.data.data)

// Vendor "claim your profile" — find unclaimed leads (e.g. Google-Places seeded) and claim one.
const mockClaimable = [
  { id: 9001, name: 'Le Jardin Garden Hall', category: 'Wedding Halls', area: 'Sheikh Zayed', address: 'Sheikh Zayed, Giza', rating: 4.3 },
  { id: 9002, name: 'Sunset Marquee North Coast', category: 'Wedding Halls', area: 'North Coast', address: 'Sidi Abdel Rahman', rating: 4.1 },
  { id: 9003, name: 'Villa Rosa Events', category: 'Wedding Halls', area: 'Maadi', address: 'Corniche, Maadi', rating: 4.0 },
]
export const claimableVendors = (q = '') => tryApi(() => api.get('/vendor/claimable', { params: { q } }).then((r) => r.data.data), mockClaimable)
export const claimRequestOtp = (id) => api.post(`/vendor/claim/${id}/otp`).then((r) => r.data)
export const claimVendor = (id, code) => api.post(`/vendor/claim/${id}`, { code }).then((r) => r.data.data)

// Inquiry → booking loop (mutations require a real token; UI falls back to optimistic demo).
export const bookingComplete = (id) => api.patch(`/bookings/${id}/complete`).then((r) => r.data.data)

// Payments (Paymob, or test mode). initiate returns { mode:'redirect',url } or { mode:'test',payment_id }.
export const payInitiate = (bookingId, type = 'deposit') => api.post(`/bookings/${bookingId}/pay`, { type }).then((r) => r.data.data)
export const payTestConfirm = (paymentId) => api.post(`/payments/${paymentId}/test-confirm`).then((r) => r.data.data)

// Participant-scoped booking conversations.
export const getConversations = () => api.get('/conversations').then((r) => r.data)
export const getConversationMessages = (conversationId) => api.get(`/conversations/${conversationId}/messages`).then((r) => r.data)
export const sendConversationMessage = (conversationId, payload) => api.post(`/conversations/${conversationId}/messages`, payload).then((r) => r.data.data)
export const markConversationRead = (conversationId, sequence) => api.patch(`/conversations/${conversationId}/read`, { sequence })

// Customer/vendor support and capability-gated staff operations.
export const getSupportTickets = (params = {}) => api.get('/support/tickets', { params }).then((r) => r.data)
export const getSupportTicket = (ticketId) => api.get(`/support/tickets/${ticketId}`).then((r) => r.data)
export const createSupportTicket = (payload) => api.post('/support/tickets', payload).then((r) => r.data.data)
export const replySupportTicket = (ticketId, payload) => api.post(`/support/tickets/${ticketId}/comments`, payload).then((r) => r.data.data)
export const updateSupportTicket = (ticketId, payload) => api.patch(`/support/tickets/${ticketId}`, payload).then((r) => r.data.data)

// Protected booking disputes and admin financial resolution.
export const getBookings = (params = {}) => api.get('/bookings', { params }).then((r) => r.data)
export const getDisputes = (params = {}) => api.get('/disputes', { params }).then((r) => r.data)
export const createBookingDispute = (bookingId, payload) => api.post(`/bookings/${bookingId}/disputes`, payload).then((r) => r.data.data)
export const resolveDispute = (disputeId, payload) => api.patch(`/admin/disputes/${disputeId}/resolve`, payload).then((r) => r.data)

// Booking-backed verified review workflow.
export const getReviewEligibilities = () => api.get('/review-eligibilities').then((r) => r.data.data)
export const submitReview = (vendorId, payload) => api.post(`/vendors/${vendorId}/reviews`, payload).then((r) => r.data.data)
export const getVendorReviews = () => api.get('/vendor/reviews').then((r) => r.data)
export const respondToReview = (reviewId, response) => api.patch(`/vendor/reviews/${reviewId}/respond`, { response }).then((r) => r.data.data)
export const getAdminReviews = (params = {}) => api.get('/admin/reviews', { params }).then((r) => r.data)
export const moderateReview = (reviewId, payload) => api.patch(`/admin/reviews/${reviewId}/moderate`, payload).then((r) => r.data.data)
