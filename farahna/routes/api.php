<?php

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
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/otp/request', [AuthController::class, 'otpRequest'])->middleware('throttle:5,1');
    Route::post('auth/otp/verify', [AuthController::class, 'otpVerify'])->middleware('throttle:10,1');
    Route::post('auth/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1');

    // ---- Public ----
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('marketplace/plans', [MarketplaceController::class, 'plans']);
    Route::get('geo/governorates', [GeoController::class, 'governorates']);
    Route::get('geo/cities', [GeoController::class, 'cities']);
    Route::get('geo/areas', [GeoController::class, 'areas']);

    Route::post('events', [EventController::class, 'store'])->middleware('throttle:60,1'); // product analytics (anonymous ok)
    Route::post('payments/webhook/paymob', [PaymentController::class, 'webhook']);        // gateway server-to-server callback
    Route::post('account/appeals', [AccountModerationController::class, 'appeal'])->middleware('throttle:5,1');

    Route::get('vendors', [VendorController::class, 'index']);                 // unified discovery
    Route::get('vendors/{vendor:slug}', [VendorController::class, 'show']);
    Route::get('vendors/{vendor}/reviews', [ReviewController::class, 'index']);
    Route::get('venues', [VendorController::class, 'index'])->defaults('category', 'hall');
    Route::get('makeup-artists', [VendorController::class, 'index'])->defaults('category', 'makeup');
    Route::get('photographers', [VendorController::class, 'index'])->defaults('category', 'photography');
    Route::get('dress-stores', [VendorController::class, 'index'])->defaults('category', 'dress');

    // ---- Authenticated ----
    Route::middleware(['auth:sanctum', 'account.active'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('favorites', [FavoriteController::class, 'index']);
        Route::post('favorites', [FavoriteController::class, 'store']);
        Route::delete('favorites/{vendor}', [FavoriteController::class, 'destroy']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'read']);

        Route::get('inquiries', [InquiryController::class, 'index']);
        Route::post('inquiries', [InquiryController::class, 'store']);
        Route::post('inquiries/{inquiry}/quotes', [QuoteController::class, 'store'])->middleware('role:vendor,admin');
        Route::post('quote-versions/{quoteVersion}/accept', [QuoteController::class, 'accept'])->middleware('role:customer');

        Route::get('bookings', [BookingController::class, 'index']);
        Route::get('bookings/{booking}', [BookingController::class, 'show']);
        Route::patch('bookings/{booking}/complete', [BookingController::class, 'complete']);
        Route::patch('bookings/{booking}/cancel', [BookingController::class, 'cancel']);
        Route::post('bookings/{booking}/pay', [PaymentController::class, 'initiate']);
        Route::post('payments/{payment}/test-confirm', [PaymentController::class, 'testConfirm']);

        Route::post('vendors/{vendor}/reviews', [ReviewController::class, 'store']);
        Route::get('review-eligibilities', [ReviewController::class, 'eligibilities'])->middleware('role:customer');
        Route::get('vendors/{vendor}/contact', [ProtectedContactController::class, 'show'])->middleware('role:customer');
        Route::get('bookings/{booking}/disputes', [BookingDisputeController::class, 'index']);
        Route::post('bookings/{booking}/disputes', [BookingDisputeController::class, 'store']);
        Route::get('disputes', [BookingDisputeController::class, 'all']);

        Route::get('conversations', [ConversationController::class, 'index']);
        Route::post('bookings/{booking}/conversation', [ConversationController::class, 'open']);
        Route::get('conversations/{conversation}/messages', [ConversationController::class, 'messages']);
        Route::post('conversations/{conversation}/messages', [ConversationController::class, 'send']);
        Route::patch('conversations/{conversation}/read', [ConversationController::class, 'read']);

        Route::get('support/tickets', [SupportTicketController::class, 'index']);
        Route::post('support/tickets', [SupportTicketController::class, 'store']);
        Route::get('support/tickets/{supportTicket}', [SupportTicketController::class, 'show']);
        Route::post('support/tickets/{supportTicket}/comments', [SupportTicketController::class, 'comment']);
        Route::patch('support/tickets/{supportTicket}', [SupportTicketController::class, 'update'])->middleware('capability:support.manage');
        Route::post('vendors/{vendor}/media', [MediaController::class, 'store']);
        Route::get('media/{media}/content', [MediaController::class, 'content'])->name('media.content');

        // ---- Vendor console (role: vendor) ----
        Route::prefix('vendor')->middleware('role:vendor')->group(function () {
            Route::get('overview', [VendorConsoleController::class, 'overview']);
            Route::put('profile', [VendorConsoleController::class, 'updateProfile']);
            Route::get('inquiries', [VendorConsoleController::class, 'inquiries']);
            Route::patch('inquiries/{inquiry}', [VendorConsoleController::class, 'updateInquiry']);
            Route::get('billing/commission', [VendorConsoleController::class, 'billing']);
            Route::get('billing/subscription', [MarketplaceController::class, 'subscription']);
            Route::post('billing/subscription', [MarketplaceController::class, 'subscribe']);
            Route::get('promotions', [MarketplaceController::class, 'promotions']);
            Route::post('promotions', [MarketplaceController::class, 'promote']);
            Route::get('reviews', [ReviewController::class, 'vendorReviews']);
            Route::patch('reviews/{review}/respond', [ReviewController::class, 'respond']);
            Route::get('claimable', [VendorConsoleController::class, 'claimable']);
            Route::post('claim/{vendor}/otp', [VendorConsoleController::class, 'claimRequestOtp']);
            Route::post('claim/{vendor}', [VendorConsoleController::class, 'claim']);
        });

        // ---- Admin / PR (role: admin, pr_agent) ----
        Route::prefix('admin')->middleware('role:admin,pr_agent')->group(function () {
            Route::get('dashboard', [AdminController::class, 'dashboard'])->middleware('role:admin');
            Route::get('funnel', [EventController::class, 'funnel'])->middleware('role:admin');
            Route::get('vendors', [AdminController::class, 'vendors']);
            Route::patch('vendors/{vendor}/approve', [AdminController::class, 'approveVendor'])->middleware('role:admin');
            Route::patch('vendors/{vendor}/reject', [AdminController::class, 'rejectVendor']);
            Route::patch('vendors/{vendor}/feature', [AdminController::class, 'toggleFeature']);
            Route::patch('vendors/{vendor}/suspend', [AdminController::class, 'toggleSuspend'])->middleware('role:admin');
            Route::patch('promotions/{promotedListing}/approve', [MarketplaceController::class, 'approvePromotion'])->middleware('role:admin');
            Route::patch('disputes/{bookingDispute}/resolve', [BookingDisputeController::class, 'resolve'])->middleware('role:admin');
            Route::get('reviews', [ReviewController::class, 'moderation'])->middleware('role:admin');
            Route::patch('reviews/{review}/moderate', [ReviewController::class, 'moderate'])->middleware('role:admin');
            Route::post('bookings/{booking}/release-payout', [BookingDisputeController::class, 'payout'])->middleware('role:admin');
            Route::post('bookings/{booking}/refund', [BookingDisputeController::class, 'refund'])->middleware('role:admin');
            Route::post('users/{user}/suspend', [AccountModerationController::class, 'suspend'])->middleware('role:admin');
            Route::patch('suspension-appeals/{suspensionAppeal}', [AccountModerationController::class, 'decide'])->middleware('role:admin');
        });
    });
});
