<?php

use App\Http\Controllers\Shop\AccountController;
use App\Http\Controllers\Shop\AuthController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CatalogueController;
use App\Http\Controllers\Shop\OrderController;
use Illuminate\Support\Facades\Route;

Route::get('bootstrap', [CatalogueController::class, 'bootstrap']);
Route::get('home', [CatalogueController::class, 'home']);
Route::get('products', [CatalogueController::class, 'index']);
Route::get('products/by-ids', [CatalogueController::class, 'byIds']);
Route::get('products/{slug}', [CatalogueController::class, 'show']);
Route::get('search/suggest', [CatalogueController::class, 'suggest']);
Route::get('sitemap', [CatalogueController::class, 'sitemap']);
Route::get('delivery', [CatalogueController::class, 'delivery']);
Route::get('states', [AccountController::class, 'states']);

Route::get('me', [AuthController::class, 'me']);
Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:otp');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('auth/logout', [AuthController::class, 'logout']);
Route::post('auth/forgot', [AuthController::class, 'forgot'])->middleware('throttle:otp');
Route::post('auth/reset', [AuthController::class, 'reset'])->middleware('throttle:login');

Route::get('cart', [CartController::class, 'show']);
Route::post('cart/items', [CartController::class, 'add']);
Route::patch('cart/items/{id}', [CartController::class, 'update'])->whereNumber('id');
Route::delete('cart/items/{id}', [CartController::class, 'remove'])->whereNumber('id');
Route::post('cart/coupon', [CartController::class, 'coupon'])->middleware('throttle:20,1');
Route::post('cart/bulk', [CartController::class, 'bulk'])->middleware('throttle:forms');

Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:forms');
Route::post('orders/track', [OrderController::class, 'track'])->middleware('throttle:login');
Route::get('orders/{token}', [OrderController::class, 'show']);
Route::post('orders/{token}/pay', [OrderController::class, 'pay'])->middleware('throttle:forms');
Route::post('orders/{token}/verify-payment', [OrderController::class, 'verifyPayment']);
Route::post('orders/{token}/cancel', [OrderController::class, 'cancel']);
Route::post('orders/{token}/returns', [OrderController::class, 'requestReturn']);
Route::get('orders/{token}/invoice', [OrderController::class, 'invoice']);
Route::post('payments/razorpay/webhook', [OrderController::class, 'webhook'])->withoutMiddleware('throttle:api');

Route::post('quotes', [AccountController::class, 'requestQuote'])->middleware('throttle:forms');
Route::get('quotes/{token}', [AccountController::class, 'showQuote']);
Route::post('quotes/{token}/accept', [OrderController::class, 'acceptQuote'])->middleware('throttle:forms');
Route::post('quotes/{token}/decline', [AccountController::class, 'declineQuote']);
Route::post('support', [AccountController::class, 'support'])->middleware('throttle:forms');

Route::middleware('auth')->group(function () {
    Route::post('auth/verify', [AuthController::class, 'verify'])->middleware('throttle:login');
    Route::post('auth/resend', [AuthController::class, 'resend'])->middleware('throttle:otp');
    Route::patch('account', [AccountController::class, 'update']);
    Route::get('account/orders', [AccountController::class, 'orders']);
    Route::get('account/payments', [AccountController::class, 'payments']);
    Route::get('account/quotes', [AccountController::class, 'quotes']);
    Route::get('account/support', [AccountController::class, 'supportList']);
    Route::get('account/addresses', [AccountController::class, 'addresses']);
    Route::post('account/addresses', [AccountController::class, 'saveAddress']);
    Route::put('account/addresses/{id}', [AccountController::class, 'saveAddress'])->whereNumber('id');
    Route::delete('account/addresses/{id}', [AccountController::class, 'deleteAddress'])->whereNumber('id');
    Route::get('wishlist', [AccountController::class, 'wishlist']);
    Route::post('wishlist/{product}', [AccountController::class, 'toggleWish'])->whereNumber('product');
    Route::post('business', [AccountController::class, 'applyBusiness'])->middleware('throttle:forms');
    Route::post('products/{product}/reviews', [AccountController::class, 'review'])->whereNumber('product');
});
