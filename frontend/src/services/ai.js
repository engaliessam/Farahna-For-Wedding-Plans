import api from './api'

/** AI features (farahna/AI_FEATURES.md). Every endpoint answers even without an API key. */
export const getAiStatus = () => api.get('/ai/status').then((r) => r.data.data)
export const plannerTurn = (payload) => api.post('/ai/planner', payload).then((r) => r.data.data)
export const splitBudget = (payload) => api.post('/ai/budget', payload).then((r) => r.data.data)
export const buildTimeline = (payload) => api.post('/ai/timeline', payload).then((r) => r.data.data)
export const getReviewSummary = (vendorId) => api.get(`/vendors/${vendorId}/reviews/summary`).then((r) => r.data.data)

export const draftInquiryReply = (inquiryId, payload) => api.post(`/vendor/ai/inquiries/${inquiryId}/reply`, payload).then((r) => r.data.data)
export const writeListing = (payload) => api.post('/vendor/ai/listing', payload).then((r) => r.data.data)
export const getVendorInsights = () => api.get('/vendor/ai/insights').then((r) => r.data.data)
export const aiCheckReview = (reviewId) => api.post(`/admin/reviews/${reviewId}/ai-check`).then((r) => r.data.data)
export const tryOnDress = (form) => api.post('/ai/try-on', form, { timeout: 70000 }).then((r) => r.data.data)
