<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chart of accounts. `system_key` lets the code find an account (e.g. COD_RECEIVABLE) even after it
     * is renamed or renumbered; system accounts cannot be deleted or change type.
     */
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name_en');
            $table->string('name_ar');
            // ASSET, LIABILITY, EQUITY, REVENUE, COGS, EXPENSE
            $table->string('type', 20);
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('system_key', 50)->nullable()->unique();
            // Cash, bank and wallet accounts: can be picked as "paid from" and are reconciled at month end.
            $table->boolean('is_cash')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('type');
        });
    }

    public function down(): void
    {
        // Sub-accounts first: SQLite checks the self-referencing parent_id key while dropping the table.
        if (Schema::hasTable('accounts')) {
            DB::table('accounts')->whereNotNull('parent_id')->delete();
        }

        Schema::dropIfExists('accounts');
    }
};
