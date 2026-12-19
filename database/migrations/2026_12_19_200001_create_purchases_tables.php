<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supplier bills. A purchase is paid on the spot (paid_from_account_id) or left on credit, in which
     * case later payments settle it. Like expenses, a purchase is never edited: it is voided and re-entered.
     */
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('purchase_date');
            $table->string('invoice_number')->nullable();
            $table->unsignedBigInteger('total');
            // Set when the bill was paid in full at purchase time; null means it is on credit.
            $table->foreignId('paid_from_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->string('attachment_path', 500)->nullable();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('purchase_date');
        });

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            // Products can be deleted from the catalogue; the books keep the name they were bought under.
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_name');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_cost');
            $table->unsignedBigInteger('line_total');
            // STOCK joins the shelf stock; ORDER is bought for one customer order and costed to it when it completes.
            $table->string('allocation', 10)->default('STOCK');
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            // Set once an ORDER line has been charged to its order's cost of goods sold.
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['allocation', 'consumed_at']);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchases')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->foreignId('paid_from_account_id')->constrained('accounts')->restrictOnDelete();
            $table->date('payment_date');
            $table->string('reference')->nullable();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('purchase_lines');
        Schema::dropIfExists('purchases');
    }
};
