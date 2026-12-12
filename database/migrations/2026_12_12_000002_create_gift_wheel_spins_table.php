<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_wheel_spins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('mobile', 20)->nullable();
            $table->foreignId('gift_wheel_prize_id')->nullable()->constrained()->nullOnDelete();
            // Snapshot of the prize at spin time, so later edits or deletes don't rewrite history.
            $table->string('prize_label_ar');
            $table->string('prize_label_en');
            $table->string('prize_type', 20);
            $table->decimal('prize_value', 10, 2)->nullable();
            $table->foreignId('promo_code_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 50)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();

            $table->index(['email', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_wheel_spins');
    }
};
