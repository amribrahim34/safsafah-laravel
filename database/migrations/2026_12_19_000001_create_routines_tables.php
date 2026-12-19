<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Routines: a named set of products with step-by-step usage, linked to skin/hair types and concerns.
     */
    public function up(): void
    {
        Schema::create('routines', function (Blueprint $table) {
            $table->id();
            $table->string('name_en');
            $table->string('name_ar');
            $table->string('slug_en', 191)->nullable()->unique();
            $table->string('slug_ar', 191)->nullable()->unique();
            // 'skin' or 'hair', same values as skin_types.target and skin_concerns.target.
            $table->string('target', 10)->default('skin')->index();
            $table->string('seo_title_en')->nullable();
            $table->string('seo_title_ar')->nullable();
            $table->text('meta_description_en')->nullable();
            $table->text('meta_description_ar')->nullable();
            $table->text('hero_intro_en')->nullable();
            $table->text('hero_intro_ar')->nullable();
            $table->string('expected_results_en')->nullable();
            $table->string('expected_results_ar')->nullable();
            $table->json('dos_en')->nullable();
            $table->json('dos_ar')->nullable();
            $table->json('donts_en')->nullable();
            $table->json('donts_ar')->nullable();
            $table->json('faqs_en')->nullable();
            $table->json('faqs_ar')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('routine_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('routine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('step_label_en')->nullable();
            $table->string('step_label_ar')->nullable();
            // am | pm | both
            $table->string('period', 10)->default('both');
            // daily | every_other_day | times_per_week | weekly | as_needed
            $table->string('frequency', 20)->default('daily');
            $table->unsignedTinyInteger('times_per_week')->nullable();
            $table->string('amount_en')->nullable();
            $table->string('amount_ar')->nullable();
            $table->text('instructions_en')->nullable();
            $table->text('instructions_ar')->nullable();
            $table->unsignedSmallInteger('wait_minutes')->nullable();
            $table->text('warning_en')->nullable();
            $table->text('warning_ar')->nullable();
            $table->boolean('is_optional')->default(false);
            $table->timestamps();

            $table->index(['routine_id', 'position']);
        });

        Schema::create('routine_skin_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('routine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skin_type_id')->constrained()->cascadeOnDelete();
            $table->unique(['routine_id', 'skin_type_id']);
        });

        Schema::create('routine_skin_concerns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('routine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skin_concern_id')->constrained()->cascadeOnDelete();
            $table->unique(['routine_id', 'skin_concern_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routine_skin_concerns');
        Schema::dropIfExists('routine_skin_types');
        Schema::dropIfExists('routine_steps');
        Schema::dropIfExists('routines');
    }
};
