<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Optional: without it a product gets no "running out" reminder.
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('refill_days')->nullable();
        });

        // Which product a refill reminder is about, so buying it again can close it.
        Schema::table('crm_follow_ups', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('crm_follow_ups', fn (Blueprint $table) => $table->dropConstrainedForeignId('product_id'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('refill_days'));
    }
};
