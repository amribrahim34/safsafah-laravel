<?php

namespace Database\Factories;

use App\Models\Collaborator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CollaboratorPayout>
 */
class CollaboratorPayoutFactory extends Factory
{
    public function definition(): array
    {
        return [
            'collaborator_id' => Collaborator::factory(),
            'amount'        => fake()->randomFloat(2, 100, 2000),
            'paid_at'       => now(),
        ];
    }
}
