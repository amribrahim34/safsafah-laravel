<?php

use App\Services\Admin\Accounting\DefaultChartOfAccounts;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Production never runs seeders, and the posting code relies on these accounts existing.
     */
    public function up(): void
    {
        DefaultChartOfAccounts::seed();
    }

    public function down(): void
    {
        // The accounts are kept: they may already carry journal lines.
    }
};
