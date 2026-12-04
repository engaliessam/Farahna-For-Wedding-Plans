<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingDetailResource;
use App\Http\Resources\QuoteVersionResource;
use App\Models\Inquiry;
use App\Models\QuoteVersion;
use App\Services\ActivityNotifier;
use App\Services\QuoteWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuoteController extends Controller
{
    public function store(Request $request, Inquiry $inquiry, QuoteWorkflow $workflow, ActivityNotifier $notifications)
    {
        $data = $request->validate([
            'package_id' => ['nullable', 'integer', 'exists:packages,id'],
            'event_date' => ['required', 'date', 'after:today', 'before_or_equal:'.today()->addYears(5)->toDateString()],
            'time_slot' => ['required', 'in:daytime,evening,full_day'],
            'starts_at' => ['nullable', 'required_with:ends_at', 'date_format:H:i'],
            'ends_at' => ['nullable', 'required_with:starts_at', 'date_format:H:i', 'after:starts_at'],
            'guest_count' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'total_amount' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'deposit_amount' => ['required', 'numeric', 'min:0', 'max:100000000', 'lte:total_amount'],
            'currency' => ['sometimes', 'string', Rule::in([config('marketplace.currency')])],
            'terms' => ['sometimes', 'array', 'max:30'],
            'valid_until' => ['required', 'date', 'after:now', 'before_or_equal:'.now()->addDays(30)->toIso8601String()],
        ]);
        if (strlen(json_encode($data['terms'] ?? [], JSON_THROW_ON_ERROR)) > 16384) {
            throw ValidationException::withMessages([
                'terms' => ['Quote terms cannot exceed 16 KB.'],
            ]);
        }

        $version = $workflow->createVersion($inquiry, $request->user(), $data);
        try {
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
        } catch (\Throwable $error) {
            Log::warning('Quote notification failed after quote commit.', [
                'quote_version_id' => $version->id,
                'error' => $error->getMessage(),
            ]);
        }

        return (new QuoteVersionResource($version))->response()->setStatusCode(201);
    }

    public function accept(Request $request, QuoteVersion $quoteVersion, QuoteWorkflow $workflow, ActivityNotifier $notifications)
    {
        $booking = $workflow->accept($quoteVersion, $request->user());
        if ($booking->wasRecentlyCreated) {
            try {
                $notifications->user(
                    $booking->vendor->user,
                    'quote_accepted',
                    'Quote accepted',
                    "Booking {$booking->reference} is awaiting protected payment.",
                    $notifications->dashboardUrl($booking->vendor->user, 'bookings'),
                    'booking',
                    $booking->id,
                );
            } catch (\Throwable $error) {
                Log::warning('Quote acceptance notification failed after booking commit.', [
                    'booking_id' => $booking->id,
                    'error' => $error->getMessage(),
                ]);
            }
        }

        $resource = new BookingDetailResource($booking->load(
            'vendor:id,business_name,slug,user_id',
            'user:id,name',
            'package:id,name',
        ));
        $response = $resource->response()->setStatusCode($booking->wasRecentlyCreated ? 201 : 200);
        if (! $booking->wasRecentlyCreated) {
            $response->headers->set('Idempotent-Replayed', 'true');
        }

        return $response;
    }
}
