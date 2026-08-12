<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaController extends Controller
{
    public function store(Request $request, Vendor $vendor)
    {
        abort_unless($request->user()->role === 'admin' || $vendor->user_id === $request->user()->id, 404);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4'],
            'alt_text' => ['nullable', 'string', 'max:255'], 'caption' => ['nullable', 'string', 'max:255'],
        ]);
        $file = $data['file'];
        $mime = $file->getMimeType();
        $type = str_starts_with($mime, 'video/') ? 'video' : 'image';
        $disk = config('filesystems.default');
        $path = 'vendors/'.$vendor->id.'/'.Str::uuid().'.'.$file->guessExtension();
        abort_unless(Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'private']), 500, 'Upload failed.');

        $media = $vendor->media()->create([
            'type' => $type, 'url' => 'private://'.$path, 'storage_disk' => $disk, 'storage_path' => $path,
            'mime_type' => $mime, 'size_bytes' => $file->getSize(), 'alt_text' => $data['alt_text'] ?? null,
            'caption' => $data['caption'] ?? null, 'moderation_status' => 'pending',
        ]);

        return response()->json(['data' => $media, 'content_url' => route('media.content', $media)], 201);
    }

    public function content(Request $request, Media $media)
    {
        abort_unless($media->mediable_type === Vendor::class, 404);
        $vendor = $media->mediable;
        $allowed = ($media->moderation_status === 'approved' && $vendor->status === 'active')
            || $request->user()->role === 'admin' || $vendor->user_id === $request->user()->id;
        abort_unless($allowed, 404);
        abort_unless($media->storage_disk && $media->storage_path, 404);

        return Storage::disk($media->storage_disk)->download($media->storage_path, null, [
            'Content-Type' => $media->mime_type, 'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
