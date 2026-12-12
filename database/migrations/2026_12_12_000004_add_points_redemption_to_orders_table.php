<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Loyalty points the customer spent on this order, and the EGP they took off the total.
            $table->unsignedInteger('points_redeemed')->default(0)->after('discount');
            $table->double('points_discount')->default(0)->after('points_redeemed');
        });

        Schema::table('points_transactions', function (Blueprint $table) {
            $table->index(['source', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::table('points_transactions', function (Blueprint $table) {
            $table->dropIndex(['source', 'reference_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['points_redeemed', 'points_discount']);
        });
    }
};
