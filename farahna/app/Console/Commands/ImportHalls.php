<?php

namespace App\Console\Commands;

use App\Models\Area;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Services\GooglePlacesImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Import wedding-hall "lead" profiles from the Google Places API (New).
 *
 * Leads are created with status=pending and no owner (user_id null) so they
 * stay out of public discovery until an admin approves or a vendor claims them.
 * Re-running is safe: rows are de-duplicated by Google place id (external_id),
 * and a lead that has been claimed (claimed_at set) is never overwritten.
 *
 *   php artisan halls:import --dry
 *   php artisan halls:import --areas="Zamalek,Maadi"
 *   php artisan halls:import --query="wedding venues North Coast Egypt" --pages=3
 */
class ImportHalls extends Command
{
    protected $signature = 'halls:import
        {--query=* : Custom text query (repeatable). Overrides the area sweep.}
        {--areas= : Comma-separated area names to sweep (default: all active areas).}
        {--pages=2 : Result pages per query, 20 each (1-3).}
        {--dry : Preview results without writing to the database.}
        {--insecure : Skip TLS verification (LOCAL DEV ONLY — works around cURL error 60).}';

    protected $description = 'Import wedding-hall leads from the Google Places API (New).';

    public function handle(GooglePlacesImporter $places): int
    {
        if (! $places->configured()) {
            $this->error('GOOGLE_PLACES_API_KEY is not set. Add it to .env, then run `php artisan config:clear`.');

            return self::FAILURE;
        }

        $category = VendorCategory::where('slug', 'hall')->first();
        if (! $category) {
            $this->error('Vendor category "hall" not found — run migrations + seed first.');

            return self::FAILURE;
        }

        $areas = Area::query()->where('is_active', true)->get(['id', 'name_en', 'latitude', 'longitude']);
        if ($areas->isEmpty()) {
            $this->error('No active areas found — seed the geography tables first.');

            return self::FAILURE;
        }

        $queries = $this->resolveQueries($areas);
        $pages = max(1, min(3, (int) $this->option('pages')));
        $dry = (bool) $this->option('dry');
        $insecure = (bool) $this->option('insecure');
        if ($insecure) {
            $this->warn('TLS verification disabled (--insecure). Use only on a trusted local network.');
        }

        $seen = [];
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($queries as $query) {
            $this->line("\n<info>search:</info> {$query}");
            $pageToken = null;

            for ($page = 0; $page < $pages; $page++) {
                try {
                    $data = $places->searchPage($query, $pageToken, ! $insecure);
                } catch (\Throwable $e) {
                    $this->warn('  request failed: '.$e->getMessage());
                    break;
                }

                foreach (($data['places'] ?? []) as $place) {
                    $placeId = $place['id'] ?? null;
                    if (! $placeId || isset($seen[$placeId])) {
                        continue;
                    }
                    $seen[$placeId] = true;

                    $attrs = $places->mapToVendor($place, $category->id, $areas);

                    if ($dry) {
                        $this->line(sprintf('  • %-40s ★%s (%d)  %s',
                            Str::limit($attrs['business_name'], 40, ''),
                            $attrs['avg_rating'], $attrs['reviews_count'], $attrs['address_line']));

                        continue;
                    }

                    $existing = Vendor::withTrashed()->where('external_id', $placeId)->first();
                    if ($existing) {
                        if ($existing->claimed_at === null) {
                            $existing->fill($attrs)->save();   // refresh public data only
                            $updated++;
                        } else {
                            $skipped++;                         // claimed — leave the owner's edits alone
                        }

                        continue;
                    }

                    $attrs['external_id'] = $placeId;
                    $attrs['slug'] = $this->uniqueSlug($attrs['business_name']);
                    Vendor::create($attrs);
                    $created++;
                }

                $pageToken = $data['nextPageToken'] ?? null;
                if (! $pageToken) {
                    break;
                }
                usleep(400000); // brief pause between pages
            }
        }

        $this->newLine();
        if ($dry) {
            $this->info('Dry run complete — '.count($seen).' unique halls found (nothing written).');
        } else {
            $this->info("Done. Created {$created}, updated {$updated}, skipped (claimed) {$skipped}. "
                .'Unique halls: '.count($seen).'. Review them in Admin → Vendors (status: pending).');
        }

        return self::SUCCESS;
    }

    /** Build the list of text queries: custom --query, --areas, or all areas. */
    private function resolveQueries($areas): array
    {
        $custom = (array) $this->option('query');
        if (! empty($custom)) {
            return $custom;
        }

        $names = $this->option('areas')
            ? collect(explode(',', (string) $this->option('areas')))->map(fn ($n) => trim($n))->filter()
            : $areas->pluck('name_en');

        return $names->map(fn ($n) => "wedding hall in {$n}, Egypt")->values()->all();
    }

    /** Deterministic-ish unique slug; appends -2, -3… on collision. */
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'venue';
        $slug = $base;
        $i = 2;
        while (Vendor::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return Str::limit($slug, 195, '');
    }
}
