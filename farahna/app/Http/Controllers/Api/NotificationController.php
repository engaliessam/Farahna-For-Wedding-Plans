<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'unread' => ['sometimes', 'boolean'],
            'kind' => ['sometimes', 'string', 'max:80'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $query = $request->user()->notifications()->latest();
        if (array_key_exists('unread', $filters)) {
            $request->boolean('unread')
                ? $query->whereNull('read_at')
                : $query->whereNotNull('read_at');
        }
        if (! empty($filters['kind'])) {
            $query->where('data->kind', $filters['kind']);
        }

        $notifications = $query->paginate($filters['per_page'] ?? 20);
        $notifications->setCollection($notifications->getCollection()->map(
            fn ($notification) => (new NotificationResource($notification))->resolve($request)
        ));

        return response()->json([
            'data' => $notifications,
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function unreadCount(Request $request)
    {
        return response()->json(['data' => ['count' => $request->user()->unreadNotifications()->count()]]);
    }

    public function read(Request $request, string $notification)
    {
        $item = $request->user()->notifications()->findOrFail($notification);
        $item->markAsRead();

        return response()->json(['data' => (new NotificationResource($item->fresh()))->resolve($request)]);
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }
}
