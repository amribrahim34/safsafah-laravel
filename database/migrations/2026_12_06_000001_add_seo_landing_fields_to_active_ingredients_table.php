<?php

use App\Services\Slug\SlugGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('active_ingredients', function (Blueprint $table) {
            $table->string('slug_en', 191)->nullable()->unique()->after('name_en');
            $table->string('slug_ar', 191)->nullable()->unique()->after('slug_en');
            $table->string('seo_title_en', 255)->nullable()->after('slug_ar');
            $table->string('seo_title_ar', 255)->nullable()->after('seo_title_en');
            $table->text('meta_description_en')->nullable()->after('seo_title_ar');
            $table->text('meta_description_ar')->nullable()->after('meta_description_en');
            $table->text('hero_intro_en')->nullable()->after('meta_description_ar');
            $table->text('hero_intro_ar')->nullable()->after('hero_intro_en');
            $table->longText('how_it_works_en')->nullable()->after('hero_intro_ar');
            $table->longText('how_it_works_ar')->nullable()->after('how_it_works_en');
            $table->text('usage_tips_en')->nullable()->after('how_it_works_ar');
            $table->text('usage_tips_ar')->nullable()->after('usage_tips_en');
            $table->json('pairs_well_with')->nullable()->after('usage_tips_ar');
            $table->json('avoid_mixing_with')->nullable()->after('pairs_well_with');
            $table->json('featured_products')->nullable()->after('avoid_mixing_with');
            $table->json('routine_steps')->nullable()->after('featured_products');
            $table->json('faqs_en')->nullable()->after('routine_steps');
            $table->json('faqs_ar')->nullable()->after('faqs_en');
            $table->boolean('is_active')->default(true)->index()->after('faqs_ar');
        });

        $this->backfillSlugs('active_ingredients');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('active_ingredients', function (Blueprint $table) {
            $table->dropUnique(['slug_en']);
            $table->dropUnique(['slug_ar']);
            $table->dropIndex(['is_active']);
            $table->dropColumn([
                'slug_en',
                'slug_ar',
                'seo_title_en',
                'seo_title_ar',
                'meta_description_en',
                'meta_description_ar',
                'hero_intro_en',
                'hero_intro_ar',
                'how_it_works_en',
                'how_it_works_ar',
                'usage_tips_en',
                'usage_tips_ar',
                'pairs_well_with',
                'avoid_mixing_with',
                'featured_products',
                'routine_steps',
                'faqs_en',
                'faqs_ar',
                'is_active',
            ]);
        });
    }

    private function backfillSlugs(string $table): void
    {
        $slugGenerator = app(SlugGenerator::class);
        $rows = DB::table($table)->orderBy('id')->get(['id', 'name_en', 'name_ar', 'slug_en', 'slug_ar']);

        foreach ($rows as $row) {
            $updates = [];

            if (empty($row->slug_en) && ! empty($row->name_en)) {
                $updates['slug_en'] = $slugGenerator->uniqueSlug($table, (string) $row->name_en, (int) $row->id, 'slug_en');
            }

            if (empty($row->slug_ar) && ! empty($row->name_ar)) {
                $updates['slug_ar'] = $slugGenerator->uniqueArabicSlug($table, (string) $row->name_ar, (int) $row->id, 'slug_ar');
            }

            if ($updates !== []) {
                DB::table($table)->where('id', $row->id)->update($updates);
            }
        }
    }
};
