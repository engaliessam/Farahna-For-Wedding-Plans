<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Event;
use App\Models\Vendor;
use Illuminate\Http\Request;

/**
 * Product analytics. `store` is public (anonymous browser sessions); `funnel`
 * is admin-only and summarises the last 30 days.
 */
class EventController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'session_id' => ['nullable', 'string', 'max:64'],
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'meta' => ['nullable', 'array'],
        ]);

        Event::create([
            'name' => $data['name'],
            'session_id' => $data['session_id'] ?? null,
            'user_id' => $request->user()?->id,
            'vendor_id' => $data['vendor_id'] ?? null,
            'meta' => $data['meta'] ?? null,
        ]);

        return response()->noContent();
    }

    public function funnel(Request $request)
    {
        $since = now()->subDays(30);
        $count = fn (string $name) => Event::where('name', $name)->where('created_at', '>=', $since)->count();
        $pct = fn (int $a, int $b) => $b > 0 ? round($a / $b * 100, 1) : 0.0;

        $views = $count('vendor_view');
        $started = $count('inquiry_started');
        $submitted = $count('inquiry_submitted');
        $booked = Booking::where('created_at', '>=', $since)->count();
        $paid = Booking::where('created_at', '>=', $since)->whereIn('payment_status', ['partial', 'paid'])->count();

        $top = Event::where('name', 'vendor_view')->where('created_at', '>=', $since)
            ->whereNotNull('vendor_id')
            ->selectRaw('vendor_id, count(*) as views')
            ->groupBy('vendor_id')->orderByDesc('views')->limit(5)->get();
        $names = Vendor::whereIn('id', $top->pluck('vendor_id'))->pluck('business_name', 'id');

        return response()->json(['data' => [
            'range_days' => 30,
            'steps' => [
                ['key' => 'vendor_view',       'label' => 'Vendor views',      'count' => $views,     'rate' => null],
                ['key' => 'inquiry_started',   'label' => 'Inquiries started', 'count' => $started,   'rate' => $pct($started, $views)],
                ['key' => 'inquiry_submitted', 'label' => 'Inquiries sent',    'count' => $submitted, 'rate' => $pct($submitted, $started)],
                ['key' => 'booking',           'label' => 'Bookings',          'count' => $booked,    'rate' => $pct($booked, $submitted)],
                ['key' => 'paid',              'label' => 'Paid',              'count' => $paid,      'rate' => $pct($paid, $booked)],
            ],
            'top_vendors' => $top->map(fn ($r) => [
                'vendor' => $names[$r->vendor_id] ?? ('#'.$r->vendor_id),
                'views' => (int) $r->views,
            ]),
        ]]);
    }
}
