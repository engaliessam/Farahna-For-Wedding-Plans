<?php

namespace App\Services\Ai;

use App\Models\Media;
use App\Models\Vendor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Dress virtual try-on (#3) via FASHN v1.6 on fal.ai.
 *
 * Privacy: the customer's photo is sent to fal as an inline data URI and never
 * written to our disk or DB. We request sync_mode so the result also comes back
 * inline (fal does not keep it in request history) and we return it straight
 * to the browser without storing it.
 */
class TryOnService
{
    public function enabled(): bool
    {
        return filter_var(config('services.fal.tryon_enabled'), FILTER_VALIDATE_BOOL)
            && filled(config('services.fal.key'));
    }

    /** True while the user still has try-ons left today; counts this one. */
    public function consumeQuota(int $userId): bool
    {
        $key = 'tryon-quota:'.now()->toDateString().':u'.$userId;
        Cache::add($key, 0, now()->endOfDay());

        return (int) Cache::increment($key) <= (int) config('services.fal.tryon_daily_limit', 3);
    }

    /** Give the try back when it failed on our or the provider's side. */
    public function refundQuota(int $userId): void
    {
        $key = 'tryon-quota:'.now()->toDateString().':u'.$userId;
        if ((int) Cache::get($key, 0) > 0) {
            Cache::decrement($key);
        }
    }

    public function remaining(int $userId): int
    {
        $used = (int) Cache::get('tryon-quota:'.now()->toDateString().':u'.$userId, 0);

        return max(0, (int) config('services.fal.tryon_daily_limit', 3) - $used);
    }

    /** The dress photo must be an approved image of a public dress vendor. */
    public function garmentFor(int $mediaId): ?Media
    {
        $media = Media::query()->whereKey($mediaId)->where('type', 'image')->where('moderation_status', 'approved')->first();
        if (! $media || $media->mediable_type !== Vendor::class) {
            return null;
        }

        $vendor = Vendor::query()->publiclyVisible()->whereKey($media->mediable_id)->with('category')->first();

        return $vendor && $vendor->category?->slug === 'dress' ? $media : null;
    }

    /**
     * @return array{image: string}|array{error: string, status: int}
     */
    public function run(UploadedFile $person, Media $garment, int $userId): array
    {
        $started = microtime(true);

        try {
            $garmentBytes = Storage::disk($garment->storage_disk)->get($garment->storage_path);
        } catch (Throwable) {
            $garmentBytes = null;
        }
        if (! $garmentBytes) {
            return ['error' => 'dress_photo_unavailable', 'status' => 422];
        }

        $payload = [
            'model_image' => $this->dataUri($person->getMimeType() ?: 'image/jpeg', (string) file_get_contents($person->getRealPath())),
            'garment_image' => $this->dataUri($garment->mime_type ?: 'image/jpeg', $garmentBytes),
            'category' => 'one-pieces',
            'mode' => 'balanced',
            'garment_photo_type' => 'auto',
            'moderation_level' => 'permissive',
            'num_samples' => 1,
            'sync_mode' => true,
            'output_format' => 'jpeg',
        ];

        try {
            $response = Http::withHeaders(['Authorization' => 'Key '.config('services.fal.key')])
                ->acceptJson()
                ->timeout((int) config('services.fal.tryon_timeout', 50))
                ->post((string) config('services.fal.tryon_endpoint'), $payload);
        } catch (Throwable $e) {
            Log::warning('Try-on request failed', ['error' => $e->getMessage()]);
            $this->log($userId, $garment, $started, 'error');

            return ['error' => 'provider_unavailable', 'status' => 502];
        }

        $image = $response->json('images.0.url');
        if (! $response->successful() || ! is_string($image) || $image === '') {
            Log::warning('Try-on provider error', ['status' => $response->status(), 'detail' => mb_substr((string) ($response->json('detail') ?? ''), 0, 200)]);
            $this->log($userId, $garment, $started, 'error');

            return ['error' => 'provider_unavailable', 'status' => 502];
        }

        $this->log($userId, $garment, $started, 'ok');

        return ['image' => $image];
    }

    private function dataUri(string $mime, string $bytes): string
    {
        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private function log(int $userId, Media $garment, float $started, string $status): void
    {
        try {
            DB::table('ai_usage_logs')->insert([
                'feature' => 'try_on',
                'user_id' => $userId,
                'vendor_id' => $garment->mediable_id,
                'model' => 'fal-ai/fashn/tryon/v1.6',
                'input_tokens' => 0,
                'output_tokens' => 0,
                'cost_usd' => $status === 'ok' ? (float) config('services.fal.tryon_cost_usd', 0.075) : 0,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'status' => $status,
                'created_at' => now(),
            ]);
        } catch (Throwable) {
        }
    }
}
