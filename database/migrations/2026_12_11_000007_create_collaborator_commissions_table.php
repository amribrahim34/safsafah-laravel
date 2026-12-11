<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The commission a collaborator earns on one order (at most one per order).
     *
     * Lifecycle (status): PENDING -> APPROVED -> PAID, or CANCELLED.
     *  - PENDING:   order placed, not finished yet, so the money is not guaranteed
     *  - APPROVED:  order completed, the collaborator is owed this amount
     *  - PAID:      included in a payout (payout_id is set)
     *  - CANCELLED: order was canceled / refunded / failed
     *
     * The base, rate and amount are snapshots taken when the commission is created, so later
     * changes to the collaborator's rate or the promo code never rewrite what was already earned.
     */
    public function up(): void
    {
        Schema::create('collaborator_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collaborator_id')->constrained('collaborators')->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            // The code that brought the order; stays readable even if the code is deleted.
            $table->foreignId('promo_code_id')->nullable()->constrained('promo_codes')->nullOnDelete();
            // Amount the percentage was applied to (net of discount, excluding shipping).
            $table->decimal('commission_base', 12, 2);
            $table->decimal('commission_rate', 5, 2);
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('PENDING');
            $table->foreignId('payout_id')->nullable()->constrained('collaborator_payouts')->restrictOnDelete();
            $table->timestamps();

            $table->index(['collaborator_id', 'status']);
            $table->index(['collaborator_id', 'created_at']);
            $table->index('payout_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collaborator_commissions');
    }
};
