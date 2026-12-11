<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Collaborators who earn a commission on orders placed with their promo codes.
     *
     * A collaborator is a regular customer account (users row) that joined the program, so they
     * log in with the normal website login. `status` covers the whole lifecycle: someone who
     * applied from the "join us" page waits as `PENDING` until an admin approves them.
     */
    public function up(): void
    {
        Schema::create('collaborators', function (Blueprint $table) {
            $table->id();
            // Restrict instead of cascade: never wipe commission history by deleting a user.
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('PENDING');
            // Percentage of the order's net amount (see collaborator_commissions.commission_base).
            // Copied onto each commission when it is earned, so changing it later is not retroactive.
            $table->decimal('commission_rate', 5, 2)->default(10);
            // The code the applicant asked for on the "join us" form; admin turns it into a real promo code.
            $table->string('requested_code', 50)->nullable();
            $table->string('instagram_url', 500)->nullable();
            $table->string('tiktok_url', 500)->nullable();
            $table->string('facebook_url', 500)->nullable();
            $table->string('youtube_url', 500)->nullable();
            // Where to send the money, e.g. "Vodafone Cash" + the number / IBAN.
            $table->string('payout_method', 50)->nullable();
            $table->string('payout_details')->nullable();
            // Internal admin notes; never shown to the collaborator.
            $table->text('notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collaborators');
    }
};
