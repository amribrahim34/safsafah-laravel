<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_wheel_prizes', function (Blueprint $table) {
            $table->id();
            $table->string('label_ar');
            $table->string('label_en');
            // percent | fixed | none (see App\Models\GiftWheelPrize::TYPES)
            $table->string('type', 20);
            $table->decimal('value', 10, 2)->nullable();
            // Relative probability: a prize's chance is its weight divided by the sum of active weights.
            $table->unsignedInteger('weight')->default(1);
            $table->string('color', 9)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        // Default slices. Free shipping is not offered: promo codes can only take money off the
        // subtotal (OrderCalculationService), so a second 15% slice takes its place.
        $now = now();
        $defaults = [
            ['خصم 5%', '5% off', 'percent', 5, 35, '#EAF4F2'],
            ['خصم 10%', '10% off', 'percent', 10, 25, '#237971'],
            ['خصم 15%', '15% off', 'percent', 15, 15, '#FAF7F2'],
            ['خصم 15%', '15% off', 'percent', 15, 10, '#28A69E'],
            ['حظ أوفر المرة الجاية', 'Better luck next time', 'none', null, 13, '#FFFFFF'],
            ['خصم 20%', '20% off', 'percent', 20, 2, '#FF4757'],
        ];

        DB::table('gift_wheel_prizes')->insert(array_map(fn ($row, $i) => [
            'label_ar' => $row[0],
            'label_en' => $row[1],
            'type' => $row[2],
            'value' => $row[3],
            'weight' => $row[4],
            'color' => $row[5],
            'is_active' => true,
            'sort_order' => $i + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ], $defaults, array_keys($defaults)));
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_wheel_prizes');
    }
};
