<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A spending document (marketing, rent, packaging...). Saving one posts its journal entry;
     * voiding one posts the reversing entry and keeps the row for the audit trail.
     */
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('expense_date');
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('paid_from_account_id')->constrained('accounts')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('vendor')->nullable();
            $table->string('reference')->nullable();
            // Marketing campaign / platform tag, reported on its own.
            $table->string('campaign', 120)->nullable();
            $table->text('notes')->nullable();
            $table->string('attachment_path', 500)->nullable();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('expense_date');
            $table->index('campaign');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
