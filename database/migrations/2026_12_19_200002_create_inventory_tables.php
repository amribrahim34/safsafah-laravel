<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Shelf stock per product at weighted-average cost. The value is stored (not the average) so that
     * adding and removing stock never accumulates rounding drift; average cost is value / quantity.
     * No foreign key on product_id: deleting a product from the catalogue must not erase stock value.
     */
    public function up(): void
    {
        Schema::create('inventory_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->unique();
            $table->string('product_name');
            $table->integer('quantity')->default(0);
            $table->bigInteger('total_value')->default(0);
            $table->timestamps();
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            // PURCHASE_IN, PURCHASE_VOID, OPENING_STOCK, ADJUSTMENT, SALE_OUT, SALE_RETURN
            $table->string('type', 20);
            $table->integer('quantity');
            $table->bigInteger('total_value');
            $table->foreignId('purchase_line_id')->nullable()->constrained('purchase_lines')->nullOnDelete();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('memo')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_balances');
    }
};
