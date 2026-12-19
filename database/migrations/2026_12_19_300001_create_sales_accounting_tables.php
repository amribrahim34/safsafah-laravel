<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Small key/value store for the accounting options (when sales start posting, which account takes online payments...).
        Schema::create('accounting_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // What each completed order booked as revenue. Money in piastres. A row is "active" until the order stops
        // being completed, then it is stamped reversed_at (the ledger holds the reversing entry).
        Schema::create('order_revenues', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('journal_entry_id');
            $table->date('entry_date')->index();
            $table->bigInteger('sales');
            $table->bigInteger('discounts');
            $table->bigInteger('shipping_income');
            $table->bigInteger('total');
            $table->string('payment_method', 30)->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
        });

        // What each order item cost us, so every order's profit can be explained.
        Schema::create('order_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('order_item_id')->index();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedInteger('quantity');
            $table->bigInteger('total_cost');
            // ORDER_PURCHASE (bought for this order), STOCK (shelf, average cost) or MIXED.
            $table->string('source', 20);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_costs');
        Schema::dropIfExists('order_revenues');
        Schema::dropIfExists('accounting_settings');
    }
};
