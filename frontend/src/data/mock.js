// Offline mock data so the frontend works before/without the Laravel API.
// Every vendor has a `type` (category slug) so discovery filters return distinct results.

// Counts are derived from `vendors` below (see the reassignment after the array)
// so the home page badge always matches what discovery actually shows.
export const categories = [
  { slug: 'hall', label: 'Wedding Halls', count: 0, tint: 'var(--color-primary-100)' },
  { slug: 'makeup', label: 'Makeup Artists', count: 0, tint: 'var(--color-secondary-100)' },
  { slug: 'photography', label: 'Photographers', count: 0, tint: '#EAF0F4' },
  { slug: 'dress', label: 'Dress Stores', count: 0, tint: '#E4F2EB' },
]

export const popularAreas = ['Cairo', 'New Cairo', 'Sheikh Zayed', '6th of October', 'North Coast', 'Alexandria', 'Zamalek', 'Maadi']

export const vendors = [
  // ---- Wedding halls ----
  { id: 100, slug: 'marassi-beach-venue', type: 'hall', business_name: 'Marassi Beach Venue', area: 'Marassi, North Coast', rating: 4.7, reviews_count: 41, is_verified: true, is_featured: true, price_from: '180000.00', currency: 'EGP', venue: { availability_status: 'limited' } },
  { id: 102, slug: 'nile-pearl-ballroom', type: 'hall', business_name: 'Nile Pearl Ballroom', area: 'Zamalek, Cairo', rating: 4.8, reviews_count: 38, is_verified: true, is_featured: true, price_from: '150000.00', currency: 'EGP', venue: { availability_status: 'available' } },
  { id: 103, slug: 'crystal-ballroom-october', type: 'hall', business_name: 'Crystal Ballroom October', area: '6th of October, Giza', rating: 4.3, reviews_count: 22, is_verified: true, is_featured: false, price_from: '200000.00', currency: 'EGP', venue: { availability_status: 'limited' } },
  { id: 101, slug: 'royal-garden-hall', type: 'hall', business_name: 'Royal Garden Hall', area: 'New Cairo, Fifth Settlement', rating: 4.5, reviews_count: 29, is_verified: true, is_featured: false, price_from: '120000.00', currency: 'EGP', venue: { availability_status: 'available' } },
  { id: 104, slug: 'palace-hall', type: 'hall', business_name: 'Palace Hall', area: 'Nasr City, Cairo', rating: 4.2, reviews_count: 15, is_verified: false, is_featured: false, price_from: '90000.00', currency: 'EGP', venue: { availability_status: 'available' } },
  { id: 110, slug: 'sahel-marina-venue', type: 'hall', business_name: 'Sahel Marina Venue', area: 'Marina, North Coast', rating: 4.6, reviews_count: 33, is_verified: true, is_featured: true, price_from: '220000.00', currency: 'EGP', venue: { availability_status: 'booked' } },
  // ---- Makeup artists ----
  { id: 200, slug: 'lamsa-makeup', type: 'makeup', business_name: 'Lamsa Makeup', area: 'New Cairo', rating: 4.9, reviews_count: 64, is_verified: true, is_featured: true, price_from: '5000.00', currency: 'EGP' },
  { id: 201, slug: 'glow-by-nour', type: 'makeup', business_name: 'Glow by Nour', area: 'Mohandessin', rating: 4.4, reviews_count: 27, is_verified: true, is_featured: false, price_from: '4000.00', currency: 'EGP' },
  { id: 202, slug: 'mariam-adel-makeup', type: 'makeup', business_name: 'Mariam Adel Makeup', area: 'Smouha, Alexandria', rating: 0, reviews_count: 0, is_verified: false, is_featured: false, price_from: '3500.00', currency: 'EGP' },
  // ---- Photographers ----
  { id: 300, slug: 'lumiere-studio', type: 'photography', business_name: 'Lumière Studio', area: 'New Cairo', rating: 4.8, reviews_count: 57, is_verified: true, is_featured: true, price_from: '25000.00', currency: 'EGP' },
  { id: 301, slug: 'cadre-photography', type: 'photography', business_name: 'Cadre Photography', area: 'Sheikh Zayed', rating: 4.6, reviews_count: 31, is_verified: true, is_featured: false, price_from: '18000.00', currency: 'EGP' },
  { id: 302, slug: 'studio-noor', type: 'photography', business_name: 'Studio Noor', area: 'Heliopolis', rating: 3.9, reviews_count: 12, is_verified: true, is_featured: false, price_from: '15000.00', currency: 'EGP' },
  // ---- Dress stores ----
  { id: 400, slug: 'atelier-yasmine', type: 'dress', business_name: 'Atelier Yasmine', area: 'Zamalek', rating: 4.7, reviews_count: 44, is_verified: true, is_featured: true, price_from: '10000.00', currency: 'EGP' },
  { id: 401, slug: 'la-sposa-cairo', type: 'dress', business_name: 'La Sposa Cairo', area: 'New Cairo', rating: 4.5, reviews_count: 26, is_verified: true, is_featured: false, price_from: '40000.00', currency: 'EGP' },
  { id: 402, slug: 'bella-bridal-rentals', type: 'dress', business_name: 'Bella Bridal Rentals', area: 'Smouha, Alexandria', rating: 4.2, reviews_count: 19, is_verified: true, is_featured: false, price_from: '8000.00', currency: 'EGP' },
]

// Keep the home category counts honest — derive them from the real listings.
categories.forEach((c) => { c.count = vendors.filter((v) => v.type === c.slug).length })

// Client-side filter + sort for the offline fallback (mirrors the API's behaviour).
// When `q` is set, search runs across ALL categories by name + area.
export function searchLocal({ category = 'hall', sort = 'recommended', q = '' } = {}) {
  const num = (v) => Number(v.price_from)
  const sorters = {
    rating: (a, b) => b.rating - a.rating,
    price: (a, b) => num(a) - num(b),
    '-price': (a, b) => num(b) - num(a),
    newest: (a, b) => b.id - a.id,
    recommended: (a, b) => (b.is_featured ? 1 : 0) - (a.is_featured ? 1 : 0) || b.rating - a.rating,
  }
  const term = String(q).trim().toLowerCase()
  const list = term
    ? vendors.filter((v) => `${v.business_name} ${v.area}`.toLowerCase().includes(term))
    : vendors.filter((v) => v.type === category)
  return list.sort(sorters[sort] || sorters.recommended)
}

const SERVICE_SETS = {
  makeup: [
    { id: 1, name: 'Bridal makeup (studio)', base_price: '12000.00', price_type: 'fixed' },
    { id: 2, name: 'Bridal makeup (home service)', base_price: '16000.00', price_type: 'fixed' },
    { id: 3, name: 'Engagement / henna look', base_price: '7000.00', price_type: 'fixed' },
  ],
  photography: [
    { id: 1, name: 'Wedding day coverage (10h, 2 shooters)', base_price: '60000.00', price_type: 'fixed' },
    { id: 2, name: 'Cinematic film + highlight reel', base_price: '45000.00', price_type: 'fixed' },
    { id: 3, name: 'Engagement session', base_price: '8000.00', price_type: 'per_session' },
  ],
  dress: [
    { id: 1, name: 'Couture rental (3-day, premium)', base_price: '45000.00', price_type: 'rent' },
    { id: 2, name: 'Made-to-measure purchase', base_price: '150000.00', price_type: 'buy' },
    { id: 3, name: 'Alterations package', base_price: '5000.00', price_type: 'fixed' },
  ],
}

const marassiDetail = {
  ...vendors[0], governorate: 'Matrouh',
  description: 'A premium beachfront venue at Marassi with sunset ceremonies and an indoor ballroom backup. 600 m² indoor and 1,200 m² outdoor, ideal for 150–450 guests.',
  venue: { availability_status: 'limited', total_area_sqm: 1800, seated_capacity: 450, standing_capacity: 700, min_capacity: 150, setting_type: 'Beachfront', daytime_available: true, evening_available: true, chairs_count: 500, tables_count: 60, furniture_style: 'Chiavari white', parking_capacity: 200, valet_parking: true, catering_type: 'In-house' },
  lighting: ['Chandelier', 'Uplighting', 'LED dancefloor', 'Fairy lights'],
  amenities: ['Air-conditioned', 'Generator backup', 'Wheelchair access', 'Wi-Fi', 'In-house DJ'],
  packages: [
    { id: 1, name: 'Daytime Beach', price: '180000.00', slot: 'Daytime · up to 200', inclusions: 'Beach setup 5h · Basic sound · Seating 200' },
    { id: 2, name: 'Evening Beachfront', price: '320000.00', slot: 'Evening · up to 300', inclusions: 'Venue 6h · Stage & lighting · Bridal suite' },
    { id: 3, name: 'Full-day Royal', price: '650000.00', slot: 'Full day · up to 450', inclusions: 'Exclusive 12h · Premium lighting · Valet' },
  ],
  fnb: [
    { id: 1, name: 'Silver Buffet', price_per_person: '950.00', detail: 'Min 150 · International buffet, 5 mains, dessert' },
    { id: 2, name: 'Gold Plated', price_per_person: '1450.00', detail: 'Min 100 · 3-course plated with premium mains' },
  ],
  reviews: [
    { id: 1, name: 'Mariam H.', rating: 5, title: 'Dream beach wedding', comment: 'Sunset setup was stunning and the team flawless.', is_verified: true },
    { id: 2, name: 'Omar K.', rating: 4, title: 'Great venue, premium price', comment: 'Gorgeous location, worth it but pricey.', is_verified: true },
  ],
}

export function getVendorBySlug(slug) {
  if (slug === 'marassi-beach-venue') return marassiDetail
  const v = vendors.find((x) => x.slug === slug) || vendors[0]
  const reviews = v.reviews_count
    ? [{ id: 1, name: 'Verified couple', rating: Math.round(v.rating), title: 'Lovely experience', comment: 'Professional, on time, and exactly what we hoped for.', is_verified: true }]
    : []

  if (v.type === 'hall') {
    return {
      ...v, description: `${v.business_name} — a wedding venue in ${v.area}.`,
      venue: { availability_status: v.venue?.availability_status || 'available', total_area_sqm: 1200, seated_capacity: 350, standing_capacity: 500, min_capacity: 100, setting_type: 'Indoor ballroom', daytime_available: true, evening_available: true, chairs_count: 400, tables_count: 45, furniture_style: 'Chiavari gold', parking_capacity: 120, valet_parking: true, catering_type: 'In-house' },
      lighting: ['Chandelier', 'Uplighting', 'LED dancefloor'],
      amenities: ['Air-conditioned', 'Generator backup', 'Wi-Fi'],
      packages: [
        { id: 1, name: 'Daytime', price: v.price_from, slot: 'Daytime · up to 200', inclusions: 'Venue 5h · Sound · Seating' },
        { id: 2, name: 'Evening', price: String(Number(v.price_from) * 1.6), slot: 'Evening · up to 300', inclusions: 'Venue 6h · Lighting · Bridal suite' },
      ],
      fnb: [{ id: 1, name: 'Buffet', price_per_person: '900.00', detail: 'Min 150 · International buffet' }],
      reviews,
    }
  }
  // service vendor (makeup / photography / dress)
  return {
    ...v, description: `${v.business_name} — ${v.area}. ${v.reviews_count} reviews.`,
    venue: null, lighting: [], amenities: [], packages: [], fnb: [],
    services: SERVICE_SETS[v.type] || [],
    experience: `${3 + (v.id % 9)} years experience · ${v.is_verified ? 'Verified' : 'New'} vendor`,
    reviews,
  }
}
