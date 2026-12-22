<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Optional questions and answers shown on the product page, one list per language. */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('faqs_en')->nullable();
            $table->json('faqs_ar')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['faqs_en', 'faqs_ar']);
        });
    }
};
