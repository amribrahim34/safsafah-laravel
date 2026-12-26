<?php

use App\Http\Controllers\Website\AccountController;
use App\Http\Controllers\Website\ActiveIngredientController;
use App\Http\Controllers\Website\AuthController;
use App\Http\Controllers\Website\BeautyProfileController;
use App\Http\Controllers\Website\BeautyQuestionnaireController;
use App\Http\Controllers\Website\BlogCategoryController;
use App\Http\Controllers\Website\BlogController;
use App\Http\Controllers\Website\BoxController;
use App\Http\Controllers\Website\BrandController;
use App\Http\Controllers\Website\CartController;
use App\Http\Controllers\Website\CategoryController;
use App\Http\Controllers\Website\CollaboratorController;
use App\Http\Controllers\Website\FiltersController;
use App\Http\Controllers\Website\GiftWheelController;
use App\Http\Controllers\Website\HomeController;
use App\Http\Controllers\Website\OrderController;
use App\Http\Controllers\Website\OrderTrackingController;
use App\Http\Controllers\Website\ProductController;
use App\Http\Controllers\Website\ProfileController;
use App\Http\Controllers\Website\PointsController;
use App\Http\Controllers\Website\ReviewController;
use App\Http\Controllers\Website\RoutineController;
use App\Http\Controllers\Website\SettingController;
use App\Http\Controllers\Website\SkinConcernController;
use App\Http\Controllers\Website\WishlistController;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'auth'], function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('google', [AuthController::class, 'google'])->middleware('throttle:google-auth');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');
});

Route::get('settings', [SettingController::class, 'show']);

// Public: a customer token is read when sent, guests give an email.
Route::get('gift-wheel/prizes', [GiftWheelController::class, 'prizes']);
Route::post('gift-wheel/spin', [GiftWheelController::class, 'spin'])->middleware('throttle:gift-wheel-spin');

Route::get('blogs', [BlogController::class, 'index']);
Route::get('blogs/{slug}', [BlogController::class, 'show']);
Route::get('blog-categories', [BlogCategoryController::class, 'index']);

Route::get('categories', [CategoryController::class, 'index']);
Route::get('categories/{slug}', [CategoryController::class, 'show']);

Route::get('brands', [BrandController::class, 'index']);
Route::get('brands/{slug}', [BrandController::class, 'show']);

Route::get('active-ingredients', [ActiveIngredientController::class, 'index']);
Route::get('active-ingredients/{slug}', [ActiveIngredientController::class, 'show']);

Route::get('skin-concerns', [SkinConcernController::class, 'index']);
Route::get('skin-concerns/{slug}', [SkinConcernController::class, 'show']);

Route::get('routines', [RoutineController::class, 'index']);
Route::get('routines/{slug}', [RoutineController::class, 'show']);

Route::get('boxes', [BoxController::class, 'index']);
Route::get('boxes/{slug}', [BoxController::class, 'show']);

Route::get('gift-pages', [\App\Http\Controllers\Website\GiftPageController::class, 'index']);
Route::get('gift-pages/{slug}', [\App\Http\Controllers\Website\GiftPageController::class, 'show']);

// Public: the quiz questions are the same for everyone, so guests can take the skin/hair quiz.
// Only saving the answers (beauty-profile, below) needs an account.
Route::get('beauty-questionnaire', [BeautyQuestionnaireController::class, 'index']);

Route::get('products', [ProductController::class, 'index']);
Route::get('products/{product}', [ProductController::class, 'show']);
Route::get('products/{product}/reviews', [ReviewController::class, 'getProductReviews']);
Route::get('products/{product}/similar', [ProductController::class, 'similar']);
Route::post('products/{product}/stock-alert', [\App\Http\Controllers\StockAlertController::class, 'store'])->whereNumber('product')->middleware('throttle:stock-alerts');

Route::post('orders/guest', [OrderController::class, 'guestOrder'])->middleware('throttle:guest-orders');
Route::post('orders/guest/quote', [OrderController::class, 'guestQuote'])->middleware('throttle:promo-quote');

Route::group(['middleware' => 'auth:sanctum'], function () {

    Route::post('reviews', [ReviewController::class, 'storeReview']);

    Route::get('cart', [CartController::class, 'index']);
    Route::post('cart/items', [CartController::class, 'store']);
    Route::put('cart/items/{cartItem}', [CartController::class, 'update']);
    Route::delete('cart/items/{cartItem}', [CartController::class, 'destroy']);
    Route::post('cart/boxes', [CartController::class, 'storeBox']);
    Route::put('cart/boxes/{cartBox}', [CartController::class, 'updateBox'])->whereNumber('cartBox');
    Route::delete('cart/boxes/{cartBox}', [CartController::class, 'destroyBox'])->whereNumber('cartBox');
    Route::post('cart/promo-code', [CartController::class, 'applyPromoCode']);
    Route::delete('cart/promo-code', [CartController::class, 'removePromoCode']);

    Route::post('orders', [OrderController::class, 'store']);
    Route::get('orders/paginated', [OrderController::class, 'index']);
    Route::get('orders/{id}', [OrderController::class, 'show']);
    Route::get('orders/{id}/tracking', [OrderTrackingController::class, 'show'])->whereNumber('id')->middleware('throttle:60,1');
    Route::post('orders/{id}/cancel', [OrderController::class, 'cancel']);

    Route::post('beauty-profile', [BeautyProfileController::class, 'store']);
    Route::get('beauty-profile', [BeautyProfileController::class, 'show']);

    Route::get('wishlist', [WishlistController::class, 'index']);
    Route::post('wishlist', [WishlistController::class, 'store']); // changed to body based logic usually, but test uses URL. Let's see.
    // Test uses: postJson("/api/wishlist/{$product->id}");
    // So route should be: Route::post('wishlist/{product}', 'WishlistController@store');
    Route::post('wishlist/{product}', [WishlistController::class, 'store']);
    Route::delete('wishlist/{product}', [WishlistController::class, 'destroy']);

    Route::get('collaborator', [CollaboratorController::class, 'show']);
    Route::post('collaborator/apply', [CollaboratorController::class, 'apply']);
    Route::put('collaborator', [CollaboratorController::class, 'update']);
    Route::get('collaborator/commissions', [CollaboratorController::class, 'commissions']);
    Route::get('collaborator/payouts', [CollaboratorController::class, 'payouts']);

    Route::get('profile/addresses', [ProfileController::class, 'addresses']);
    Route::post('profile/addresses', [ProfileController::class, 'storeAddress']);
    Route::put('profile/addresses/{address}', [ProfileController::class, 'updateAddress'])->whereNumber('address');
    Route::delete('profile/addresses/{address}', [ProfileController::class, 'destroyAddress'])->whereNumber('address');
    Route::get('profile', [ProfileController::class, 'show']);
    Route::get('points', [PointsController::class, 'show']);
    Route::put('profile', [ProfileController::class, 'update']);
    Route::delete('profile', [AccountController::class, 'destroy']);
});

Route::group(['prefix' => 'filters'], function () {
    Route::get('categories', [FiltersController::class, 'getCategories']);
    Route::get('brands', [FiltersController::class, 'getBrands']);
    Route::get('skin-types', [FiltersController::class, 'getSkinTypes']);
    Route::get('skin-concerns', [FiltersController::class, 'getSkinConcerns']);
    Route::get('hair-types', [FiltersController::class, 'getHairTypes']);
    Route::get('hair-concerns', [FiltersController::class, 'getHairConcerns']);
    Route::get('active-ingredients', [FiltersController::class, 'getActiveIngredients']);
});

Route::group(['prefix' => 'home'], function () {
    Route::get('/', [HomeController::class, 'index']);
    Route::get('new-arrival-products', [HomeController::class, 'newArrivals']);
    Route::get('categories', [HomeController::class, 'categories']);
    Route::get('brands', [HomeController::class, 'brands']);
    Route::get('best-seller-products', [HomeController::class, 'bestSellers']);
});
