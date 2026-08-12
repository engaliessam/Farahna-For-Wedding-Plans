# Importing wedding-hall leads from Google Places

Populates the catalogue with **unclaimed hall leads** pulled from the Google
Places API (New). Leads are saved as `vendors` rows with `status = pending`,
no owner (`user_id = null`), and `source = google_places`, so they stay out of
public discovery until an admin approves them or a real vendor claims the
profile. Re-running is safe — rows are de-duplicated by Google place id.

## 1. One-time setup

1. In the [Google Cloud Console](https://console.cloud.google.com/): create a
   project, **enable billing**, and enable **"Places API (New)"**.
2. Create an API key (APIs & Services → Credentials). Restrict it to the
   Places API.
3. Add it to `farahna/.env`:

   ```env
   GOOGLE_PLACES_API_KEY=AIza...your-key...
   ```

4. Apply the new database columns and clear config cache:

   ```bash
   php artisan migrate
   php artisan config:clear
   ```

## 2. Run it

Preview first (no writes), then import for real:

```bash
# Dry run — see what would be imported
php artisan halls:import --dry --areas="Zamalek,Maadi,New Cairo — Fifth Settlement"

# Import across specific areas
php artisan halls:import --areas="Zamalek,Maadi"

# Import across ALL active areas in the DB (default)
php artisan halls:import

# Custom free-text query, up to 3 pages (~60 results)
php artisan halls:import --query="wedding venues North Coast Egypt" --pages=3
```

Options:

| Option | Default | Meaning |
|--------|---------|---------|
| `--dry` | off | Print results, write nothing |
| `--areas=` | all active areas | Comma-separated area names to sweep |
| `--query=` | — | Custom text query (repeatable); overrides `--areas` |
| `--pages=` | 2 | Result pages per query (20 each, max 3) |

## 3. After importing

Imported halls appear in **Admin → Vendors** with status **pending**. From
there you (or a PR agent) can review, then approve/publish — or invite the
business to **claim** the profile. Setting `claimed_at` protects a lead from
being overwritten on the next import.

## Notes

- **What's mapped:** name, address, lat/lng, phone, website, Google rating &
  review count, nearest seeded area, category = halls. Hall detail (capacity,
  amenities, packages) is filled in when the vendor claims and completes the
  profile.
- **Cost:** the field mask requests contact fields (phone/website), which bill
  at the Places **Enterprise** SKU. To cut cost, remove
  `places.internationalPhoneNumber,places.websiteUri` from `$fieldMask` in
  `app/Services/GooglePlacesImporter.php`.
- **Photos** aren't downloaded yet — leads fall back to the category image.
  This is an easy follow-up (fetch `places.photos[].name` → Place Photo
  endpoint → save to `storage/app/public`).
- **Legality:** the official Places API is licensed for this use; prefer it over
  scraping Maps/Instagram HTML.
