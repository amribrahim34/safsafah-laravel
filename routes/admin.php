<?php

use App\Http\Controllers\Admin\ActiveIngrediantController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BeautyProfileController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CollaboratorController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\CrmController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\GiftWheelPrizeController;
use App\Http\Controllers\Admin\GiftWheelSpinController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\OrderShipmentController;
use App\Http\Controllers\Admin\OrderShippingQuoteController;
use App\Http\Controllers\Admin\ShipmentTrackingController;
use App\Http\Controllers\Admin\ShippingCityController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductMediaController;
use App\Http\Controllers\Admin\ProductSupplierPriceController;
use App\Http\Controllers\Admin\PromoCodeController;
use App\Http\Controllers\Admin\PushNotificationController;
use App\Http\Controllers\Admin\RoutineController;
use App\Http\Controllers\Admin\SkinConcernController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SkinTypesController;
use App\Http\Controllers\Admin\StockAlertController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\SupplierSourcingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\Accounting\AccountController as AccountingAccountController;
use App\Http\Controllers\Admin\Accounting\ExpenseController as AccountingExpenseController;
use App\Http\Controllers\Admin\Accounting\InventoryController;
use App\Http\Controllers\Admin\Accounting\JournalEntryController;
use App\Http\Controllers\Admin\Accounting\CodController;
use App\Http\Controllers\Admin\Accounting\OverviewController;
use App\Http\Controllers\Admin\Accounting\PurchaseController;
use App\Http\Controllers\Admin\Accounting\SalesAccountingController;
use App\Http\Controllers\Admin\Accounting\OpeningBalanceController;
use App\Http\Controllers\Admin\Accounting\PeriodController;
use App\Http\Controllers\Admin\Accounting\ReportController as AccountingReportController;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'admin'], function () {
    // Auth Routes
    Route::post('login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'is_admin'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        // Dashboard (split endpoints for parallel loading)
        Route::prefix('dashboard')->group(function () {
            Route::get('stats',         [DashboardController::class, 'stats']);
            Route::get('orders-status', [DashboardController::class, 'ordersStatus']);
            Route::get('revenue-chart', [DashboardController::class, 'revenueChart']);
            Route::get('top-products',  [DashboardController::class, 'topProducts']);
        });

        // Select endpoints (must be before apiResource)
        Route::get('brands/select', [BrandController::class, 'select']);
        Route::get('categories/select', [CategoryController::class, 'select']);
        Route::get('skin-types/select', [SkinTypesController::class, 'select']);
        Route::get('skin-concerns/select', [SkinConcernController::class, 'select']);
        Route::get('routines/select', [RoutineController::class, 'select']);
        Route::get('active-ingredients/select', [ActiveIngrediantController::class, 'select']);
        Route::get('suppliers/select', [SupplierController::class, 'select']);

        Route::post('blogs/upload-image', [BlogController::class, 'uploadImage']);
        Route::apiResource('blogs', BlogController::class);
        Route::get('blog-categories/select', [BlogCategoryController::class, 'select']);
        Route::apiResource('blog-categories', BlogCategoryController::class);
        Route::apiResource('active-ingredients', ActiveIngrediantController::class);
        Route::apiResource('categories', CategoryController::class);
        Route::get('promo-codes/{promoCode}/orders', [PromoCodeController::class, 'orders']);
        Route::apiResource('promo-codes', PromoCodeController::class);

        // Gift wheel
        Route::get('gift-wheel/spins/export', [GiftWheelSpinController::class, 'export']);
        Route::get('gift-wheel/spins', [GiftWheelSpinController::class, 'index']);
        Route::apiResource('gift-wheel/prizes', GiftWheelPrizeController::class)->parameters(['prizes' => 'gift_wheel_prize'])
            ->names('admin.gift-wheel.prizes');
        Route::apiResource('products', ProductController::class);
        Route::post('products/{product}/media', [ProductMediaController::class, 'store']);
        Route::put('products/{product}/media/order', [ProductMediaController::class, 'reorder']);
        Route::put('products/{product}/media/{media}/primary', [ProductMediaController::class, 'setPrimary']);
        Route::patch('products/{product}/media/{media}', [ProductMediaController::class, 'update']);
        Route::delete('products/{product}/media/{media}', [ProductMediaController::class, 'destroy']);
        Route::get('products/{product}/supplier-prices', [ProductSupplierPriceController::class, 'index']);
        Route::post('products/{product}/supplier-prices', [ProductSupplierPriceController::class, 'store']);
        Route::put('supplier-prices/{supplierPrice}', [ProductSupplierPriceController::class, 'update']);
        Route::post('supplier-prices/{supplierPrice}/check', [ProductSupplierPriceController::class, 'markChecked']);
        Route::delete('supplier-prices/{supplierPrice}', [ProductSupplierPriceController::class, 'destroy']);
        Route::apiResource('suppliers', SupplierController::class);
        Route::get('collaborators/{collaborator}/commissions', [CollaboratorController::class, 'commissions']);
        Route::get('collaborators/{collaborator}/payouts', [CollaboratorController::class, 'payouts']);
        Route::post('collaborators/{collaborator}/payouts', [CollaboratorController::class, 'storePayout']);
        Route::post('collaborators/{collaborator}/promo-codes', [CollaboratorController::class, 'attachPromoCodes']);
        Route::delete('collaborators/{collaborator}/promo-codes/{promoCode}', [CollaboratorController::class, 'detachPromoCode']);
        Route::apiResource('collaborators', CollaboratorController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::apiResource('contact-messages', ContactMessageController::class);
        Route::apiResource('brands', BrandController::class);
        Route::apiResource('skin-types', SkinTypesController::class);
        Route::apiResource('skin-concerns', SkinConcernController::class);
        Route::apiResource('routines', RoutineController::class);

        // Gift boxes. The fixed paths come before {box}.
        Route::get('boxes/products', [\App\Http\Controllers\Admin\BoxController::class, 'products']);
        Route::put('boxes/order', [\App\Http\Controllers\Admin\BoxController::class, 'reorder']);
        Route::apiResource('boxes', \App\Http\Controllers\Admin\BoxController::class)->whereNumber('box');

        // Gift pages. The fixed paths come before {giftPage}.
        Route::post('gift-pages/images', [\App\Http\Controllers\Admin\GiftPageController::class, 'upload']);
        Route::put('gift-pages/order', [\App\Http\Controllers\Admin\GiftPageController::class, 'reorder']);
        Route::apiResource('gift-pages', \App\Http\Controllers\Admin\GiftPageController::class)
            ->parameters(['gift-pages' => 'giftPage'])->whereNumber('giftPage');
        Route::post('settings/gift-wrapped-image', [\App\Http\Controllers\Admin\GiftPageController::class, 'setWrappedImage']);
        Route::delete('settings/gift-wrapped-image', [\App\Http\Controllers\Admin\GiftPageController::class, 'removeWrappedImage']);
        Route::apiResource('beauty-profiles', BeautyProfileController::class);
        Route::get('pending-orders/sourcing', [SupplierSourcingController::class, 'pendingOrders']);
        Route::get('orders/{order}/supplier-availability', [SupplierSourcingController::class, 'order']);
        // Before the resource, so "customer" is not read as an order id
        Route::get('orders/customer', [OrderController::class, 'customer']);
        Route::post('orders/quote', [OrderController::class, 'quote']);
        Route::post('orders/{order}/confirm-payment', [OrderController::class, 'confirmPayment'])->whereNumber('order');
        Route::apiResource('orders', OrderController::class);

        // Follow-up: chats, reminders and what came of each order
        Route::prefix('crm')->group(function () {
            Route::get('today', [CrmController::class, 'today']);
            Route::get('offer-codes', [CrmController::class, 'offerCodes']);
            Route::get('contacts', [CrmController::class, 'contacts']);
            Route::post('contacts', [CrmController::class, 'storeContact']);
            Route::patch('contacts/{contact}', [CrmController::class, 'updateContact']);
            Route::post('contacts/{contact}/offers', [CrmController::class, 'storeOffer']);
            Route::get('contacts/{contact}', [CrmController::class, 'showContact']);
            Route::post('orders/{order}/log', [CrmController::class, 'logOrder']);
            Route::post('follow-ups/{followUp}/log', [CrmController::class, 'logFollowUp']);
            Route::patch('follow-ups/{followUp}', [CrmController::class, 'updateFollowUp']);
        });

        // Who is waiting for a sold-out product
        Route::get('stock-alerts', [StockAlertController::class, 'index']);
        Route::get('stock-alerts/{product}', [StockAlertController::class, 'show'])->whereNumber('product');
        Route::patch('stock-alerts/{alert}/contacted', [StockAlertController::class, 'contacted'])->whereNumber('alert');

        // Shipping (price, book and track with a carrier)
        Route::get('shipping/cities', [ShippingCityController::class, 'index']);
        Route::get('orders/{order}/shipment', [OrderShipmentController::class, 'show']);
        Route::post('orders/{order}/shipment', [OrderShipmentController::class, 'store']);
        Route::delete('orders/{order}/shipment', [OrderShipmentController::class, 'destroy']);
        Route::post('orders/{order}/shipment/tracking', [ShipmentTrackingController::class, 'store']);
        Route::post('orders/{order}/shipping-quotes', [OrderShippingQuoteController::class, 'store']);

        // User management
        Route::get('users/export', [UserController::class, 'export']);           // must be before {user}
        Route::get('users/{user}/favorites', [UserController::class, 'favorites']);
        Route::apiResource('users', UserController::class)->only(['index', 'show', 'destroy']);

        // The dashboard's own notifications (new orders, status changes, applications)
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');

        // Push notifications (FCM topics or one customer)
        Route::get('push-notifications/topics', [PushNotificationController::class, 'topics']);
        Route::post('push-notifications/estimate', [PushNotificationController::class, 'estimate']);
        Route::get('push-notifications', [PushNotificationController::class, 'index']);
        Route::post('push-notifications', [PushNotificationController::class, 'store']);
        Route::get('push-notifications/{pushNotification}', [PushNotificationController::class, 'show']);

        // Accounting (double-entry books). Only admins flagged can_access_accounting.
        Route::middleware('accounting')->prefix('accounting')->group(function () {
            Route::apiResource('accounts', AccountingAccountController::class)->except(['show']);

            Route::get('opening-balances', [OpeningBalanceController::class, 'show']);
            Route::post('opening-balances', [OpeningBalanceController::class, 'store']);

            Route::get('journal-entries', [JournalEntryController::class, 'index']);
            Route::post('journal-entries', [JournalEntryController::class, 'store']);
            Route::get('journal-entries/{id}', [JournalEntryController::class, 'show'])->whereNumber('id');
            Route::post('journal-entries/{id}/reverse', [JournalEntryController::class, 'reverse'])->whereNumber('id');

            Route::get('expenses', [AccountingExpenseController::class, 'index']);
            Route::post('expenses', [AccountingExpenseController::class, 'store']);
            Route::get('expenses/{expense}', [AccountingExpenseController::class, 'show']);
            Route::post('expenses/{expense}/void', [AccountingExpenseController::class, 'void']);
            Route::get('expenses/{expense}/attachment', [AccountingExpenseController::class, 'attachment']);

            Route::get('purchases', [PurchaseController::class, 'index']);
            Route::post('purchases', [PurchaseController::class, 'store']);
            Route::get('purchases/{purchase}', [PurchaseController::class, 'show']);
            Route::post('purchases/{purchase}/void', [PurchaseController::class, 'void']);
            Route::get('purchases/{purchase}/attachment', [PurchaseController::class, 'attachment']);
            Route::post('purchases/{purchase}/payments', [PurchaseController::class, 'storePayment']);
            Route::post('supplier-payments/{payment}/void', [PurchaseController::class, 'voidPayment']);

            Route::get('inventory', [InventoryController::class, 'index']);
            Route::get('inventory/{productId}/movements', [InventoryController::class, 'movements'])->whereNumber('productId');
            Route::post('inventory/opening-stock', [InventoryController::class, 'openingStock']);
            Route::post('inventory/adjustments', [InventoryController::class, 'adjust']);
            Route::patch('inventory/movements/{movement}/expiry', [InventoryController::class, 'updateExpiry']);
            Route::patch('purchase-lines/{line}/expiry', [PurchaseController::class, 'updateLineExpiry']);

            Route::get('sales/summary', [SalesAccountingController::class, 'summary']);
            Route::get('sales/orders', [SalesAccountingController::class, 'orders']);
            Route::get('sales/products', [SalesAccountingController::class, 'products']);
            Route::post('sales/settle-costs', [SalesAccountingController::class, 'settleCosts']);
            Route::post('sales/backfill', [SalesAccountingController::class, 'runBackfill']);
            Route::get('settings', [SalesAccountingController::class, 'showSettings']);
            Route::put('settings', [SalesAccountingController::class, 'updateSettings']);

            Route::get('overview', OverviewController::class);

            Route::get('cod/outstanding', [CodController::class, 'outstanding']);
            Route::get('cod/remittances', [CodController::class, 'index']);
            Route::post('cod/remittances', [CodController::class, 'store']);
            Route::post('cod/remittances/{remittance}/void', [CodController::class, 'void']);

            Route::get('periods/{year}/{month}/reconciliation', [PeriodController::class, 'reconciliation'])->whereNumber(['year', 'month']);
            Route::put('periods/{year}/{month}/reconciliation', [PeriodController::class, 'saveReconciliation'])->whereNumber(['year', 'month']);
            Route::get('periods', [PeriodController::class, 'index']);
            Route::get('periods/{year}/{month}/checklist', [PeriodController::class, 'checklist'])->whereNumber(['year', 'month']);
            Route::post('periods/{year}/{month}/close', [PeriodController::class, 'close'])->whereNumber(['year', 'month']);
            Route::post('periods/{year}/{month}/reopen', [PeriodController::class, 'reopen'])->whereNumber(['year', 'month']);

            Route::prefix('reports')->group(function () {
                Route::get('trial-balance', [AccountingReportController::class, 'trialBalance']);
                Route::get('profit-and-loss', [AccountingReportController::class, 'profitAndLoss']);
                Route::get('balance-sheet', [AccountingReportController::class, 'balanceSheet']);
                Route::get('general-ledger', [AccountingReportController::class, 'generalLedger']);
                Route::get('marketing', [AccountingReportController::class, 'marketing']);
                Route::get('supplier-payables', [AccountingReportController::class, 'supplierPayables']);
                Route::get('inventory-valuation', [AccountingReportController::class, 'inventoryValuation']);
                Route::get('cod-ageing', [AccountingReportController::class, 'codAgeing']);
                Route::get('sales-profit', [AccountingReportController::class, 'salesProfit']);
                Route::get('product-profit', [AccountingReportController::class, 'productProfit']);
            });
        });

        // Settings (singleton resource)
        Route::get('settings', [SettingController::class, 'show']);
        Route::put('settings', [SettingController::class, 'update']);
    });
});
