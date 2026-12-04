// Data-access layer. Public discovery may use explicitly enabled development
// fixtures, but authenticated reads and every mutation are server-authoritative.

import api from './api'

export const getCategories = () => api.get('/categories').then((r) => r.data.data)
export const getVendors = (params) => api.get('/vendors', { params }).then((r) => r.data.data)
export const getVendor = (slug) => api.get(`/vendors/${slug}`).then((r) => r.data.data)

export const getVendorContact = (vendorId, channel = 'phone') => api.get(`/vendors/${vendorId}/contact`, { params: { channel } }).then((r) => r.data.data)

// Customer wishlist. Keep the paginated response intact so callers can hydrate
// every page instead of silently treating the first 20 vendors as the full list.
export const getFavorites = (params = {}) => api.get('/favorites', { params }).then((r) => r.data)
export const addFavorite = (vendorId) => api.post('/favorites', { vendor_id: vendorId }).then((r) => r.data.data)
export const removeFavorite = (vendorId) => api.delete(`/favorites/${vendorId}`)

// Public free-time picker and vendor CRM calendar.
export const getPublicAvailability = (slug, params = {}) => api.get(`/vendors/${slug}/availability`, { params }).then((r) => r.data.data)
export const getVendorCalendar = (params = {}) => api.get('/vendor/crm/calendar', { params }).then((r) => r.data.data)
export const createAvailability = (payload) => api.post('/vendor/crm/availability', payload).then((r) => r.data.data)
export const updateAvailability = (id, payload) => api.patch(`/vendor/crm/availability/${id}`, payload).then((r) => r.data.data)
export const deleteAvailability = (id) => api.delete(`/vendor/crm/availability/${id}`)
export const createAppointment = (payload) => api.post('/vendor/crm/appointments', payload).then((r) => r.data.data)
export const updateAppointment = (id, payload) => api.patch(`/vendor/crm/appointments/${id}`, payload).then((r) => r.data.data)
export const deleteAppointment = (id) => api.delete(`/vendor/crm/appointments/${id}`)

// Authenticated dashboards are always server-authoritative. An outage must be
// visible to the operator instead of silently replacing business facts with
// browser fixtures.
export const getVendorDashboard = () => api.get('/vendor/overview').then((r) => r.data.data)
export const getAdminDashboard = () => api.get('/admin/dashboard').then((r) => r.data.data)

// Mutations have no offline fallback — they require the live API.
export const createInquiry = (payload, idempotencyKey) =>
  api.post('/inquiries', payload, {
    headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : {},
  }).then((r) => r.data.data)

// Auth (Sanctum). These deliberately have no data-layer fallback: production
// authentication state must always come from Laravel, never a mock response.
export const authRegister = (p) => api.post('/auth/register', p).then((r) => r.data)
export const authLogin = (p) => api.post('/auth/login', p).then((r) => r.data)
export const authOtpRequest = (p) => api.post('/auth/otp/request', p).then((r) => r.data)
export const authOtpVerify = (p) => api.post('/auth/otp/verify', p).then((r) => r.data)
export const authResendEmailVerification = (p) => api.post('/auth/email/verification/request', p).then((r) => r.data)
export const authVerifyEmail = (p) => api.post('/auth/email/verify', p).then((r) => r.data)
export const authForgotPassword = (p) => api.post('/auth/password/forgot', p).then((r) => r.data)
export const authResetPassword = (p) => api.post('/auth/password/reset', p).then((r) => r.data)
export const authMe = () => api.get('/auth/me').then((r) => r.data.data)
export const authLogout = () => api.post('/auth/logout')
export const updateAccountProfile = (payload) => api.put('/account/profile', payload).then((r) => r.data.data)

// Authenticated admin reads also fail closed; invented analytics are unsafe.
export const getFunnel = () => api.get('/admin/funnel').then((r) => r.data.data)
export const adminApprove = (id) => api.patch(`/admin/vendors/${id}/approve`, { commission_rate: 10, roi_threshold: 0 }).then((r) => r.data.data)

export const getMarketplacePlans = () => api.get('/marketplace/plans').then((r) => r.data.data)
export const changeVendorPlan = (planCode, idempotencyKey = null) => api.post('/vendor/billing/subscription', { plan_code: planCode }, {
  headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : {},
}).then((r) => r.data.data)
export const renewVendorSubscription = (idempotencyKey) => api.post('/vendor/billing/subscription/renew', {}, {
  headers: { 'Idempotency-Key': idempotencyKey },
}).then((r) => r.data.data)
export const cancelVendorSubscription = () => api.delete('/vendor/billing/subscription').then((r) => r.data.data)
export const getSubscriptionOrders = (params = {}) => api.get('/vendor/billing/orders', { params }).then((r) => r.data)
export const confirmSubscriptionOrderTest = (publicId) => api.post(`/vendor/billing/orders/${publicId}/test-confirm`).then((r) => r.data.data)
export const createPromotion = (payload, idempotencyKey) => api.post('/vendor/promotions', payload, {
  headers: { 'Idempotency-Key': idempotencyKey },
}).then((r) => r.data.data)
export const getPromotionOrders = (params = {}) => api.get('/vendor/promotion-orders', { params }).then((r) => r.data)
export const confirmPromotionOrderTest = (publicId) => api.post(`/vendor/promotion-orders/${publicId}/test-confirm`).then((r) => r.data.data)
export const adminReject = (id, reason = 'Rejected') => api.patch(`/admin/vendors/${id}/reject`, { reason }).then((r) => r.data.data)
export const adminFeature = (id) => api.patch(`/admin/vendors/${id}/feature`).then((r) => r.data.data)
export const adminSuspend = (id) => api.patch(`/admin/vendors/${id}/suspend`).then((r) => r.data.data)

// Vendor "claim your profile". Ownership data must never fall back to a browser fixture.
export const claimableVendors = (q = '') => api.get('/vendor/claimable', { params: { q } }).then((r) => r.data.data)
export const claimRequestOtp = (id) => api.post(`/vendor/claim/${id}/otp`).then((r) => r.data)
export const claimVendor = (id, code) => api.post(`/vendor/claim/${id}`, { code }).then((r) => r.data.data)

// Inquiry → booking loop (mutations require a real token and server confirmation).
export const bookingComplete = (id) => api.patch(`/bookings/${id}/complete`).then((r) => r.data.data)
export const getCustomerInquiries = (params = {}) => api.get('/inquiries', { params }).then((r) => r.data)
export const acceptQuoteVersion = (id) => api.post(`/quote-versions/${id}/accept`).then((r) => r.data.data)

// Payments (Paymob, or test mode). initiate returns { mode:'redirect',url } or { mode:'test',payment_id }.
export const payInitiate = (bookingId, type = 'deposit', idempotencyKey = null) => api.post(`/bookings/${bookingId}/pay`, { type }, {
  headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : {},
}).then((r) => r.data.data)
export const payTestConfirm = (paymentId) => api.post(`/payments/${paymentId}/test-confirm`).then((r) => r.data.data)

// Participant-scoped booking conversations.
export const getConversations = (cursor = null) => api.get('/conversations', { params: cursor ? { cursor } : {} }).then((r) => r.data)
export const getConversationMessages = (conversationId, cursor = null) => api.get(`/conversations/${conversationId}/messages`, { params: cursor ? { cursor } : {} }).then((r) => r.data)
export const sendConversationMessage = (conversationId, payload) => api.post(`/conversations/${conversationId}/messages`, payload).then((r) => r.data.data)
export const markConversationRead = (conversationId, sequence) => api.patch(`/conversations/${conversationId}/read`, { sequence })

// User-scoped in-app notifications. These never fall back to demo data.
export const getNotifications = (params = {}) => api.get('/notifications', { params }).then((r) => r.data)
export const getNotificationUnreadCount = () => api.get('/notifications/unread-count').then((r) => r.data.data.count)
export const markNotificationRead = (notificationId) => api.patch(`/notifications/${notificationId}/read`).then((r) => r.data.data)
export const markAllNotificationsRead = () => api.patch('/notifications/read-all')

// Customer/vendor support and capability-gated staff operations.
export const getSupportTickets = (params = {}) => api.get('/support/tickets', { params }).then((r) => r.data)
export const getSupportTicket = (ticketId, cursor = null) => api.get(`/support/tickets/${ticketId}`, { params: cursor ? { cursor } : {} }).then((r) => r.data)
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
