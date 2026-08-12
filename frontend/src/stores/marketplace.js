import { defineStore } from 'pinia'
import { demoDataEnabled } from '@/services/data'

// Shared, persisted state for the inquiry → booking loop so it connects
// end-to-end without a backend: a customer inquiry lands here, the vendor
// console reads it, quoting/booking flows through, and bookings show for both
// the vendor and the customer. (When the live API is up it persists there too;
// this keeps the demo coherent.)
const KEY = 'farahna_marketplace'

const seed = () => ({
  inquiries: [
    { ref: 'INQ-2026-09001', vendor: 'Marassi Beach Venue', vendorSlug: 'marassi-beach-venue', customer: 'Mariam Hassan', date: '2026-11-14', type: 'Wedding', guests: 300, status: 'quoted', quote: 320000 },
    { ref: 'INQ-2026-09014', vendor: 'Marassi Beach Venue', vendorSlug: 'marassi-beach-venue', customer: 'Omar Khaled', date: '2026-12-05', type: 'Wedding', guests: 250, status: 'new' },
    { ref: 'INQ-2026-09020', vendor: 'Nile Pearl Ballroom', vendorSlug: 'nile-pearl-ballroom', customer: 'Habiba Sherif', date: '2026-10-03', type: 'Engagement', guests: 120, status: 'contacted' },
  ],
  bookings: [
    { ref: 'BKG-2026-04001', vendor: 'Marassi Beach Venue', vendorSlug: 'marassi-beach-venue', customer: 'Mariam Hassan', date: '2026-11-14', total: 320000, status: 'confirmed', payment: 'partial' },
    { ref: 'BKG-2026-04077', vendor: 'Lumière Studio', vendorSlug: 'lumiere-studio', customer: 'You', date: '2026-12-05', total: 60000, status: 'pending', payment: 'unpaid' },
  ],
})

const load = () => {
  if (!demoDataEnabled) return { inquiries: [], bookings: [] }
  try { return JSON.parse(localStorage.getItem(KEY)) || seed() } catch { return seed() }
}

const bkgRef = () => 'BKG-' + new Date().getFullYear() + '-' + Math.floor(10000 + Math.random() * 89999)

export const useMarketplaceStore = defineStore('marketplace', {
  state: () => load(),
  actions: {
    persist() {
      try { localStorage.setItem(KEY, JSON.stringify({ inquiries: this.inquiries, bookings: this.bookings })) } catch { /* ignore */ }
    },
    addInquiry(i) {
      this.inquiries.unshift({ status: 'new', ...i })
      this.persist()
    },
    quoteInquiry(ref, amount) {
      const i = this.inquiries.find((x) => x.ref === ref)
      if (i) { i.status = 'quoted'; i.quote = Number(amount) }
      this.persist()
    },
    convertToBooking(ref, amount) {
      const i = this.inquiries.find((x) => x.ref === ref)
      if (!i) return null
      i.status = 'converted'
      const booking = {
        ref: bkgRef(), vendor: i.vendor, vendorSlug: i.vendorSlug, customer: i.customer,
        date: i.date, total: Number(amount || i.quote || 0), status: 'pending', payment: 'unpaid',
      }
      this.bookings.unshift(booking)
      this.persist()
      return booking
    },
    setBookingStatus(ref, status) {
      const b = this.bookings.find((x) => x.ref === ref)
      if (b) b.status = status
      this.persist()
    },
    payDeposit(ref) {
      const b = this.bookings.find((x) => x.ref === ref)
      if (b) { b.payment = 'partial'; b.status = 'deposit_paid' }
      this.persist()
    },
    reset() {
      const state = demoDataEnabled ? seed() : { inquiries: [], bookings: [] }
      this.inquiries = state.inquiries
      this.bookings = state.bookings
      this.persist()
    },
  },
})
