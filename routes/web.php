<?php

use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\InventoryController as AdminInventoryController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\GovernorateController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymobPaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

Route::middleware('customer')->group(function () {
    // 1. الصفحة الرئيسية
    Route::get('/', [StoreController::class, 'index'])->name('home');
    // صفحة تفاصيل المنتج
    Route::get('/product/{id}', [StoreController::class, 'show'])->name('product.show');
    // مسار البحث
    Route::get('/search', [StoreController::class, 'search'])->name('search');
    // صفحة الشروط والأحكام
    Route::get('/terms', [StoreController::class, 'terms'])->name('terms');
    // مسار اقتراحات البحث اللايف
    Route::get('/search-suggestions', [StoreController::class, 'searchSuggestions'])->name('search.suggestions');
    // مسار عرض منتجات قسم معين
    Route::get('/category/{slug}', [StoreController::class, 'category'])->name('category.show');

    // 2. مسارات السلة (متاحة لأي حد)
    Route::post('/cart/add/{id}', [CartController::class, 'addToCart'])->name('cart.add');
    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart/remove/{id}', [CartController::class, 'removeFromCart'])->name('cart.remove');
    Route::get('/favorites', [ProductController::class, 'favorites'])->name('favorites.index');
    // صفحة تتبع الطلب (العرض)
    Route::get('/track-order', [OrderController::class, 'trackForm'])->name('order.track.form');
    // استقبال الداتا والبحث عن الطلب
    Route::post('/track-order', [OrderController::class, 'trackResult'])->name('order.track.result');
});

// 3. مسارات تتطلب تسجيل الدخول (العميل العادي)
Route::middleware(['auth'])->group(function () { // هذا الجروب للمستخدمين المسجلين دخول
    Route::middleware(['customer', 'verified'])->group(function () { // هذا الجروب للعملاء الذين أكدوا بريدهم الإلكتروني
        Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
        Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
        Route::get('/checkout/success', [CheckoutController::class, 'success'])->name('checkout.success');
        Route::get('/payments/{order}/pay', [PaymobPaymentController::class, 'retry'])->name('payments.paymob.retry');

        Route::get('/profile', [App\Http\Controllers\ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
        // تتبع الطلبات والمفضلة
        Route::get('/my-orders', [OrderController::class, 'myOrders'])->name('my.orders');
        Route::post('/products/{id}/favorite', [ProductController::class, 'toggleFavorite'])->name('products.favorite');
        Route::post('/product/{product}/review', [ReviewController::class, 'store'])->name('reviews.store');

        // مسارات الكوبونات (للعميل)
        Route::post('/coupon/apply', [CouponController::class, 'apply'])->name('coupon.apply');
        Route::get('/coupon/remove', [CouponController::class, 'remove'])->name('coupon.remove');
    });
});

Route::post('/payments/paymob/webhook', [PaymobPaymentController::class, 'webhook'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->name('payments.paymob.webhook');

Route::get('/payments/paymob/return/{order}', [PaymobPaymentController::class, 'callback'])
    ->name('payments.paymob.callback');

Route::get('lang/{locale}', [LanguageController::class, 'switchLang'])->name('lang.switch');

// 4. مسارات لوحة التحكم (تتطلب دخول + صلاحية أدمن)
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
    // إضافة مسار العملاء
    Route::get('/customers', [AdminCustomerController::class, 'customers'])->name('admin.customers');
    // عرض كل الطلبات
    Route::get('/orders', [AdminOrderController::class, 'orders'])->name('admin.orders.index');
    // مسار تصدير الطلبات لإكسيل — قبل /orders/{id} حتى لا يلتقطها كمعرّف طلب
    Route::get('/orders/export', [AdminOrderController::class, 'exportOrders'])->name('admin.orders.export');
    // إدارة الطلبات
    Route::get('/orders/{id}', [AdminOrderController::class, 'showOrder'])->name('admin.orders.show');
    Route::get('/orders/{id}/print', [AdminOrderController::class, 'printInvoice'])->name('admin.orders.print');
    // مسار تحديث الحالة
    Route::put('/orders/{id}/status', [AdminOrderController::class, 'updateStatus'])->name('admin.orders.update_status');

    Route::get('/products/low-stock', [AdminInventoryController::class, 'lowStock'])->name('admin.products.low_stock');
    // إدارة المنتجات
    Route::resource('products', ProductController::class);
    // إدارة الأقسام
    Route::resource('categories', CategoryController::class);
    // إدارة المحافظات وأسعار الشحن
    Route::resource('governorates', GovernorateController::class);

    // مسارات إدارة الكوبونات (لوحة التحكم)
    Route::get('/coupons', [AdminCouponController::class, 'coupons'])->name('admin.coupons');
    Route::post('/coupons', [AdminCouponController::class, 'storeCoupon'])->name('admin.coupons.store');
    Route::delete('/coupons/{coupon}', [AdminCouponController::class, 'destroyCoupon'])->name('admin.coupons.destroy');
});

// توجيه العميل لجوجل واستقبال بياناته بعد الموافقة
Route::get('/auth/google', [GoogleAuthController::class, 'login'])->name('google.login');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback']);

require __DIR__.'/auth.php';
