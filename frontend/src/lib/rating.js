// A star average from one or two reviews looks inflated (5.0 from 1 review).
// Show "New" until a vendor has enough verified reviews for the average to mean something.
export const MIN_REVIEWS_FOR_RATING = 5

export function hasReliableRating(vendor) {
  return Number(vendor?.reviews_count || 0) >= MIN_REVIEWS_FOR_RATING && Number(vendor?.rating || 0) > 0
}
