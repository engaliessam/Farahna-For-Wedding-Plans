import axios from 'axios'
import i18n from '@/i18n'

/** Axios instance pointed at the Laravel API (Deliverable 3). */
const api = axios.create({
  baseURL: '/api/v1',
  headers: { Accept: 'application/json' },
})

// Send the active locale so the API returns localised labels/validation.
api.interceptors.request.use((config) => {
  config.headers['Accept-Language'] = i18n.global.locale.value
  const token = localStorage.getItem('token')
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

export default api

/** Discovery endpoint wrapper (GET /vendors). */
export function searchVendors(params) {
  return api.get('/vendors', { params }).then((r) => r.data)
}

export function getVendor(slug) {
  return api.get(`/vendors/${slug}`).then((r) => r.data.data)
}
