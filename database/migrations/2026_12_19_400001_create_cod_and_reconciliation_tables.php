<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money the courier collected from customers and later paid over (minus its fees). Piastres.
        Schema::create('cod_remittances', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40)->nullable();
            $table->date('remittance_date')->index();
            $table->bigInteger('gross');
            $table->bigInteger('shipping_fees')->default(0);
            $table->bigInteger('other_fees')->default(0);
            $table->bigInteger('net_received');
            $table->unsignedBigInteger('deposit_account_id');
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->timestamps();
        });

        Schema::create('cod_remittance_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cod_remittance_id')->index();
            $table->unsignedBigInteger('order_id')->index();
            $table->bigInteger('amount');
            $table->timestamps();
        });

        // What the owner found in the real bank / wallet / cash drawer at the end of a month.
        Schema::create('period_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedBigInteger('account_id');
            $table->bigInteger('statement_balance');
            $table->bigInteger('ledger_balance');
            $table->bigInteger('difference');
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('reconciled_by_admin_id')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month', 'account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_reconciliations');
        Schema::dropIfExists('cod_remittance_orders');
        Schema::dropIfExists('cod_remittances');
    }
};
