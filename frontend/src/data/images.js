// Photos live in frontend/public/img (served at /img/*). Sources and licenses: frontend/IMAGE_CREDITS.md.
// Resolves a usable cover for any vendor — a specific image for known venues,
// a per-category fallback otherwise — so both the mock data AND the live API
// (whose seed has non-resolving cdn.farahna.eg URLs) always show real images.

const SLUG_IMG = {
  // wedding halls
  'marassi-beach-venue': 'marassi',
  'corniche-garden-venue': 'marassi',
  'nile-pearl-ballroom': 'nile-pearl',
  'crystal-ballroom-october': 'crystal',
  'crystal-ballroom-mansoura': 'crystal',
  'royal-garden-hall': 'royal-garden',
  'palace-hall': 'palace',
  'palace-hall-nasr-city': 'palace', // slug used by the API seed
  'palace-hall-mansoura': 'palace',
  'sahel-marina-venue': 'sahel-marina',
  'toriel-poolside-hall': 'sahel-marina',
  // makeup artists
  'lamsa-makeup': 'lamsa-makeup',
  'glow-by-nour': 'glow-by-nour',
  'mariam-adel-makeup': 'mariam-adel-makeup',
  // photographers
  'lumiere-studio': 'lumiere-studio',
  'cadre-photography': 'cadre-photography',
  'studio-noor': 'studio-noor',
  // dress stores
  'atelier-yasmine': 'atelier-yasmine',
  'la-sposa-cairo': 'la-sposa-cairo',
  'la-sposa-mansoura': 'la-sposa-cairo',
  'bella-bridal-rentals': 'bella-bridal-rentals',
}

// Bump this when photos in public/img are replaced: older builds told browsers to
// cache /img/*.jpg for 7 days as "immutable", so a new URL is the only way to make
// browsers fetch the new file instead of the old placeholder.
export const IMG_VERSION = '4'
export const img = (name) => `/img/${name}.jpg?v=${IMG_VERSION}`
const versioned = (url) => (url.startsWith('/img/') && !url.includes('?') ? `${url}?v=${IMG_VERSION}` : url)

export function categoryImage(vendor) {
  const cat = vendor?.type || vendor?.category?.slug || 'hall'
  return img(['hall', 'makeup', 'photography', 'dress'].includes(cat) ? `cat-${cat}` : 'cat-hall')
}

export function coverFor(vendor) {
  if (!vendor) return img('cat-hall')
  const url = vendor.cover_image_url
  if (url && !url.includes('cdn.farahna.eg')) return versioned(url) // real/usable URL
  if (SLUG_IMG[vendor.slug]) return img(SLUG_IMG[vendor.slug])
  return categoryImage(vendor)
}
