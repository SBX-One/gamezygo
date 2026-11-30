<?php

use App\Http\Controllers\Api\V1\Admin\Announcement\AdminAnnouncementController;
use App\Http\Controllers\Api\V1\Admin\Category\AdminBlogCategoryController;
use App\Http\Controllers\Api\V1\Admin\Category\AdminBlogSubCategoryController;
use App\Http\Controllers\Api\V1\Admin\Category\AdminProductCategoryController;
use App\Http\Controllers\Api\V1\Admin\Category\AdminProductSubCategoryController;
use App\Http\Controllers\Api\V1\Admin\Community\AdminCommunityController;
use App\Http\Controllers\Api\V1\Admin\Faq\AdminFaqController;
use App\Http\Controllers\Api\V1\Admin\GameRequest\AdminGameRequestController;
use App\Http\Controllers\Api\V1\Admin\Instruction\AdminInstructionController;
use App\Http\Controllers\Api\V1\Admin\Review\AdminReviewController;
use App\Http\Controllers\Api\V1\Admin\User\AdminUserController;
use App\Http\Controllers\Api\V1\Admin\Voucher\AdminVoucherController;
use App\Http\Controllers\Api\V1\User\Community\CommunityController;
use App\Http\Controllers\Api\V1\User\Payment\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/')
    ->name('v1.')
    ->group(function () {
        require __DIR__.'/v1/v1.php';
    });

// Fallback alias without v1 prefix for /api/payments/webhook
Route::match(['get', 'post'], 'payments/webhook', [PaymentWebhookController::class, 'handleWebhook']);

// Direct alias without v1 prefix for /api/admin/game-requests
Route::middleware(['auth:admin,api', 'admin.only'])
    ->prefix('admin')
    ->group(function () {
        Route::controller(AdminGameRequestController::class)
            ->prefix('game-requests')
            ->group(function () {
                Route::get('/', 'index');
                Route::match(['post', 'put', 'patch'], '/status', 'updateStatus');
                Route::get('/{gameRequestId}', 'show')->whereNumber('gameRequestId');
                Route::match(['post', 'put', 'patch'], '/{gameRequestId}/pin', 'togglePin')->whereNumber('gameRequestId');
            });

        Route::controller(AdminVoucherController::class)
            ->prefix('vouchers')
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::delete('/', 'destroy');
                Route::get('/export', 'export');
                Route::get('/eligible-products', 'eligibleProducts');
                Route::get('/eligible-users', 'eligibleUsers');
                Route::get('/{voucherId}', 'show')->whereNumber('voucherId');
                Route::match(['put', 'patch', 'post'], '/{voucherId}', 'update')->whereNumber('voucherId');
                Route::match(['put', 'patch', 'post'], '/{voucherId}/status', 'status')->whereNumber('voucherId');
                Route::get('/{voucherId}/analytics', 'analytics')->whereNumber('voucherId');
                Route::get('/{voucherId}/usages', 'usages')->whereNumber('voucherId');
                Route::get('/{voucherId}/usages/export', 'exportUsages')->whereNumber('voucherId');
                Route::post('/{voucherId}/products', 'addProducts')->whereNumber('voucherId');
                Route::delete('/{voucherId}/products', 'removeProducts')->whereNumber('voucherId');
                Route::post('/{voucherId}/users', 'addUsers')->whereNumber('voucherId');
                Route::delete('/{voucherId}/users', 'removeUsers')->whereNumber('voucherId');
            });

        Route::controller(AdminInstructionController::class)
            ->prefix('instructions')
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::post('/images', 'uploadImage');
                Route::get('/{instructionId}', 'show')->whereNumber('instructionId');
                Route::match(['put', 'patch', 'post'], '/{instructionId}', 'update')->whereNumber('instructionId');
                Route::delete('/{instructionId}', 'destroy')->whereNumber('instructionId');
            });

        Route::controller(AdminFaqController::class)
            ->prefix('faqs')
            ->group(function () {
                Route::get('/', 'index');
                Route::get('/pages', 'pages');
                Route::post('/sort', 'sort');
                Route::post('/', 'store');
                Route::delete('/', 'destroy');
                Route::get('/{faqId}', 'show')->whereNumber('faqId');
                Route::match(['put', 'patch', 'post'], '/{faqId}', 'update')->whereNumber('faqId');
                Route::match(['put', 'patch', 'post'], '/{faqId}/status', 'status')->whereNumber('faqId');
                Route::delete('/{faqId}', 'destroy')->whereNumber('faqId');
            });

        Route::controller(AdminAnnouncementController::class)
            ->prefix('announcements')
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/sort', 'sort');
                Route::post('/', 'store');
                Route::get('/{announcementId}', 'show')->whereNumber('announcementId');
                Route::match(['put', 'patch', 'post'], '/{announcementId}', 'update')->whereNumber('announcementId');
                Route::match(['put', 'patch', 'post'], '/{announcementId}/publish', 'publish')->whereNumber('announcementId');
                Route::delete('/{announcementId}', 'destroy')->whereNumber('announcementId');
            });

        Route::controller(AdminCommunityController::class)
            ->prefix('communities')
            ->group(function () {
                Route::get('/', 'index');
                Route::get('/tags', 'tags');
                Route::post('/sort', 'sort');
                Route::post('/', 'store');
                Route::get('/{communityId}', 'show')->whereNumber('communityId');
                Route::match(['put', 'patch', 'post'], '/{communityId}', 'update')->whereNumber('communityId');
                Route::match(['put', 'patch', 'post'], '/{communityId}/status', 'status')->whereNumber('communityId');
                Route::delete('/{communityId}', 'destroy')->whereNumber('communityId');
            });

        // Product Categories & Sub-Categories
        Route::controller(AdminProductCategoryController::class)
            ->prefix('product-categories')
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('/{id}', 'show')->whereNumber('id');
                Route::match(['put', 'patch', 'post'], '/{id}', 'update')->whereNumber('id');
                Route::delete('/{id}', 'destroy')->whereNumber('id');
                Route::get('/{categoryId}/sub-categories', 'subCategories')->whereNumber('categoryId');
                Route::post('/{categoryId}/sub-categories', 'storeSubCategory')->whereNumber('categoryId');
            });

        Route::controller(AdminProductSubCategoryController::class)
            ->prefix('product-sub-categories')
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('/{id}', 'show')->whereNumber('id');
                Route::match(['put', 'patch', 'post'], '/{id}', 'update')->whereNumber('id');
                Route::delete('/{id}', 'destroy')->whereNumber('id');
            });

        Route::controller(AdminProductSubCategoryController::class)
            ->prefix('product-tags')
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('/{id}', 'show')->whereNumber('id');
                Route::match(['put', 'patch', 'post'], '/{id}', 'update')->whereNumber('id');
                Route::delete('/{id}', 'destroy')->whereNumber('id');
            });

        // Blog Categories & Sub-Categories
        Route::controller(AdminBlogCategoryController::class)
            ->prefix('blog-categories')
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('/{id}', 'show')->whereNumber('id');
                Route::match(['put', 'patch', 'post'], '/{id}', 'update')->whereNumber('id');
                Route::delete('/{id}', 'destroy')->whereNumber('id');
                Route::get('/{categoryId}/sub-categories', 'subCategories')->whereNumber('categoryId');
                Route::post('/{categoryId}/sub-categories', 'storeSubCategory')->whereNumber('categoryId');
            });

        Route::controller(AdminBlogSubCategoryController::class)
            ->prefix('blog-sub-categories')
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('/{id}', 'show')->whereNumber('id');
                Route::match(['put', 'patch', 'post'], '/{id}', 'update')->whereNumber('id');
                Route::delete('/{id}', 'destroy')->whereNumber('id');
            });

        Route::controller(AdminBlogSubCategoryController::class)
            ->prefix('blog-tags')
            ->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('/{id}', 'show')->whereNumber('id');
                Route::match(['put', 'patch', 'post'], '/{id}', 'update')->whereNumber('id');
                Route::delete('/{id}', 'destroy')->whereNumber('id');
            });

        Route::controller(AdminReviewController::class)
            ->prefix('reviews')
            ->group(function () {
                Route::get('/', 'index');
                Route::delete('/', 'bulkDestroy');
                Route::get('/{id}', 'show')->whereNumber('id');
                Route::match(['put', 'patch', 'post'], '/{id}/status', 'updateStatus')->whereNumber('id');
                Route::post('/{id}/reply', 'reply')->whereNumber('id');
                Route::delete('/{id}', 'destroy')->whereNumber('id');
            });

        Route::controller(AdminUserController::class)
            ->prefix('users')
            ->group(function () {
                Route::get('/', 'index');
                Route::get('/{userId}', 'show')->whereNumber('userId');
                Route::match(['put', 'patch', 'post'], '/{userId}', 'update')->whereNumber('userId');
                Route::match(['put', 'patch', 'post'], '/{userId}/status', 'status')->whereNumber('userId');
                Route::post('/{userId}/suspend', 'suspend')->whereNumber('userId');
                Route::post('/{userId}/unsuspend', 'unsuspend')->whereNumber('userId');
                Route::delete('/{userId}', 'destroy')->whereNumber('userId');
                Route::get('/{userId}/devices', 'devices')->whereNumber('userId');
                Route::get('/{userId}/products', 'products')->whereNumber('userId');
                Route::get('/{userId}/transactions', 'transactions')->whereNumber('userId');
                Route::get('/{userId}/points/history', 'pointsHistory')->whereNumber('userId');
            });
    });

// Direct public alias without v1 prefix for /api/communities & /api/user/communities
Route::controller(CommunityController::class)
    ->prefix('communities')
    ->group(function () {
        Route::get('/', 'index');
        Route::get('/tags', 'tags');
        Route::get('/{id}', 'show')->whereNumber('id');
    });

Route::controller(CommunityController::class)
    ->prefix('user/communities')
    ->group(function () {
        Route::get('/', 'index');
        Route::get('/tags', 'tags');
        Route::get('/{id}', 'show')->whereNumber('id');
    });
