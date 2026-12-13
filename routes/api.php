<?php

use App\Http\Controllers\Api\AdController;
use App\Http\Controllers\Api\Admin\AdminAdController;
use App\Http\Controllers\Api\Admin\AdminBannerController;
use App\Http\Controllers\Api\Admin\AdminCategoryController;
use App\Http\Controllers\Api\Admin\AdminReportController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\AppConfigController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\BannerController;
use App\Http\Controllers\Api\BlockController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\GovernorateController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\RatingController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — full contract in docs/API_CONTRACT.md
|--------------------------------------------------------------------------
| Every route here is what the Flutter app is built against. Changing a
| URL or a response shape is a breaking change for the frontend — update
| docs/API_CONTRACT.md and tell your friend in the same commit.
*/

// --- Public -----------------------------------------------------------
Route::middleware('throttle:auth')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
});

Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{category}', [CategoryController::class, 'show']);

Route::get('/ads', [AdController::class, 'index']);
Route::get('/ads/{ad}', [AdController::class, 'show'])->name('ads.show'); // name is what makes AdResource include `description`
Route::get('/ads/{ad}/similar', [AdController::class, 'similar']);

Route::get('/banners', [BannerController::class, 'index']);

Route::get('/governorates', [GovernorateController::class, 'index']);

Route::get('/ad-packages', [PaymentController::class, 'packages']);
Route::get('/payments/shamcash', [PaymentController::class, 'shamCashInfo']);
Route::get('/app-config', AppConfigController::class);

Route::get('/users/{user}', [UserController::class, 'show']);
Route::get('/users/{user}/ratings', [RatingController::class, 'index']);
Route::get('/users/{user}/ratings/summary', [UserController::class, 'ratingsSummary']);

// --- Authenticated (Sanctum bearer token) ------------------------------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::match(['put', 'patch', 'post'], '/auth/me', [AuthController::class, 'updateMe']);
    Route::delete('/auth/me', [AuthController::class, 'destroyMe']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

    Route::post('/device-tokens', [DeviceTokenController::class, 'store']);
    Route::delete('/device-tokens', [DeviceTokenController::class, 'destroy']);

    Route::get('/my/ads', [AdController::class, 'myAds']);
    Route::get('/my/ads/stats', [AdController::class, 'myAdsStats']);
    Route::post('/ads', [AdController::class, 'store']);
    Route::match(['put', 'patch'], '/ads/{ad}', [AdController::class, 'update']);
    Route::delete('/ads/{ad}', [AdController::class, 'destroy']);
    Route::post('/ads/{ad}/images', [AdController::class, 'addImages']);
    Route::delete('/ads/{ad}/images/{image}', [AdController::class, 'removeImage']);
    Route::post('/ads/{ad}/mark-sold', [AdController::class, 'markSold']);
    Route::post('/ads/{ad}/relist', [AdController::class, 'relist']);
    Route::post('/ads/{ad}/report', [ReportController::class, 'reportAd']);

    Route::get('/favorites', [FavoriteController::class, 'index']);
    Route::post('/ads/{ad}/favorite', [FavoriteController::class, 'store']);
    Route::delete('/ads/{ad}/favorite', [FavoriteController::class, 'destroy']);

    Route::get('/conversations', [ChatController::class, 'index']);
    Route::post('/ads/{ad}/conversations', [ChatController::class, 'start']);
    Route::get('/conversations/{conversation}/messages', [ChatController::class, 'messages']);
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'sendMessage']);
    Route::post('/conversations/{conversation}/read', [ChatController::class, 'markRead']);

    Route::post('/users/{user}/ratings', [RatingController::class, 'store']);
    Route::post('/users/{user}/report', [ReportController::class, 'reportUser']);

    // Blocking (required by Apple for user-generated content).
    Route::get('/my/blocked-users', [BlockController::class, 'index']);
    Route::post('/users/{user}/block', [BlockController::class, 'store']);
    Route::delete('/users/{user}/block', [BlockController::class, 'destroy']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

    // Featuring an ad: manual Sham Cash payment with a receipt, approved by an admin.
    Route::post('/ads/{ad}/feature-requests', [PaymentController::class, 'store']);
    Route::get('/my/payments', [PaymentController::class, 'mine']);
    Route::get('/payments/{payment}/receipt', [PaymentController::class, 'receipt']);

    // --- Admin (auth:sanctum + admin role) -----------------------------
    Route::prefix('admin')->middleware('admin')->group(function () {
        Route::apiResource('categories', AdminCategoryController::class)->except(['show']);
        Route::post('categories/{category}/attributes', [AdminCategoryController::class, 'storeAttribute']);

        Route::get('users', [AdminUserController::class, 'index']);
        Route::post('users/{user}/ban', [AdminUserController::class, 'ban']);
        Route::post('users/{user}/unban', [AdminUserController::class, 'unban']);

        Route::get('ads', [AdminAdController::class, 'index']);
        Route::post('ads/{ad}/approve', [AdminAdController::class, 'approve']);
        Route::post('ads/{ad}/reject', [AdminAdController::class, 'reject']);

        Route::get('banners', [AdminBannerController::class, 'index']);
        Route::post('banners', [AdminBannerController::class, 'store']);
        Route::match(['put', 'patch'], 'banners/{banner}', [AdminBannerController::class, 'update']);
        Route::delete('banners/{banner}', [AdminBannerController::class, 'destroy']);

        Route::get('reports', [AdminReportController::class, 'index']);
        Route::post('reports/{report}/resolve', [AdminReportController::class, 'resolve']);
        Route::post('reports/{report}/dismiss', [AdminReportController::class, 'dismiss']);
    });
});
