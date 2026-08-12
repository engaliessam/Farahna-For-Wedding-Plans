<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Thin wrapper around the Google Places API (New) Text Search.
 *
 * Docs: https://developers.google.com/maps/documentation/places/web-service/text-search
 * Auth: X-Goog-Api-Key header. Response shape controlled by X-Goog-FieldMask.
 */
class GooglePlacesImporter
{
    private string $key;

    private string $endpoint = 'https://places.googleapis.com/v1/places:searchText';

    /**
     * Fields we read. Contact fields (phone/website) bill at the Enterprise
     * SKU — trim them here if you want to keep the cost at the Pro tier.
     */
    private string $fieldMask = 'places.id,places.displayName,places.formattedAddress,places.location,places.rating,places.userRatingCount,places.internationalPhoneNumber,places.websiteUri,places.businessStatus,nextPageToken';

    public function __construct()
    {
        $this->key = (string) config('services.google.places_key', '');
    }

    public function configured(): bool
    {
        return $this->key !== '';
    }

    /**
     * Fetch one page (≤20 results) for a text query.
     *
     * @return array{places?: array, nextPageToken?: string}
     */
    public function searchPage(string $query, ?string $pageToken = null, bool $verify = true): array
    {
        $body = [
            'textQuery' => $query,
            'maxResultCount' => 20,
            'languageCode' => 'en',
            'regionCode' => 'EG',
        ];
        if ($pageToken) {
            $body['pageToken'] = $pageToken;
        }

        $request = Http::withHeaders([
            'X-Goog-Api-Key' => $this->key,
            'X-Goog-FieldMask' => $this->fieldMask,
        ])->asJson()->timeout(30);

        if (! $verify) {
            $request = $request->withoutVerifying(); // LOCAL DEV ONLY
        }

        $res = $request->post($this->endpoint, $body);
        $res->throw();

        return $res->json() ?? [];
    }

    /**
     * Map a Places result object onto vendor-table attributes for a lead.
     *
     * @param  array  $p  one element of the `places` array
     * @param  Collection  $areas  rows with id, latitude, longitude
     */
    public function mapToVendor(array $p, int $categoryId, Collection $areas): array
    {
        $name = $p['displayName']['text'] ?? 'Unnamed venue';
        $lat = $p['location']['latitude'] ?? null;
        $lng = $p['location']['longitude'] ?? null;

        $phone = null;
        if (! empty($p['internationalPhoneNumber'])) {
            $phone = Str::limit(preg_replace('/\s+/', '', $p['internationalPhoneNumber']), 20, '');
        }

        return [
            'business_name' => Str::limit($name, 178, ''),
            'address_line' => isset($p['formattedAddress']) ? Str::limit($p['formattedAddress'], 253, '') : null,
            'latitude' => $lat,
            'longitude' => $lng,
            'phone' => $phone,
            'website' => isset($p['websiteUri']) ? Str::limit($p['websiteUri'], 253, '') : null,
            'avg_rating' => isset($p['rating']) ? round((float) $p['rating'], 2) : 0,
            'reviews_count' => (int) ($p['userRatingCount'] ?? 0),
            'category_id' => $categoryId,
            'area_id' => $this->nearestAreaId($lat, $lng, $areas),
            'currency' => 'EGP',
            'status' => 'pending',
            'verification_status' => 'unverified',
            'source' => 'google_places',
            'scraped_at' => now(),
            'user_id' => null,
        ];
    }

    /** Pick the nearest seeded area to the place's coordinates. */
    private function nearestAreaId($lat, $lng, Collection $areas): int
    {
        $fallback = $areas->first()->id;
        if ($lat === null || $lng === null) {
            return $fallback;
        }

        $bestId = $fallback;
        $bestD = INF;
        foreach ($areas as $a) {
            if ($a->latitude === null || $a->longitude === null) {
                continue;
            }
            $d = $this->haversineKm((float) $lat, (float) $lng, (float) $a->latitude, (float) $a->longitude);
            if ($d < $bestD) {
                $bestD = $d;
                $bestId = $a->id;
            }
        }

        return $bestId;
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 6371 * 2 * asin(min(1, sqrt($a)));
    }
}
