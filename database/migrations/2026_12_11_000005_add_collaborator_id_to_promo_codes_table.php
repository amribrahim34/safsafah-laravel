<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A promo code may belong to one collaborator (optional); a collaborator can own many codes.
     * Codes without a collaborator behave exactly as before.
     */
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            // Deleting a collaborator keeps the code usable as a plain promo code.
            $table->foreignId('collaborator_id')->nullable()->after('id')
                ->constrained('collaborators')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('collaborator_id');
        });
    }
};
