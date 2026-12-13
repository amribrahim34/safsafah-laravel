<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            // Unique: an order has one live shipment, so a double click cannot book two couriers.
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('status', 30);
            $table->string('tracking_number')->nullable()->index();
            $table->text('label_url')->nullable();
            $table->double('cost')->nullable();
            $table->string('cost_currency', 3)->nullable();
            $table->double('cod_amount')->default(0);
            $table->double('weight');
            $table->unsignedInteger('pieces')->default(1);
            $table->string('city');
            $table->text('address');
            $table->string('phone', 30);
            $table->json('events')->nullable();
            $table->timestamp('tracked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
