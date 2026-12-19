<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gift_wheel_spins', function (Blueprint $table) {
            // Set when the "your code is about to expire" email is claimed, so each spin gets it at most once.
            $table->timestamp('expiry_reminder_sent_at')->nullable()->after('expires_at');
            $table->index(['expiry_reminder_sent_at', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('gift_wheel_spins', function (Blueprint $table) {
            $table->dropIndex(['expiry_reminder_sent_at', 'expires_at']);
            $table->dropColumn('expiry_reminder_sent_at');
        });
    }
};
