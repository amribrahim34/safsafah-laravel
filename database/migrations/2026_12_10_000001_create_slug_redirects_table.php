<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Retired URL slugs. A row says "this old slug used to belong to entity X".
     * It never stores a destination, so renaming an entity many times can never
     * produce a redirect chain: every old slug resolves to the entity's CURRENT slug.
     */
    public function up(): void
    {
        Schema::create('slug_redirects', function (Blueprint $table) {
            $table->id();
            // Table name of the entity: products, brands, categories, blogs, active_ingredients, skin_concerns.
            $table->string('entity_type', 40);
            $table->unsignedBigInteger('entity_id');
            $table->string('old_slug', 191);
            // Informational only ('en' | 'ar' | null). Lookups ignore it.
            $table->string('locale', 5)->nullable();
            $table->timestamps();

            $table->unique(['entity_type', 'old_slug']);
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slug_redirects');
    }
};
