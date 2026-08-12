// Temp placeholder images live in frontend/public/img (served at /img/*).
// Resolves a usable cover for any vendor — a specific image for known venues,
// a per-category fallback otherwise — so both the mock data AND the live API
// (whose seed has non-resolving cdn.farahna.eg URLs) always show real images.

const SLUG_IMG = {
  'marassi-beach-venue': 'marassi',
  'nile-pearl-ballroom': 'nile-pearl',
  'crystal-ballroom-october': 'crystal',
  'royal-garden-hall': 'royal-garden',
  'palace-hall': 'palace',
  'sahel-marina-venue': 'sahel-marina',
}

export function categoryImage(vendor) {
  const cat = vendor?.type || vendor?.category?.slug || 'hall'
  return `/img/cat-${cat}.jpg`
}

export function coverFor(vendor) {
  if (!vendor) return '/img/cat-hall.jpg'
  const url = vendor.cover_image_url
  if (url && !url.includes('cdn.farahna.eg')) return url // real/usable URL
  if (SLUG_IMG[vendor.slug]) return `/img/${SLUG_IMG[vendor.slug]}.jpg`
  return categoryImage(vendor)
}
