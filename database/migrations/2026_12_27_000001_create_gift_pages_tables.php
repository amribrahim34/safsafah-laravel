<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The gift-choosing pages. Additive only: nothing existing is renamed, dropped or retyped. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('buyer_gender', 10);
            $table->string('recipient', 20);
            $table->string('nav_label');
            $table->string('page_title');
            $table->string('meta_description', 500);
            $table->string('headline');
            $table->string('intro', 500);
            $table->string('background', 7);
            $table->json('hero_images')->nullable();
            $table->foreignId('featured_box_id')->nullable()->constrained('boxes')->nullOnDelete();
            $table->string('featured_label')->nullable();
            $table->json('group_order')->nullable();
            $table->string('card_heading');
            $table->string('card_to', 40);
            $table->string('card_from', 40);
            $table->string('card_message', 150);
            $table->string('closing_heading');
            $table->string('whatsapp_message', 500);
            $table->timestamps();
        });

        Schema::create('gift_page_boxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gift_page_id')->constrained('gift_pages')->cascadeOnDelete();
            $table->foreignId('box_id')->constrained('boxes')->cascadeOnDelete();
            $table->string('line');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->unique(['gift_page_id', 'box_id']);
        });

        Schema::table('boxes', function (Blueprint $table) {
            $table->string('gift_name')->nullable();
            $table->string('card_color', 7)->nullable();
            $table->string('gift_group', 20)->nullable();
            $table->json('display_steps')->nullable();
        });

        // Which gift page brought the box: kept on the cart line so it survives until the order.
        Schema::table('cart_boxes', function (Blueprint $table) {
            $table->string('gift_page_slug')->nullable();
        });

        Schema::table('order_boxes', function (Blueprint $table) {
            $table->string('gift_page_slug')->nullable()->index();
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->json('gift_wrapped_image')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('gift_wrapped_image'));
        Schema::table('order_boxes', function (Blueprint $table) {
            $table->dropIndex(['gift_page_slug']);
            $table->dropColumn('gift_page_slug');
        });
        Schema::table('cart_boxes', fn (Blueprint $table) => $table->dropColumn('gift_page_slug'));
        Schema::table('boxes', fn (Blueprint $table) => $table->dropColumn(['gift_name', 'card_color', 'gift_group', 'display_steps']));
        Schema::dropIfExists('gift_page_boxes');
        Schema::dropIfExists('gift_pages');
    }
};
