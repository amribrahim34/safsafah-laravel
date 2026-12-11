<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a supplier charges (wholesale) for a product, whether they have it right now,
     * and when we last verified that. Unavailable rows are kept on purpose: the supplier
     * may restock, and the last known price is still useful when planning orders.
     */
    public function up(): void
    {
        Schema::create('product_supplier_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->boolean('is_available')->default(true);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'supplier_id']);
            $table->index(['supplier_id', 'is_available']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_supplier_prices');
    }
};
