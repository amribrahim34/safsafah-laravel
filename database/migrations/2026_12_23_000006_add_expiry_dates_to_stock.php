<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional expiry date on what comes in. Which dates are still on the shelf is worked out from the movement
     * history (see ExpiryLots), so nothing about costs or balances changes.
     */
    public function up(): void
    {
        Schema::table('purchase_lines', fn (Blueprint $table) => $table->date('expiry_date')->nullable()->after('line_total'));
        Schema::table('inventory_movements', fn (Blueprint $table) => $table->date('expiry_date')->nullable()->after('total_value'));
    }

    public function down(): void
    {
        Schema::table('purchase_lines', fn (Blueprint $table) => $table->dropColumn('expiry_date'));
        Schema::table('inventory_movements', fn (Blueprint $table) => $table->dropColumn('expiry_date'));
    }
};
