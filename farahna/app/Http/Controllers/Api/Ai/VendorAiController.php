<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\Vendor;
use App\Services\Ai\ReviewInsights;
use App\Services\Ai\VendorAssistant;
use Illuminate\Http\Request;

/** AI tools for vendors (#4, #5, #7) and the admin review check (#6). */
class VendorAiController extends Controller
{
    private function vendor(Request $request): Vendor
    {
        return Vendor::where('user_id', $request->user()->id)->where('status', 'active')->firstOrFail();
    }

    /** POST /vendor/ai/inquiries/{inquiry}/reply */
    public function inquiryReply(Request $request, int $inquiry, VendorAssistant $assistant)
    {
        $vendor = $this->vendor($request);
        $model = $vendor->inquiries()->findOrFail($inquiry);
        $data = $request->validate([
            'tone' => ['sometimes', 'in:formal,friendly'],
            'language' => ['sometimes', 'in:ar,en'],
        ]);

        return response()->json(['data' => $assistant->draftInquiryReply($request, $vendor, $model, $data['tone'] ?? 'friendly', $data['language'] ?? 'ar')]);
    }

    /** POST /vendor/ai/listing */
    public function listing(Request $request, VendorAssistant $assistant)
    {
        $data = $request->validate([
            'highlights' => ['nullable', 'string', 'max:1000'],
            'tone' => ['sometimes', 'in:elegant,friendly'],
        ]);

        // New vendors can use the writer while their application is still under review.
        $vendor = Vendor::where('user_id', $request->user()->id)->whereIn('status', ['active', 'pending', 'rejected'])->firstOrFail();

        return response()->json(['data' => $assistant->writeListing($request, $vendor, (string) ($data['highlights'] ?? ''), $data['tone'] ?? 'elegant')]);
    }

    /** GET /vendor/ai/insights */
    public function insights(Request $request, VendorAssistant $assistant)
    {
        return response()->json(['data' => $assistant->insights($request, $this->vendor($request))]);
    }

    /** POST /admin/reviews/{review}/ai-check */
    public function reviewCheck(Request $request, Review $review, ReviewInsights $insights)
    {
        abort_unless($request->user()->role === 'admin', 403);

        return response()->json(['data' => $insights->aiCheck($request, $review)]);
    }
}
