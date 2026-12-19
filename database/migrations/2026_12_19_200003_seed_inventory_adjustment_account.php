<?php

use App\Services\Admin\Accounting\DefaultChartOfAccounts;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Adds the stock-count adjustment account; existing accounts are left untouched. */
    public function up(): void
    {
        DefaultChartOfAccounts::seed();
    }

    public function down(): void
    {
    }
};
