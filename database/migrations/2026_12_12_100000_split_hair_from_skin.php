<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hair types and hair concerns used to live inside skin_types / skin_concerns with nothing to
 * tell them apart. This adds the markers only: every existing row stays "skin" and every product
 * stays "skin" until `php artisan catalog:split-hair --apply` classifies them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('skin_types', function (Blueprint $table) {
            $table->string('target', 10)->default('skin')->index()->after('name_en');
        });

        Schema::table('skin_concerns', function (Blueprint $table) {
            $table->string('target', 10)->default('skin')->index()->after('name_en');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('product_type', 20)->default('skin')->index()->after('brand_id');
        });

        Schema::table('beauty_profiles', function (Blueprint $table) {
            $table->foreignId('hair_type_id')->nullable()->after('skin_type_id')
                ->constrained('skin_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('beauty_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hair_type_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['product_type']);
            $table->dropColumn('product_type');
        });

        Schema::table('skin_concerns', function (Blueprint $table) {
            $table->dropIndex(['target']);
            $table->dropColumn('target');
        });

        Schema::table('skin_types', function (Blueprint $table) {
            $table->dropIndex(['target']);
            $table->dropColumn('target');
        });
    }
};
