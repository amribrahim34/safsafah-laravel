<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ledger. Amounts are integer piastres. Entries are never edited or deleted once posted:
     * a mistake is corrected with a reversing entry (reverses_entry_id).
     */
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            // Sequential, gap-free number shown to the user (JE-000001).
            $table->unsignedBigInteger('number')->unique();
            $table->date('entry_date');
            $table->string('memo', 500)->nullable();
            // MANUAL, OPENING, EXPENSE, ... Used for filtering and to protect system entries from manual reversal rules.
            $table->string('kind', 30)->default('MANUAL');
            // Set for automatic entries; the unique key makes posting the same event twice impossible.
            $table->string('source_type', 60)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('event', 60)->nullable();
            $table->foreignId('reverses_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['source_type', 'source_id', 'event']);
            $table->index('entry_date');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->string('memo', 500)->nullable();
            // Free tag for reporting: campaign name, order id, supplier id...
            $table->string('dimension', 120)->nullable();
            $table->timestamps();

            $table->index(['account_id', 'journal_entry_id']);
            $table->index('dimension');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
    }
};
