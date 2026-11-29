<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('slug', 191)->nullable()->unique()->after('name_en');
            $table->text('description_ar')->nullable()->after('slug');
            $table->text('description_en')->nullable()->after('description_ar');
            $table->string('meta_title_ar', 255)->nullable()->after('description_en');
            $table->string('meta_title_en', 255)->nullable()->after('meta_title_ar');
            $table->string('meta_description_ar', 255)->nullable()->after('meta_title_en');
            $table->string('meta_description_en', 255)->nullable()->after('meta_description_ar');
        });

        $this->backfillSlugs('categories');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn([
                'slug',
                'description_ar',
                'description_en',
                'meta_title_ar',
                'meta_title_en',
                'meta_description_ar',
                'meta_description_en',
            ]);
        });
    }

    private function backfillSlugs(string $table): void
    {
        $rows = DB::table($table)->orderBy('id')->get(['id', 'name_en', 'slug']);

        $usedSlugs = [];
        foreach ($rows as $row) {
            if (! empty($row->slug)) {
                $usedSlugs[$row->slug] = true;
            }
        }

        foreach ($rows as $row) {
            if (! empty($row->slug)) {
                continue;
            }

            $base = substr(Str::slug((string) $row->name_en), 0, 191);
            if ($base === '') {
                continue;
            }

            $candidate = $base;
            $counter = 2;

            while (isset($usedSlugs[$candidate])) {
                $suffix = '-'.$counter;
                $candidate = substr($base, 0, 191 - strlen($suffix)).$suffix;
                $counter++;
            }

            $usedSlugs[$candidate] = true;

            DB::table($table)
                ->where('id', $row->id)
                ->update(['slug' => $candidate]);
        }
    }
};
