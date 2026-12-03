<?php

use App\Http\Controllers\Api\V1\User\Announcement\AnnouncementController;
use App\Http\Controllers\Api\V1\User\Blog\BlogController;
use App\Http\Controllers\Api\V1\User\Cart\CartController;
use App\Http\Controllers\Api\V1\User\Community\CommunityController;
use App\Http\Controllers\Api\V1\User\CustomSection\CustomSectionController;
use App\Http\Controllers\Api\V1\User\Faq\FaqController;
use App\Http\Controllers\Api\V1\User\GameRequest\GameRequestController;
use App\Http\Controllers\Api\V1\User\Leaderboard\LeaderboardController;
use App\Http\Controllers\Api\V1\User\Library\LibraryController;
use App\Http\Controllers\Api\V1\User\Order\OrderController;
use App\Http\Controllers\Api\V1\User\Payment\PaymentController;
use App\Http\Controllers\Api\V1\User\Product\ProductController;
use App\Http\Controllers\Api\V1\User\Profile\ProfileController;
use App\Http\Controllers\Api\V1\User\Review\ReviewController;
use App\Http\Controllers\Api\V1\User\SubscriptionPlan\SubscriptionPlanController;
use App\Http\Controllers\Api\V1\User\UserSubscription\UserSubscriptionController;
use App\Http\Controllers\Api\V1\User\Voucher\UserVoucherController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public / Guest Routes (Accessible without 'user' prefix or auth)
|--------------------------------------------------------------------------
| These endpoints are publicly accessible by guests. They do NOT carry
| the 'user' prefix because they are public storefront/catalog resources.
*/
Route::middleware(['throttle:api'])->group(function () {
    // Products catalog
    Route::controller(ProductController::class)
        ->prefix('products')
        ->name('products.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/filters', 'filters')->name('filters');
            Route::get('/{slug}', 'show')->name('show');
        });

    // Custom sections
    Route::get('custom-sections', [CustomSectionController::class, 'index'])->name('custom-sections.index');

    // Subscription plans
    Route::get('subscriptions', [SubscriptionPlanController::class, 'index'])->name('subscriptions.index');

    // Blogs
    Route::controller(BlogController::class)
        ->prefix('blogs')
        ->name('blogs.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{blog:slug}', 'show')->name('show');
        });

    // Reviews (Public approved reviews & ?scope=mine for authenticated user)
    Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');

    // Leaderboards
    Route::get('leaderboards', [LeaderboardController::class, 'index'])->name('leaderboards.index');

    // FAQs
    Route::get('faqs', [FaqController::class, 'index'])->name('faqs.index');

    // Announcements
    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');

    // Game requests (Public listing, ?scope=mine, ?scope=added)
    Route::get('game-requests', [GameRequestController::class, 'index'])->name('game-requests.index');

    // Communities
    Route::controller(CommunityController::class)
        ->prefix('communities')
        ->name('communities.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tags', 'tags')->name('tags');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
        });
});

/*
|--------------------------------------------------------------------------
| Authenticated User Routes (Requires auth:api,sanctum under 'user' prefix)
|--------------------------------------------------------------------------
| All customer/user account actions are grouped strictly under '/user'
| and protected by authentication. Each action has exactly 1 URL.
*/
Route::prefix('user')
    ->name('user.')
    ->middleware(['auth:api,sanctum', 'user.not_banned'])
    ->group(function () {

        // Profile
        Route::controller(ProfileController::class)
            ->prefix('profile')
            ->name('profile.')
            ->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('/leaderboard', 'leaderboard')->name('leaderboard');
                Route::match(['put', 'patch', 'post'], '/', 'update')->name('update');
                Route::match(['put', 'patch', 'post'], '/change-password', 'changePassword')->name('change-password');
                Route::get('/products', 'products')->name('products');
            });

        // User subscriptions
        Route::controller(UserSubscriptionController::class)
            ->prefix('subscriptions')
            ->name('subscriptions.')
            ->group(function () {
                Route::get('/', 'show')->name('index');
                Route::get('/products', 'products')->name('products');
            });

        // Product credentials delivery
        Route::controller(ProductController::class)
            ->prefix('products')
            ->name('products.')
            ->group(function () {
                Route::get('/{slug}/credentials', 'credentials')->name('credentials');
            });

        // Game Library delivery (Data Isolation Shield)
        Route::controller(LibraryController::class)
            ->prefix('library')
            ->name('library.')
            ->group(function () {
                Route::get('/', 'getLibrary')->name('index');
                Route::get('/{productIdentifier}', 'show')->name('show');
            });

        // Shopping cart
        Route::controller(CartController::class)
            ->prefix('cart')
            ->name('cart.')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::delete('/clear', 'clear')->name('clear');
                Route::delete('/{productId?}', 'destroy')->name('destroy');
            });

        // Orders & vouchers
        Route::controller(OrderController::class)
            ->prefix('orders')
            ->name('orders.')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::get('/{orderId}', 'show')->name('show');
                Route::post('/{orderId}/voucher', 'applyVoucher')->name('apply-voucher');
                Route::delete('/{orderId}/voucher', 'removeVoucher')->name('remove-voucher');
            });

        // Customer Available Vouchers
        Route::get('vouchers', [UserVoucherController::class, 'index'])->name('vouchers.index');

        // Payments
        Route::controller(PaymentController::class)
            ->group(function () {
                Route::post('orders/{orderId}/payments', 'pay')->name('orders.pay');
                Route::get('orders/payments/{reference}/status', 'status')->name('payments.status');
            });

        // Game requests
        Route::controller(GameRequestController::class)
            ->prefix('game-requests')
            ->name('game-requests.')
            ->group(function () {
                Route::get('/', 'userRequests')->name('index');
                Route::get('/mine', 'userRequests')->name('mine');
                Route::get('/user', 'userRequests')->name('user');
                Route::post('', 'store')->name('store');
                Route::post('/{id}/vote', 'vote')->name('vote')->whereNumber('id');
                Route::delete('/{id}/vote', 'unvote')->name('unvote')->whereNumber('id');
                Route::delete('/{id}', 'destroy')->name('destroy');
            });

        // Reviews
        Route::controller(ReviewController::class)
            ->prefix('reviews')
            ->name('reviews.')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('', 'store')->name('store');
                Route::match(['put', 'patch', 'post'], '/{id}', 'update')->name('update');
                Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
            });

        // Communities
        Route::controller(CommunityController::class)
            ->prefix('communities')
            ->name('communities.')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/tags', 'tags')->name('tags');
                Route::get('/{id}', 'show')->name('show')->whereNumber('id');
            });
    });

/*
|--------------------------------------------------------------------------
| Decrypted Game Library direct endpoint (Data Isolation Shield)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:api,sanctum', 'user.not_banned'])->group(function () {
    Route::get('library', [LibraryController::class, 'getLibrary'])->name('direct.library.index');
    Route::get('library/{productIdentifier}', [LibraryController::class, 'show'])->name('direct.library.show');
});
