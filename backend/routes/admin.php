<?php

use App\Http\Controllers\Admin\CatalogueAdminController as Cat;
use App\Http\Controllers\Admin\InventoryAdminController as Inv;
use App\Http\Controllers\Admin\OrderAdminController as Ord;
use App\Http\Controllers\Admin\PeopleController as Ppl;
use App\Http\Controllers\Admin\PurchasingController as Pur;
use App\Http\Controllers\Admin\ReportController as Rep;
use App\Http\Controllers\Admin\ResourceController as Res;
use Illuminate\Support\Facades\Route;

$can = fn (string $p) => Route::middleware("can.do:$p");

Route::get('options', [Cat::class, 'options']);
$can('dashboard.view')->get('dashboard', [Rep::class, 'dashboard']);
$can('reports.view')->group(function () {
    Route::get('insights', [Rep::class, 'insights']);
    Route::get('reports', [Rep::class, 'index']);
    Route::get('reports/{key}', [Rep::class, 'show']);
});

$can('inventory.view,catalogue.manage,purchases.manage,quotations.manage,prices.manage')->get('variants', [Cat::class, 'variantSearch']);
$can('catalogue.manage')->group(function () {
    Route::get('categories', [Cat::class, 'categories']);
    Route::post('categories', [Cat::class, 'saveCategory']);
    Route::put('categories/order', [Cat::class, 'orderCategories']);
    Route::put('categories/{id}', [Cat::class, 'saveCategory'])->whereNumber('id');
    Route::delete('categories/{id}', [Cat::class, 'deleteCategory'])->whereNumber('id');
    Route::get('products', [Cat::class, 'index']);
    Route::get('products/export', [Cat::class, 'export']);
    Route::post('products/import', [Cat::class, 'import'])->middleware('can.do:prices.manage');
    Route::post('products/status', [Cat::class, 'bulkStatus']);
    Route::post('products', [Cat::class, 'save']);
    Route::get('products/{id}', [Cat::class, 'show'])->whereNumber('id');
    Route::put('products/{id}', [Cat::class, 'save'])->whereNumber('id');
    Route::delete('products/{id}', [Cat::class, 'destroy'])->whereNumber('id');
    Route::post('products/{id}/images', [Cat::class, 'addImage'])->whereNumber('id');
    Route::put('products/{id}/images/order', [Cat::class, 'orderImages'])->whereNumber('id');
    Route::delete('products/{id}/images/{image}', [Cat::class, 'deleteImage'])->whereNumber(['id', 'image']);
});
$can('prices.manage')->group(function () {
    Route::get('price-lists/{id}/items', [Cat::class, 'priceListItems'])->whereNumber('id');
    Route::post('price-lists/{id}/items', [Cat::class, 'savePriceListItem'])->whereNumber('id');
});

$can('inventory.view')->group(function () {
    Route::get('inventory', [Inv::class, 'index']);
    Route::get('inventory/movements', [Inv::class, 'movements']);
    Route::get('inventory/export', [Inv::class, 'export']);
});
$can('inventory.adjust')->group(function () {
    Route::post('inventory/adjust', [Inv::class, 'adjust']);
    Route::post('inventory/import', [Inv::class, 'import']);
});

$can('orders.view')->group(function () {
    Route::get('orders', [Ord::class, 'index']);
    Route::get('orders/{id}', [Ord::class, 'show'])->whereNumber('id');
    Route::get('orders/{id}/invoice', [Ord::class, 'invoice'])->whereNumber('id');
    Route::get('orders/{id}/packing-slip', [Ord::class, 'packingSlip'])->whereNumber('id');
    Route::get('returns', [Ord::class, 'returns']);
});
$can('orders.manage')->group(function () {
    Route::patch('orders/{id}', [Ord::class, 'update'])->whereNumber('id');
    Route::post('orders/{id}/status', [Ord::class, 'move'])->whereNumber('id');
    Route::post('orders/{id}/cancel', [Ord::class, 'cancel'])->whereNumber('id');
    Route::post('orders/{id}/dispatch', [Ord::class, 'dispatch'])->whereNumber('id');
    Route::post('orders/{id}/notes', [Ord::class, 'note'])->whereNumber('id');
    Route::post('returns/{id}', [Ord::class, 'handleReturn'])->whereNumber('id');
});
$can('payments.manage')->group(function () {
    Route::post('orders/{id}/payments', [Ord::class, 'payment'])->whereNumber('id');
    Route::post('orders/{id}/refunds', [Ord::class, 'refund'])->whereNumber('id');
});

$can('purchases.manage')->group(function () {
    Route::get('suppliers/{id}', [Pur::class, 'supplier'])->whereNumber('id');
    Route::post('suppliers/{id}/payments', [Pur::class, 'pay'])->whereNumber('id');
    Route::post('suppliers/{id}/returns', [Pur::class, 'returnGoods'])->whereNumber('id');
    Route::get('purchase-orders', [Pur::class, 'index']);
    Route::post('purchase-orders', [Pur::class, 'save']);
    Route::get('purchase-orders/{id}', [Pur::class, 'show'])->whereNumber('id');
    Route::put('purchase-orders/{id}', [Pur::class, 'save'])->whereNumber('id');
    Route::post('purchase-orders/{id}/cancel', [Pur::class, 'cancel'])->whereNumber('id');
    Route::post('purchase-orders/{id}/receive', [Pur::class, 'receive'])->whereNumber('id');
});
$can('purchases.approve')->post('purchase-orders/{id}/approve', [Pur::class, 'approve'])->whereNumber('id');

$can('customers.view')->group(function () {
    Route::get('customers', [Ppl::class, 'customers']);
    Route::get('customers/{id}', [Ppl::class, 'customer'])->whereNumber('id');
});
$can('customers.manage')->group(function () {
    Route::put('customers/{id}', [Ppl::class, 'updateCustomer'])->whereNumber('id');
    Route::get('support', [Ppl::class, 'support']);
    Route::put('support/{id}', [Ppl::class, 'answer'])->whereNumber('id');
});
$can('business.approve')->put('customers/{id}/business', [Ppl::class, 'reviewBusiness'])->whereNumber('id');
$can('quotations.manage')->group(function () {
    Route::get('quotations', [Ppl::class, 'quotes']);
    Route::get('quotations/{id}', [Ppl::class, 'quote'])->whereNumber('id');
    Route::put('quotations/{id}', [Ppl::class, 'sendQuote'])->whereNumber('id');
    Route::get('quotations/{id}/file', [Ppl::class, 'quoteFile'])->whereNumber('id');
});
$can('content.manage')->group(function () {
    Route::get('reviews', [Ppl::class, 'reviews']);
    Route::put('reviews/{id}', [Ppl::class, 'moderate'])->whereNumber('id');
});
$can('staff.manage')->group(function () {
    Route::get('staff', [Ppl::class, 'staff']);
    Route::post('staff', [Ppl::class, 'saveStaff']);
    Route::put('staff/{id}', [Ppl::class, 'saveStaff'])->whereNumber('id');
    Route::get('roles', [Ppl::class, 'roles']);
    Route::post('roles', [Ppl::class, 'saveRole']);
    Route::put('roles/{id}', [Ppl::class, 'saveRole'])->whereNumber('id');
});
$can('audit.view')->get('audit', [Ppl::class, 'audit']);
$can('settings.manage')->group(function () {
    Route::get('settings', [Ppl::class, 'settings']);
    Route::put('settings', [Ppl::class, 'saveSettings']);
});

// Simple lists; each checks its own permission in ResourceController.
$simple = 'brands|attributes|coupons|promotions|price-tiers|banners|suppliers|locations|delivery-zones|price-lists';
Route::get('{resource}', [Res::class, 'index'])->where('resource', $simple);
Route::post('{resource}', [Res::class, 'save'])->where('resource', $simple);
Route::put('{resource}/{id}', [Res::class, 'save'])->where('resource', $simple)->whereNumber('id');
Route::delete('{resource}/{id}', [Res::class, 'destroy'])->where('resource', $simple)->whereNumber('id');
