<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Optional short names for the Arabic page and Merchant titles, and the Arabic meta description. */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('seo_name_ar', 150)->nullable();
            $table->string('seo_name_en', 150)->nullable();
            $table->string('meta_description_ar', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['seo_name_ar', 'seo_name_en', 'meta_description_ar']);
        });
    }
};
