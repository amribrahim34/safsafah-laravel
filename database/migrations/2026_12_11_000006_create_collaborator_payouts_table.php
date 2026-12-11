<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per money transfer sent to a collaborator. A payout settles many commissions
     * at once (collaborator_commissions.payout_id), e.g. everything earned during a month.
     */
    public function up(): void
    {
        Schema::create('collaborator_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collaborator_id')->constrained('collaborators')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 50)->nullable();
            // Transfer / receipt number, for reconciling with the bank or wallet statement.
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at');
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['collaborator_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collaborator_payouts');
    }
};
