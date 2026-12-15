<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * is_active:    an inactive brand is left out of the brand filters, the brands list and the home page,
     *               but its own page and its products stay reachable.
     * is_indexable: a brand that is not indexable is served with noindex and left out of the sitemap.
     */
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('logo');
            $table->boolean('is_indexable')->default(true)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'is_indexable']);
        });
    }
};
