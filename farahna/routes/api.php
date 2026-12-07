<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\Ai\AiController;
use App\Http\Controllers\Api\Ai\VendorAiController;
use App\Http\Controllers\Api\AccountModerationController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\BookingDisputeController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\GeoController;
use App\Http\Controllers\Api\InquiryController;
use App\Http\Controllers\Api\MarketplaceController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProtectedContactController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SupportTicketController;
use App\Http\Controllers\Api\VendorApplicationController;
use App\Http\Controllers\Api\VendorCalendarController;
use App\Http\Controllers\Api\VendorCatalogController;
use App\Http\Controllers\Api\VendorConsoleController;
use App\Http\Controllers\Api\VendorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Farahna API (v1) — full surface per Deliverable 3.
| NOTE: the `role:` middleware is a custom middleware (or spatie/laravel-permission)
| that checks users.role — register it in bootstrap/app.php before going live.
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    // ---- Auth (Sanctum) ----
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:auth.register');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:auth.login');
    Route::post('auth/otp/request', [AuthController::class, 'otpRequest'])->middleware('throttle:auth.otp.request');
    Route::post('auth/otp/verify', [AuthController::class, 'otpVerify'])->middleware('throttle:auth.otp.verify');
    Route::post('auth/email/verification/request', [AuthController::class, 'requestEmailVerification'])->middleware('throttle:auth.email.request');
    Route::post('auth/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:auth.email.verify');
    Route::post('auth/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth.password.forgot');
    Route::post('auth/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:auth.password.reset');

    // ---- Public ----
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('marketplace/plans', [MarketplaceController::class, 'plans']);
    Route::get('geo/governorates', [GeoController::class, 'governorates']);
    Route::get('geo/cities', [GeoController::class, 'cities']);
    Route::get('geo/areas', [GeoController::class, 'areas']);

    Route::post('events', [EventController::class, 'store'])->middleware('throttle:60,1'); // product analytics (anonymous ok)
    Route::post('payments/webhook/paymob', [PaymentController::class, 'webhook'])->middleware('throttle:payment-webhook');
    Route::post('marketplace/billing/webhook/paymob', [MarketplaceController::class, 'billingWebhook'])->middleware('throttle:payment-webhook');
    Route::post('account/appeals', [AccountModerationController::class, 'appeal'])->middleware('throttle:5,1');

    Route::get('vendors', [VendorController::class, 'index']);                 // unified discovery
    Route::get('vendors/{vendor:slug}', [VendorController::class, 'show']);
    Route::get('vendors/{vendor:slug}/availability', [VendorCalendarController::class, 'publicIndex']);
    Route::get('vendors/{vendor}/reviews', [ReviewController::class, 'index']);
    Route::get('vendors/{vendor}/reviews/summary', [AiController::class, 'reviewSummary'])->middleware('throttle:60,1');

    // AI tools (AI_FEATURES.md). Work logged-out; every one degrades to rules without a key.
    Route::get('ai/status', [AiController::class, 'status']);
    Route::post('ai/planner', [AiController::class, 'planner'])->middleware('throttle:ai-planner');
    Route::post('ai/budget', [AiController::class, 'budget'])->middleware('throttle:60,1');
    Route::post('ai/timeline', [AiController::class, 'timeline'])->middleware('throttle:60,1');
    Route::get('media/{media}/content', [MediaController::class, 'content'])->name('media.public-content');
    Route::get('venues', [VendorController::class, 'index'])->defaults('category', 'hall');
    Route::get('makeup-artists', [VendorController::class, 'index'])->defaults('category', 'makeup');
    Route::get('photographers', [VendorController::class, 'index'])->defaults('category', 'photography');
    Route::get('dress-stores', [VendorController::class, 'index'])->defaults('category', 'dress');

    // ---- Authenticated ----
    Route::middleware(['auth:sanctum', 'account.active'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::put('account/profile', [AccountController::class, 'update'])->middleware('throttle:20,1');

        Route::middleware('account.verified')->group(function () {

            Route::get('favorites', [FavoriteController::class, 'index'])->middleware('role:customer');
            Route::post('favorites', [FavoriteController::class, 'store'])->middleware(['role:customer', 'throttle:30,1']);
            Route::delete('favorites/{vendor}', [FavoriteController::class, 'destroy'])->middleware(['role:customer', 'throttle:30,1']);

            Route::get('notifications', [NotificationController::class, 'index']);
            Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
            Route::patch('notifications/read-all', [NotificationController::class, 'readAll']);
            Route::patch('notifications/{notification}/read', [NotificationController::class, 'read']);

            Route::get('inquiries', [InquiryController::class, 'index'])->middleware('role:customer');
            Route::post('inquiries', [InquiryController::class, 'store'])->middleware(['role:customer', 'throttle:10,1']);
            Route::post('inquiries/{inquiry}/quotes', [QuoteController::class, 'store'])->middleware(['role:vendor,admin', 'throttle:quote-write']);
            Route::post('quote-versions/{quoteVersion}/accept', [QuoteController::class, 'accept'])->middleware(['role:customer', 'throttle:quote-write']);

            Route::get('bookings', [BookingController::class, 'index']);
            Route::get('bookings/{booking}', [BookingController::class, 'show']);
            Route::patch('bookings/{booking}/complete', [BookingController::class, 'complete'])->middleware('throttle:booking-write');
            Route::patch('bookings/{booking}/cancel', [BookingController::class, 'cancel'])->middleware('throttle:booking-write');
            Route::post('bookings/{booking}/pay', [PaymentController::class, 'initiate'])->middleware(['role:customer', 'throttle:payment-initiate']);
            if (app()->environment(['local', 'testing'])) {
                Route::post('payments/{payment}/test-confirm', [PaymentController::class, 'testConfirm']);
            }

            Route::post('vendors/{vendor}/reviews', [ReviewController::class, 'store'])->middleware('role:customer');
            Route::get('review-eligibilities', [ReviewController::class, 'eligibilities'])->middleware('role:customer');
            Route::post('ai/try-on', [AiController::class, 'tryOn'])->middleware(['role:customer', 'throttle:6,1']);
            Route::get('vendors/{vendor}/contact', [ProtectedContactController::class, 'show'])->middleware(['role:customer', 'throttle:contact-reveal']);
            Route::get('bookings/{booking}/disputes', [BookingDisputeController::class, 'index']);
            Route::post('bookings/{booking}/disputes', [BookingDisputeController::class, 'store'])->middleware('throttle:dispute-write');
            Route::get('disputes', [BookingDisputeController::class, 'all']);
            Route::post('disputes/{bookingDispute}/evidence', [BookingDisputeController::class, 'storeEvidence'])->middleware('throttle:10,1');
            Route::get('dispute-evidence/{disputeEvidence}/content', [BookingDisputeController::class, 'evidenceContent'])->name('dispute-evidence.content');

            Route::get('conversations', [ConversationController::class, 'index']);
            Route::post('bookings/{booking}/conversation', [ConversationController::class, 'open'])->middleware('throttle:chat-open');
            Route::get('conversations/{conversation}/messages', [ConversationController::class, 'messages']);
            Route::post('conversations/{conversation}/messages', [ConversationController::class, 'send'])->middleware('throttle:chat-send');
            Route::patch('conversations/{conversation}/read', [ConversationController::class, 'read'])->middleware('throttle:chat-read');

            Route::get('support/tickets', [SupportTicketController::class, 'index']);
            Route::post('support/tickets', [SupportTicketController::class, 'store'])->middleware('throttle:support-create');
            Route::get('support/tickets/{supportTicket}', [SupportTicketController::class, 'show']);
            Route::post('support/tickets/{supportTicket}/comments', [SupportTicketController::class, 'comment'])->middleware('throttle:support-comment');
            Route::patch('support/tickets/{supportTicket}', [SupportTicketController::class, 'update'])->middleware(['capability:support.manage', 'throttle:support-update']);
            Route::post('vendors/{vendor}/media', [MediaController::class, 'store'])->middleware('throttle:10,1');
            Route::get('media/{media}/owner-content', [MediaController::class, 'ownerContent'])->name('media.owner-content');

            // ---- Vendor console (role: vendor) ----
            Route::prefix('vendor')->middleware('role:vendor')->group(function () {
                Route::get('application', [VendorApplicationController::class, 'show']);
                Route::post('application', [VendorApplicationController::class, 'store'])->middleware('throttle:10,1');
                Route::put('application', [VendorApplicationController::class, 'update'])->middleware('throttle:20,1');
                Route::post('application/phone-otp', [VendorApplicationController::class, 'requestPhoneOtp'])->middleware('throttle:5,1');
                Route::get('overview', [VendorConsoleController::class, 'overview']);
                Route::get('crm/calendar', [VendorCalendarController::class, 'index']);
                Route::post('crm/availability', [VendorCalendarController::class, 'storeAvailability']);
                Route::patch('crm/availability/{availabilitySlot}', [VendorCalendarController::class, 'updateAvailability']);
                Route::delete('crm/availability/{availabilitySlot}', [VendorCalendarController::class, 'destroyAvailability']);
                Route::post('crm/appointments', [VendorCalendarController::class, 'storeAppointment']);
                Route::patch('crm/appointments/{vendorAppointment}', [VendorCalendarController::class, 'updateAppointment']);
                Route::delete('crm/appointments/{vendorAppointment}', [VendorCalendarController::class, 'destroyAppointment']);
                Route::put('profile', [VendorConsoleController::class, 'updateProfile']);
                Route::get('inquiries', [VendorConsoleController::class, 'inquiries']);
                Route::patch('inquiries/{inquiry}', [VendorConsoleController::class, 'updateInquiry']);
                Route::get('billing/commission', [VendorConsoleController::class, 'billing']);
                Route::get('billing/subscription', [MarketplaceController::class, 'subscription']);
                Route::get('billing/orders', [MarketplaceController::class, 'subscriptionOrders']);
                Route::post('billing/subscription', [MarketplaceController::class, 'subscribe'])->middleware('throttle:payment-initiate');
                Route::post('billing/subscription/renew', [MarketplaceController::class, 'renewSubscription'])->middleware('throttle:payment-initiate');
                Route::delete('billing/subscription', [MarketplaceController::class, 'cancelSubscription'])->middleware('throttle:payment-initiate');
                Route::get('promotions', [MarketplaceController::class, 'promotions']);
                Route::post('promotions', [MarketplaceController::class, 'promote'])->middleware('throttle:payment-initiate');
                Route::get('promotion-orders', [MarketplaceController::class, 'promotionOrders']);
                if (app()->environment(['local', 'testing'])) {
                    Route::post('billing/orders/{subscriptionOrder}/test-confirm', [MarketplaceController::class, 'testConfirmSubscription'])->middleware('throttle:payment-initiate');
                    Route::post('promotion-orders/{promotionOrder}/test-confirm', [MarketplaceController::class, 'testConfirmPromotion'])->middleware('throttle:payment-initiate');
                }
                Route::get('packages', [VendorCatalogController::class, 'packages']);
                Route::post('packages', [VendorCatalogController::class, 'storePackage'])->middleware('throttle:30,1');
                Route::patch('packages/{package}', [VendorCatalogController::class, 'updatePackage'])->middleware('throttle:60,1');
                Route::delete('packages/{package}', [VendorCatalogController::class, 'archivePackage'])->middleware('throttle:30,1');
                Route::get('services', [VendorCatalogController::class, 'services']);
                Route::post('services', [VendorCatalogController::class, 'storeService'])->middleware('throttle:30,1');
                Route::patch('services/{service}', [VendorCatalogController::class, 'updateService'])->middleware('throttle:60,1');
                Route::delete('services/{service}', [VendorCatalogController::class, 'archiveService'])->middleware('throttle:30,1');
                Route::get('media', [MediaController::class, 'ownerIndex']);
                Route::patch('media/{media}/cover', [MediaController::class, 'setCover']);
                Route::delete('media/{media}', [MediaController::class, 'destroy']);
                Route::get('reviews', [ReviewController::class, 'vendorReviews']);
                Route::patch('reviews/{review}/respond', [ReviewController::class, 'respond']);
                Route::get('claimable', [VendorConsoleController::class, 'claimable']);
                Route::post('ai/inquiries/{inquiry}/reply', [VendorAiController::class, 'inquiryReply'])->middleware('throttle:ai-vendor');
                Route::post('ai/listing', [VendorAiController::class, 'listing'])->middleware('throttle:ai-vendor');
                Route::get('ai/insights', [VendorAiController::class, 'insights'])->middleware('throttle:ai-vendor');
                Route::post('claim/{vendor}/otp', [VendorConsoleController::class, 'claimRequestOtp'])->middleware('throttle:claim-otp');
                Route::post('claim/{vendor}', [VendorConsoleController::class, 'claim'])->middleware('throttle:claim-verify');
            });

            // ---- Admin / PR (role: admin, pr_agent) ----
            Route::prefix('admin')->middleware('role:admin,pr_agent')->group(function () {
                Route::get('dashboard', [AdminController::class, 'dashboard'])->middleware('role:admin');
                Route::get('funnel', [EventController::class, 'funnel'])->middleware('role:admin');
                Route::get('vendors', [AdminController::class, 'vendors']);
                Route::get('vendors/{vendor}/application', [AdminController::class, 'vendorApplication']);
                Route::patch('vendors/{vendor}/sample', [AdminController::class, 'setSample'])->middleware('role:admin');
                Route::patch('vendors/{vendor}/approve', [AdminController::class, 'approveVendor'])->middleware('role:admin');
                Route::patch('vendors/{vendor}/reject', [AdminController::class, 'rejectVendor']);
                Route::patch('vendors/{vendor}/feature', [AdminController::class, 'toggleFeature'])->middleware('role:admin');
                Route::patch('vendors/{vendor}/suspend', [AdminController::class, 'toggleSuspend'])->middleware('role:admin');
                Route::patch('promotions/{promotedListing}/approve', [MarketplaceController::class, 'approvePromotion'])->middleware('role:admin');
                Route::get('promotions', [MarketplaceController::class, 'moderationQueue'])->middleware('role:admin');
                Route::patch('promotions/{promotedListing}/reject', [MarketplaceController::class, 'rejectPromotion'])->middleware('role:admin');
                Route::get('media', [MediaController::class, 'moderationIndex'])->middleware('role:admin');
                Route::patch('media/{media}/moderate', [MediaController::class, 'moderate'])->middleware('role:admin');
                Route::patch('disputes/{bookingDispute}/resolve', [BookingDisputeController::class, 'resolve'])->middleware('role:admin');
                Route::get('reviews', [ReviewController::class, 'moderation'])->middleware('role:admin');
                Route::patch('reviews/{review}/moderate', [ReviewController::class, 'moderate'])->middleware('role:admin');
                Route::post('reviews/{review}/ai-check', [VendorAiController::class, 'reviewCheck'])->middleware(['role:admin', 'throttle:ai-vendor']);
                Route::post('bookings/{booking}/release-payout', [BookingDisputeController::class, 'payout'])->middleware('role:admin');
                Route::post('bookings/{booking}/refund', [BookingDisputeController::class, 'refund'])->middleware('role:admin');
                Route::post('users/{user}/suspend', [AccountModerationController::class, 'suspend'])->middleware('role:admin');
                Route::get('suspension-appeals', [AccountModerationController::class, 'appeals'])->middleware('role:admin');
                Route::patch('suspension-appeals/{suspensionAppeal}', [AccountModerationController::class, 'decide'])->middleware('role:admin');
            });
        });
    });
});
