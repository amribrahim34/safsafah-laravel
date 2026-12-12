<?php

namespace Database\Factories;

use App\Models\GiftWheelPrize;
use App\Models\GiftWheelSpin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GiftWheelSpin>
 */
class GiftWheelSpinFactory extends Factory
{
    public function definition(): array
    {
        $prize = GiftWheelPrize::factory()->create();

        return [
            'email' => fake()->unique()->userName().'@gmail.com',
            'gift_wheel_prize_id' => $prize->id,
            'prize_label_ar' => $prize->label_ar,
            'prize_label_en' => $prize->label_en,
            'prize_type' => $prize->type,
            'prize_value' => $prize->value,
            'ip' => fake()->ipv4(),
        ];
    }
}
