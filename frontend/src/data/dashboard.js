// Mock dashboard data (vendor + admin). Same shapes the Laravel API will return
// (Deliverable 3 §9–10). Swap these imports for API calls when the backend is live.

export const vendor = {
  name: 'Marassi Beach Venue',
  kpis: [
    { label: 'Profile views (30d)', value: '1,840', delta: '+12%' },
    { label: 'Inquiries (30d)', value: '36', delta: '+5' },
    { label: 'Conversion', value: '22%', delta: '+3%' },
    { label: 'Rating', value: '4.7', sub: '41 reviews' },
  ],
  roi: { threshold: 500000, cumulative: 410000, active: false }, // 3% activates after ROI
  inquiries: [
    { ref: 'INQ-2026-09001', customer: 'Mariam Hassan', date: '2026-11-14', type: 'Wedding', guests: 300, status: 'quoted' },
    { ref: 'INQ-2026-09014', customer: 'Omar Khaled', date: '2026-12-05', type: 'Wedding', guests: 250, status: 'new' },
    { ref: 'INQ-2026-09020', customer: 'Habiba Sherif', date: '2026-10-03', type: 'Engagement', guests: 120, status: 'contacted' },
    { ref: 'INQ-2026-09031', customer: 'Nourhan Adel', date: '2027-01-18', type: 'Wedding', guests: 400, status: 'accepted' },
  ],
  commission: [
    { booking: 'BKG-2026-04001', amount: 320000, commission: 9600, billable: false, status: 'pending', month: '2026-11' },
    { booking: 'BKG-2026-03980', amount: 280000, commission: 8400, billable: false, status: 'pending', month: '2026-05' },
  ],
  bookings: [
    { ref: 'BKG-2026-04102', customer: 'Habiba Sherif', date: '2027-01-18', total: 360000, status: 'pending', payment: 'unpaid' },
    { ref: 'BKG-2026-04001', customer: 'Mariam Hassan', date: '2026-11-14', total: 320000, status: 'confirmed', payment: 'partial' },
    { ref: 'BKG-2026-03980', customer: 'Sara Adel', date: '2026-05-30', total: 280000, status: 'completed', payment: 'paid' },
  ],
  reviews: [
    { id: 1, customer: 'Mariam H.', rating: 5, title: 'Dream beach wedding', comment: 'Sunset setup was stunning and the team flawless.', reply: '' },
    { id: 2, customer: 'Omar K.', rating: 4, title: 'Great venue, premium price', comment: 'Gorgeous location, worth it but pricey.', reply: 'Thank you Omar!' },
  ],
  profile: {
    business_name: 'Marassi Beach Venue', tagline: 'Beachfront weddings on the North Coast',
    phone: '+20 45 320 0111', whatsapp: '+20 100 765 4321', instagram: 'marassivenue',
    area: 'Marassi, North Coast',
    description: 'A premium beachfront venue at Marassi with sunset ceremonies and an indoor ballroom backup.',
  },
}

export const admin = {
  kpis: [
    { label: 'GMV (quarter)', value: 'EGP 4.8M', delta: '+18%' },
    { label: 'Active vendors', value: '128', delta: '+9' },
    { label: 'Pending onboarding', value: '14' },
    { label: 'Inquiries (30d)', value: '612', delta: '+22%' },
    { label: 'Conversion', value: '19%' },
    { label: 'Commission accrued', value: 'EGP 184k' },
  ],
  byCategory: [
    { cat: 'Wedding Halls', count: 86 },
    { cat: 'Makeup Artists', count: 142 },
    { cat: 'Photographers', count: 119 },
    { cat: 'Dress Stores', count: 64 },
  ],
  onboarding: [
    { name: 'Palace Hall', category: 'Hall', area: 'Nasr City', submitted: '2026-06-08', status: 'pending' },
    { name: 'Mariam Adel Makeup', category: 'Makeup', area: 'Smouha', submitted: '2026-06-09', status: 'pending' },
    { name: 'Cadre Photography', category: 'Photography', area: 'Sheikh Zayed', submitted: '2026-06-06', status: 'reviewing' },
    { name: 'Bella Bridal Rentals', category: 'Dress', area: 'Smouha', submitted: '2026-06-05', status: 'pending' },
  ],
  commission: [
    { vendor: 'Crystal Ballroom October', roi: true, cumulative: 620000, threshold: 500000, accrued: 18600 },
    { vendor: 'Marassi Beach Venue', roi: false, cumulative: 410000, threshold: 500000, accrued: 0 },
    { vendor: 'Lumière Studio', roi: false, cumulative: 150000, threshold: 250000, accrued: 0 },
  ],
  vendors: [
    { name: 'Marassi Beach Venue', category: 'Hall', area: 'Marassi', rating: 4.7, status: 'active', featured: true },
    { name: 'Nile Pearl Ballroom', category: 'Hall', area: 'Zamalek', rating: 4.8, status: 'active', featured: true },
    { name: 'Crystal Ballroom October', category: 'Hall', area: '6th of October', rating: 4.3, status: 'active', featured: false },
    { name: 'Lumière Studio', category: 'Photography', area: 'New Cairo', rating: 4.8, status: 'active', featured: true },
    { name: 'Studio Noor', category: 'Photography', area: 'Heliopolis', rating: 3.9, status: 'suspended', featured: false },
    { name: 'Palace Hall', category: 'Hall', area: 'Nasr City', rating: 0, status: 'pending', featured: false },
  ],
  moderation: {
    media: [
      { vendor: 'Mariam Adel Makeup', tag: 'bridal', status: 'pending' },
      { vendor: 'Palace Hall', tag: 'hall', status: 'pending' },
    ],
    reviews: [
      { vendor: 'Studio Noor', customer: 'Youssef T.', rating: 2, comment: 'Photographer arrived late.', status: 'flagged' },
    ],
  },
}

export const customer = {
  name: 'Mariam Hassan',
  inquiries: [
    { ref: 'INQ-2026-09001', vendor: 'Marassi Beach Venue', date: '2026-11-14', status: 'quoted' },
    { ref: 'INQ-2026-09006', vendor: 'Nile Pearl Ballroom', date: '2026-12-19', status: 'contacted' },
  ],
  bookings: [
    { ref: 'BKG-2026-04001', vendor: 'Marassi Beach Venue', date: '2026-11-14', total: 320000, status: 'confirmed', payment: 'partial' },
    { ref: 'BKG-2026-04077', vendor: 'Lumière Studio', date: '2026-12-05', total: 60000, status: 'pending', payment: 'unpaid' },
  ],
  favourites: ['marassi-beach-venue', 'nile-pearl-ballroom', 'crystal-ballroom-october'],
  reviews: [
    { vendor: 'Crystal Ballroom October', rating: 4, title: 'Beautiful grand ballroom', date: '2026-06-01' },
  ],
}

export const statusColor = {
  new: { fg: 'var(--color-info-600)', bg: '#E7EFF4' },
  contacted: { fg: 'var(--avail-limited-fg)', bg: 'var(--avail-limited-bg)' },
  quoted: { fg: 'var(--avail-limited-fg)', bg: 'var(--avail-limited-bg)' },
  accepted: { fg: 'var(--avail-available-fg)', bg: 'var(--avail-available-bg)' },
  converted: { fg: 'var(--avail-available-fg)', bg: 'var(--avail-available-bg)' },
  rejected: { fg: 'var(--avail-booked-fg)', bg: 'var(--avail-booked-bg)' },
  declined: { fg: 'var(--avail-booked-fg)', bg: 'var(--avail-booked-bg)' },
  pending: { fg: 'var(--avail-limited-fg)', bg: 'var(--avail-limited-bg)' },
  reviewing: { fg: 'var(--color-info-600)', bg: '#E7EFF4' },
  confirmed: { fg: 'var(--avail-available-fg)', bg: 'var(--avail-available-bg)' },
  deposit_paid: { fg: 'var(--avail-available-fg)', bg: 'var(--avail-available-bg)' },
  completed: { fg: 'var(--color-info-600)', bg: '#E7EFF4' },
  cancelled: { fg: 'var(--avail-booked-fg)', bg: 'var(--avail-booked-bg)' },
  active: { fg: 'var(--avail-available-fg)', bg: 'var(--avail-available-bg)' },
  suspended: { fg: 'var(--avail-booked-fg)', bg: 'var(--avail-booked-bg)' },
  flagged: { fg: 'var(--avail-booked-fg)', bg: 'var(--avail-booked-bg)' },
}
