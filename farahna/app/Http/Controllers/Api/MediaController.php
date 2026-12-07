<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OwnerMediaResource;
use App\Models\Media;
use App\Models\ModerationAction;
use App\Models\Vendor;
use App\Services\ActivityNotifier;
use App\Services\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaController extends Controller
{
    public function store(Request $request, Vendor $vendor)
    {
        $this->authorizeOwner($request, $vendor);
        abort_unless(in_array($vendor->status, ['active', 'pending', 'rejected'], true), 409, 'This listing cannot take new media.');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);
        $file = $data['file'];
        $mime = (string) $file->getMimeType();
        $type = str_starts_with($mime, 'video/') ? 'video' : 'image';
        [$width, $height] = $this->validatedDimensions($file->getRealPath(), $type);
        $disk = config('filesystems.default');
        $path = 'vendors/'.$vendor->id.'/'.Str::uuid().'.'.$file->guessExtension();
        $hash = hash_file('sha256', $file->getRealPath());

        $media = DB::transaction(function () use ($vendor, $disk, $path, $mime, $type, $file, $data, $width, $height, $hash) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            $limit = $vendor->status === 'active'
                ? (int) ($vendor->activeSubscription()->with('plan')->first()?->plan?->media_limit
                    ?? config('marketplace.default_media_limit', 12))
                : (int) config('marketplace.application_media_limit', 12);
            abort_if($vendor->media()->count() >= $limit, 409, "Your current plan allows at most {$limit} media files.");
            abort_if($vendor->media()->where('url', 'private://sha256/'.$hash)->exists(), 409, 'This file has already been uploaded.');

            return $vendor->media()->create([
                'type' => $type,
                'url' => 'private://sha256/'.$hash,
                'storage_disk' => $disk,
                'storage_path' => $path,
                'mime_type' => $mime,
                'size_bytes' => $file->getSize(),
                'width' => $width,
                'height' => $height,
                'alt_text' => $data['alt_text'] ?? null,
                'caption' => $data['caption'] ?? null,
                'moderation_status' => 'pending',
            ]);
        }, 3);

        try {
            $stored = Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'private']);
            if (! $stored) {
                throw new \RuntimeException('The object store did not accept the upload.');
            }
        } catch (\Throwable $error) {
            $media->delete();
            report($error);
            abort(503, 'Upload storage is temporarily unavailable.');
        }

        return (new OwnerMediaResource($media))->response()->setStatusCode(201);
    }

    public function ownerIndex(Request $request)
    {
        $vendor = $this->ownerVendor($request);
        $filters = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return OwnerMediaResource::collection($vendor->media()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('moderation_status', $status))
            ->orderBy('sort_order')->latest('id')
            ->paginate($filters['per_page'] ?? 30)->withQueryString());
    }

    public function moderationIndex(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $filters = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return OwnerMediaResource::collection(Media::query()
            ->where('mediable_type', Vendor::class)
            ->when($filters['status'] ?? 'pending', fn ($query, $status) => $query->where('moderation_status', $status))
            ->with('mediable:id,user_id,business_name,status,published_at')
            ->latest()->paginate($filters['per_page'] ?? 30)->withQueryString());
    }

    public function moderate(
        Request $request,
        Media $media,
        AuditTrail $audit,
        ActivityNotifier $notifications,
    ) {
        abort_unless($request->user()->role === 'admin' && $media->mediable_type === Vendor::class, 404);
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'reason' => ['required_if:status,rejected', 'nullable', 'string', 'min:10', 'max:1000'],
        ]);
        $from = $media->moderation_status;
        $media = DB::transaction(function () use ($request, $media, $data, $from, $audit) {
            $media = Media::query()->lockForUpdate()->findOrFail($media->id);
            abort_if($media->moderation_status === $data['status'], 409, 'Media is already in that moderation state.');
            $media->update([
                'moderation_status' => $data['status'],
                'is_cover' => $data['status'] === 'approved' ? $media->is_cover : false,
            ]);
            ModerationAction::create([
                'moderator_id' => $request->user()->id,
                'subject_type' => $media->getMorphClass(),
                'subject_id' => $media->id,
                'action' => $data['status'] === 'approved' ? 'approve' : 'reject',
                'from_status' => $from,
                'to_status' => $data['status'],
                'reason' => $data['reason'] ?? 'Approved after moderator review.',
            ]);
            $audit->record('media.moderated', $media, $request, [
                'from' => $from,
                'to' => $data['status'],
                'reason' => $data['reason'] ?? null,
            ]);

            return $media;
        }, 3);

        $vendor = $media->mediable;
        try {
            $notifications->user(
                $vendor?->user,
                'media_moderated',
                $data['status'] === 'approved' ? 'Media approved' : 'Media rejected',
                $data['status'] === 'approved' ? 'Your listing media is now public.' : $data['reason'],
                '/dashboard?section=media',
                'media',
                $media->id,
            );
        } catch (\Throwable $error) {
            report($error);
        }

        return new OwnerMediaResource($media->fresh());
    }

    public function setCover(Request $request, Media $media)
    {
        $vendor = $this->mediaVendor($media);
        $this->authorizeOwner($request, $vendor);
        abort_unless($media->moderation_status === 'approved', 409, 'Only approved media can be the public cover.');
        DB::transaction(function () use ($vendor, $media) {
            Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            $vendor->media()->update(['is_cover' => false]);
            $media->update(['is_cover' => true]);
        }, 3);

        return new OwnerMediaResource($media->fresh());
    }

    public function destroy(Request $request, Media $media)
    {
        $vendor = $this->mediaVendor($media);
        $this->authorizeOwner($request, $vendor);
        $disk = $media->storage_disk;
        $path = $media->storage_path;
        DB::transaction(fn () => Media::query()->whereKey($media->id)->delete());
        if ($disk && $path) {
            try {
                Storage::disk($disk)->delete($path);
            } catch (\Throwable $error) {
                report($error);
            }
        }

        return response()->noContent();
    }

    public function content(Media $media)
    {
        $vendor = $this->mediaVendor($media);
        Vendor::query()->publiclyVisible()->whereKey($vendor->id)->firstOrFail();
        abort_unless($media->moderation_status === 'approved', 404);

        return $this->fileResponse($media, true);
    }

    public function ownerContent(Request $request, Media $media)
    {
        $vendor = $this->mediaVendor($media);
        $this->authorizeOwner($request, $vendor);

        return $this->fileResponse($media, false);
    }

    private function fileResponse(Media $media, bool $public)
    {
        abort_unless($media->storage_disk && $media->storage_path, 404);
        $disk = Storage::disk($media->storage_disk);
        abort_unless($disk->exists($media->storage_path), 404);

        return $disk->response($media->storage_path, null, [
            'Content-Type' => $media->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline',
            'Cache-Control' => $public ? 'public, max-age=86400, immutable' : 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validatedDimensions(string $path, string $type): array
    {
        if ($type !== 'image') {
            return [null, null];
        }
        $dimensions = @getimagesize($path);
        if (! $dimensions) {
            throw ValidationException::withMessages(['file' => ['The image content is invalid.']]);
        }
        [$width, $height] = $dimensions;
        if ($width > 12000 || $height > 12000 || ($width * $height) > 40_000_000) {
            throw ValidationException::withMessages(['file' => ['The image dimensions are too large.']]);
        }

        return [$width, $height];
    }

    private function ownerVendor(Request $request): Vendor
    {
        return Vendor::query()->where('user_id', $request->user()->id)->firstOrFail();
    }

    private function mediaVendor(Media $media): Vendor
    {
        abort_unless($media->mediable_type === Vendor::class, 404);
        $vendor = $media->mediable;
        abort_unless($vendor instanceof Vendor, 404);

        return $vendor;
    }

    private function authorizeOwner(Request $request, Vendor $vendor): void
    {
        abort_unless($request->user()->role === 'admin' || $vendor->user_id === $request->user()->id, 404);
    }
}
