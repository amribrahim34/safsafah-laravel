<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blogs', function (Blueprint $table) {
            $table->string('seo_title')->nullable()->after('slug');
            $table->string('meta_description', 160)->nullable()->after('seo_title');
            $table->string('author_name')->default('Amr Ibrahim')->after('meta_description');
            $table->string('status', 32)->default('draft')->index()->after('author_name');
            $table->string('og_image', 500)->nullable()->after('featured_image');
            $table->dateTime('published_at')->nullable()->change();
            $table->index('published_at');
        });

        DB::table('blogs')
            ->whereNotNull('published_at')
            ->update(['status' => 'published']);

        DB::table('blogs')
            ->whereNull('author_name')
            ->orWhere('author_name', '')
            ->update(['author_name' => 'Amr Ibrahim']);
    }

    public function down(): void
    {
        Schema::table('blogs', function (Blueprint $table) {
            $table->dropIndex(['published_at']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'seo_title',
                'meta_description',
                'author_name',
                'status',
                'og_image',
            ]);
        });
    }
};
