<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Gift boxes. Additive only: nothing existing is renamed, dropped or retyped. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boxes', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('slug')->unique();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->foreignId('skin_type_id')->nullable()->constrained('skin_types')->nullOnDelete();
            $table->string('image')->nullable();
            $table->decimal('packaging_price', 10, 2)->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // The recipe. It holds no prices.
        Schema::create('box_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('box_id')->constrained('boxes')->cascadeOnDelete();
            // Null when the product was deleted: the box is then unavailable rather than silently smaller.
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->unique(['box_id', 'product_id']);
        });

        // Boxes waiting in a signed-in shopper's cart, kept apart from cart_items so the mobile app's cart is unchanged.
        Schema::create('cart_boxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('box_id')->constrained('boxes')->cascadeOnDelete();
            $table->string('card_from', 40);
            $table->string('card_to', 40);
            $table->string('card_message', 150);
            $table->date('needed_by');
            $table->boolean('ships_to_recipient')->default(false);
            $table->string('recipient_phone', 20)->nullable();
            $table->timestamps();
        });

        // The gift slip of an order. No products total here, or the money would be counted twice.
        Schema::create('order_boxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('box_id')->nullable()->constrained('boxes')->nullOnDelete();
            $table->string('box_name');
            $table->decimal('packaging_price', 10, 2);
            $table->decimal('packaging_cost', 10, 2);
            $table->string('card_from', 40);
            $table->string('card_to', 40);
            $table->string('card_message', 150);
            $table->date('needed_by')->index();
            $table->boolean('ships_to_recipient')->default(false);
            $table->string('recipient_phone', 20)->nullable();
            $table->timestamps();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('order_box_id')->nullable()->index();
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->decimal('gift_packaging_price', 10, 2)->default(140);
            $table->decimal('gift_packaging_cost', 10, 2)->default(100);
            $table->unsignedInteger('gift_min_lead_days')->default(10);
            $table->text('gift_prepay_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['gift_packaging_price', 'gift_packaging_cost', 'gift_min_lead_days', 'gift_prepay_details']);
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex(['order_box_id']);
            $table->dropColumn('order_box_id');
        });
        Schema::dropIfExists('order_boxes');
        Schema::dropIfExists('cart_boxes');
        Schema::dropIfExists('box_items');
        Schema::dropIfExists('boxes');
    }
};
