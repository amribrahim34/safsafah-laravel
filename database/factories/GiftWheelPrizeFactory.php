<?php

namespace Database\Factories;

use App\Models\GiftWheelPrize;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GiftWheelPrize>
 */
class GiftWheelPrizeFactory extends Factory
{
    public function definition(): array
    {
        $value = fake()->randomElement([5, 10, 15, 20]);

        return [
            'label_ar' => "خصم {$value}%",
            'label_en' => "{$value}% off",
            'type' => GiftWheelPrize::TYPE_PERCENT,
            'value' => $value,
            'weight' => 10,
            'color' => '#237971',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function none(): static
    {
        return $this->state(fn () => [
            'label_ar' => 'حظ أوفر المرة الجاية',
            'label_en' => 'Better luck next time',
            'type' => GiftWheelPrize::TYPE_NONE,
            'value' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
