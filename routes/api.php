<?php
/*
 * Public API routes for platform identity, communications, payments and service operations.
 * Legacy marketplace endpoints are retired; Remitova service APIs live in remitova-api.php.
 */

use App\Http\Controllers\Admin\AdvertisingAdminController;
use App\Http\Controllers\Admin\SmsController as AdminSmsController;
use App\Http\Controllers\Api\AuthController as ApiAuthController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\UnifiedCheckoutController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/register', [ApiAuthController::class, 'register'])->middleware('throttle:8,1');
    Route::post('/auth/login', [ApiAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/blog', [BlogController::class, 'apiIndex']);

    // Platform payment initiation and provider callbacks remain available to active orders.
    Route::post('/payments/initiate', [UnifiedCheckoutController::class, 'initiatePayment'])->middleware('throttle:8,1');
    Route::post('/payments/{gateway}/webhook', [UnifiedCheckoutController::class, 'webhook']);
    Route::post('/gateways/{gateway}/webhook', [UnifiedCheckoutController::class, 'webhook']);
    Route::post('/payouts/daraja-b2c/result', [UnifiedCheckoutController::class, 'darajaB2cResult']);
    Route::post('/payouts/daraja-b2c/timeout', [UnifiedCheckoutController::class, 'darajaB2cTimeout']);

    Route::post('/newsletter/subscribe', [NewsletterController::class, 'subscribe'])->middleware('throttle:5,1');
    Route::post('/newsletter/unsubscribe', [NewsletterController::class, 'unsubscribe'])->middleware('throttle:5,1');
    Route::get('/stats/visitors', [AdvertisingAdminController::class, 'publicVisitorStats']);
    Route::get('/health', fn () => response()->json(['status' => 'ok', 'platform' => 'Remitova']));
    Route::get('/health/deep', [StatusController::class, 'deep']);

    Route::middleware(['auth:sanctum', 'not_banned'])->group(function () {
        Route::get('/auth/me', [ApiAuthController::class, 'me']);
        Route::post('/auth/logout', [ApiAuthController::class, 'logout']);
        Route::middleware('role:admin')->get('/admin/sms/balance', [AdminSmsController::class, 'checkBalance']);
    });
});

// Explicitly signal retirement to existing clients rather than silently serving stale automotive data.
$legacyApiPaths = [
    'search', 'listings', 'makes', 'features', 'counties', 'dealers', 'finance', 'insurance',
    'insurance-quotes', 'alerts/price-drop', 'offers', 'exit-discount', 'events/track', 'import',
    'parts', 'mechanics', 'auctions', 'wishlists', 'saved-searches', 'dealer', 'rentals',
    'blockchain/verify', 'search/smart', 'mobile/config', 'mobile/devices',
];
foreach ($legacyApiPaths as $legacyApiPath) {
    Route::any('/v1/'.$legacyApiPath.'/{legacyPath?}', static function () {
        return response()->json([
            'message' => 'This legacy marketplace API has been retired. Use the Remitova service API.',
            'api' => '/api/v1/remitova',
        ], 410);
    })->where('legacyPath', '.*');
}

// Scoped Remitova API surface.
require __DIR__.'/remitova-api.php';
