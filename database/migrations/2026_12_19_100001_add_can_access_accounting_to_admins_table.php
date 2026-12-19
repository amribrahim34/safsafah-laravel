<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The books are private: only admins with this flag can open the accounting section.
     * Existing admins keep access so nobody is locked out on deploy; new admins start without it.
     */
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->boolean('can_access_accounting')->default(false)->after('password');
        });

        DB::table('admins')->update(['can_access_accounting' => true]);
    }

    public function down(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->dropColumn('can_access_accounting');
        });
    }
};
