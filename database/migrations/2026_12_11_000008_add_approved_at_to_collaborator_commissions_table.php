<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the order was delivered and the commission became earned. "Earned this month" is
     * counted by this date, not by the date the order was placed.
     */
    public function up(): void
    {
        Schema::table('collaborator_commissions', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable()->after('status');
            $table->index(['collaborator_id', 'approved_at']);
        });
    }

    public function down(): void
    {
        Schema::table('collaborator_commissions', function (Blueprint $table) {
            $table->dropIndex(['collaborator_id', 'approved_at']);
            $table->dropColumn('approved_at');
        });
    }
};
