<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProtectedContactResource;
use App\Models\Booking;
use App\Models\ContactReveal;
use App\Models\Inquiry;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProtectedContactController extends Controller
{
    public function show(Request $request, Vendor $vendor)
    {
        abort_unless($request->user()->role === 'customer', 403);
        $channel = $request->validate([
            'channel' => ['sometimes', 'in:phone,whatsapp,email'],
        ])['channel'] ?? 'phone';

        $booking = Booking::where('vendor_id', $vendor->id)->where('user_id', $request->user()->id)
            ->where(fn ($query) => $query->whereNotNull('customer_agreed_at')->orWhereIn('protection_status', ['protected', 'released']))
            ->latest()->first();
        $inquiry = Inquiry::where('vendor_id', $vendor->id)->where('user_id', $request->user()->id)
            ->whereIn('status', ['accepted', 'converted'])->latest()->first();

        if (! $booking && ! $inquiry) {
            throw ValidationException::withMessages(['contact' => ['Contact details unlock after you accept a quote or make a protected payment.']]);
        }

        $value = match ($channel) {
            'phone' => $vendor->phone,
            'whatsapp' => $vendor->whatsapp ?: $vendor->phone,
            'email' => $vendor->email,
        };
        if (! $value) {
            throw ValidationException::withMessages(['channel' => ["This vendor has no {$channel} contact configured."]]);
        }

        $reveal = DB::transaction(function () use ($request, $vendor, $booking, $inquiry, $channel) {
            $now = now();
            $reveal = ContactReveal::create([
                'vendor_id' => $vendor->id, 'customer_id' => $request->user()->id,
                'booking_id' => $booking?->id, 'inquiry_id' => $inquiry?->id, 'channel' => $channel,
                'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'revealed_at' => $now,
            ]);
            DB::table('audit_events')->insert([
                'correlation_id' => (string) Str::uuid(), 'actor_id' => $request->user()->id,
                'action' => 'vendor.contact_revealed', 'subject_type' => Vendor::class, 'subject_id' => $vendor->id,
                'metadata' => json_encode([
                    'contact_reveal_id' => $reveal->id,
                    'booking_id' => $booking?->id,
                    'inquiry_id' => $inquiry?->id,
                    'channel' => $channel,
                ], JSON_THROW_ON_ERROR),
                'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'created_at' => $now, 'updated_at' => $now,
            ]);

            return $reveal;
        }, 3);

        return (new ProtectedContactResource([
            'channel' => $channel,
            'value' => $value,
            'revealed_at' => $reveal->revealed_at,
        ]))->response();
    }
}
