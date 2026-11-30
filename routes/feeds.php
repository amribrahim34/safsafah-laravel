<?php

use App\Http\Controllers\Feeds\GoogleMerchantFeedController;
use Illuminate\Support\Facades\Route;

Route::get('feeds/google-merchant/{locale}.xml', [GoogleMerchantFeedController::class, 'show'])
    ->whereIn('locale', ['en', 'ar'])
    ->name('feeds.google-merchant');
