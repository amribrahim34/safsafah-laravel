<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per closed (or once-closed) month. A month without a row is open.
     * `snapshot` keeps the trial balance totals at close time so a later difference is visible.
     */
    public function up(): void
    {
        Schema::create('fiscal_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 10)->default('OPEN');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->json('snapshot')->nullable();
            // Every close / reopen, newest last: [{action, at, admin_id, note}]
            $table->json('history')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_periods');
    }
};
