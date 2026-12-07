import api from './api'

export const fetchAdminVendors = (params = {}) => api.get('/admin/vendors', { params }).then((r) => r.data)
export const approveVendor = (id, payload) => api.patch(`/admin/vendors/${id}/approve`, payload).then((r) => r.data.data)
export const rejectVendor = (id, reason) => api.patch(`/admin/vendors/${id}/reject`, { reason }).then((r) => r.data.data)
export const setVendorFeatured = (id, featured, reason) => api.patch(`/admin/vendors/${id}/feature`, { featured, reason }).then((r) => r.data.data)
export const setVendorStatus = (id, status, reason) => api.patch(`/admin/vendors/${id}/suspend`, { status, reason }).then((r) => r.data.data)

export const fetchAdminMedia = (params = {}) => api.get('/admin/media', { params }).then((r) => r.data)
export const moderateMedia = (id, status, reason = null) => api.patch(`/admin/media/${id}/moderate`, { status, reason }).then((r) => r.data.data)
export const fetchVendorMedia = (params = {}) => api.get('/vendor/media', { params }).then((r) => r.data)
export const uploadVendorMedia = (vendorId, file, fields = {}) => {
  const body = new FormData()
  body.append('file', file)
  Object.entries(fields).forEach(([key, value]) => {
    if (value !== null && value !== undefined && value !== '') body.append(key, value)
  })
  return api.post(`/vendors/${vendorId}/media`, body).then((r) => r.data.data)
}
export const fetchOwnerMediaBlob = (id) => api.get(`/media/${id}/owner-content`, { responseType: 'blob' }).then((r) => URL.createObjectURL(r.data))
export const setMediaCover = (id) => api.patch(`/vendor/media/${id}/cover`).then((r) => r.data.data)
export const deleteMedia = (id) => api.delete(`/vendor/media/${id}`)

export const fetchVendorOverview = () => api.get('/vendor/overview').then((r) => r.data.data)
export const updateVendorProfile = (payload) => api.put('/vendor/profile', payload).then((r) => r.data.data)
export const fetchVendorInquiries = (params = {}) => api.get('/vendor/inquiries', { params }).then((r) => r.data)
export const updateVendorInquiry = (id, status) => api.patch(`/vendor/inquiries/${id}`, { status }).then((r) => r.data.data)
export const createInquiryQuote = (id, payload) => api.post(`/inquiries/${id}/quotes`, payload).then((r) => r.data.data)
export const fetchBookings = (params = {}) => api.get('/bookings', { params }).then((r) => r.data)
export const completeBooking = (id) => api.patch(`/bookings/${id}/complete`).then((r) => r.data.data)
export const cancelBooking = (id, reason) => api.patch(`/bookings/${id}/cancel`, { reason }).then((r) => r.data.data)

export const fetchVendorPackages = () => api.get('/vendor/packages').then((r) => r.data.data)
export const createVendorPackage = (payload) => api.post('/vendor/packages', payload).then((r) => r.data.data)
export const updateVendorPackage = (id, payload) => api.patch(`/vendor/packages/${id}`, payload).then((r) => r.data.data)
export const archiveVendorPackage = (id) => api.delete(`/vendor/packages/${id}`)
export const fetchVendorServices = () => api.get('/vendor/services').then((r) => r.data.data)
export const createVendorService = (payload) => api.post('/vendor/services', payload).then((r) => r.data.data)
export const updateVendorService = (id, payload) => api.patch(`/vendor/services/${id}`, payload).then((r) => r.data.data)
export const archiveVendorService = (id) => api.delete(`/vendor/services/${id}`)

export const fetchDisputes = (params = {}) => api.get('/disputes', { params }).then((r) => r.data)
export const openBookingDispute = (bookingId, payload) => api.post(`/bookings/${bookingId}/disputes`, payload).then((r) => r.data.data)
export const uploadDisputeEvidence = (disputeId, files) => {
  const body = new FormData()
  Array.from(files).forEach((file) => body.append('files[]', file))
  return api.post(`/disputes/${disputeId}/evidence`, body).then((r) => r.data.data)
}
export const fetchDisputeEvidenceBlob = (id) => api.get(`/dispute-evidence/${id}/content`, { responseType: 'blob' }).then((r) => URL.createObjectURL(r.data))
export const decideDispute = (id, payload) => api.patch(`/admin/disputes/${id}/resolve`, payload).then((r) => r.data)

export const fetchReviewEligibilities = (params = {}) => api.get('/review-eligibilities', { params }).then((r) => r.data)
export const fetchVendorReviews = (params = {}) => api.get('/vendor/reviews', { params }).then((r) => r.data)
export const fetchAdminReviews = (params = {}) => api.get('/admin/reviews', { params }).then((r) => r.data)
export const publishReview = (vendorId, payload) => api.post(`/vendors/${vendorId}/reviews`, payload).then((r) => r.data.data)
export const respondReview = (id, response) => api.patch(`/vendor/reviews/${id}/respond`, { response }).then((r) => r.data.data)
export const setReviewPublished = (id, payload) => api.patch(`/admin/reviews/${id}/moderate`, payload).then((r) => r.data.data)

export const fetchPromotionQueue = (params = {}) => api.get('/admin/promotions', { params }).then((r) => r.data)
export const approvePromotion = (id) => api.patch(`/admin/promotions/${id}/approve`).then((r) => r.data.data)
export const rejectPromotion = (id, reason) => api.patch(`/admin/promotions/${id}/reject`, { reason }).then((r) => r.data.data)
export const fetchAppeals = (params = {}) => api.get('/admin/suspension-appeals', { params }).then((r) => r.data)
export const decideAppeal = (id, decision, reason) => api.patch(`/admin/suspension-appeals/${id}`, { decision, reason }).then((r) => r.data.data)

// Vendor sign-up: one application per vendor account, reviewed by an admin.
export const fetchVendorApplication = () => api.get('/vendor/application').then((r) => r.data)
export const requestVendorPhoneCode = (phone, channel = 'sms') => api.post('/vendor/application/phone-otp', { phone, channel }).then((r) => r.data)
export const submitVendorApplication = (payload) => api.post('/vendor/application', payload).then((r) => r.data.data)
export const updateVendorApplication = (payload) => api.put('/vendor/application', payload).then((r) => r.data.data)
export const fetchVendorApplicationForReview = (id) => api.get(`/admin/vendors/${id}/application`).then((r) => r.data.data)
export const setVendorSample = (id, isSample) => api.patch(`/admin/vendors/${id}/sample`, { is_sample: isSample }).then((r) => r.data.data)
