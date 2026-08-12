<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use App\Models\QuoteVersion;
use App\Services\ActivityNotifier;
use App\Services\QuoteWorkflow;
use Illuminate\Http\Request;

class QuoteController extends Controller
{
    public function store(Request $request, Inquiry $inquiry, QuoteWorkflow $workflow, ActivityNotifier $notifications)
    {
        $data = $request->validate([
            'package_id' => ['nullable', 'integer', 'exists:packages,id'],
            'event_date' => ['required', 'date', 'after:today'],
            'time_slot' => ['required', 'in:daytime,evening,full_day'],
            'guest_count' => ['nullable', 'integer', 'min:1'],
            'total_amount' => ['required', 'numeric', 'min:0'],
            'deposit_amount' => ['required', 'numeric', 'min:0', 'lte:total_amount'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'terms' => ['sometimes', 'array'],
            'valid_until' => ['required', 'date', 'after:now'],
        ]);

        $version = $workflow->createVersion($inquiry, $request->user(), $data);
        $notifications->user(
            $inquiry->user,
            'quote_received',
            'New quote received',
            "{$inquiry->vendor->business_name} sent you quote version {$version->version}.",
            $notifications->dashboardUrl($inquiry->user, 'inquiries'),
            'quote_version',
            $version->id,
            ['amount' => $version->total_amount, 'currency' => $version->currency],
        );

        return response()->json(['data' => $version], 201);
    }

    public function accept(Request $request, QuoteVersion $quoteVersion, QuoteWorkflow $workflow, ActivityNotifier $notifications)
    {
        $booking = $workflow->accept($quoteVersion, $request->user());
        $notifications->user(
            $booking->vendor->user,
            'quote_accepted',
            'Quote accepted',
            "Booking {$booking->reference} is awaiting protected payment.",
            $notifications->dashboardUrl($booking->vendor->user, 'bookings'),
            'booking',
            $booking->id,
        );

        return response()->json(['data' => $booking], 201);
    }
}
