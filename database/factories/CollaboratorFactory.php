<?php

namespace Database\Factories;

use App\Enums\CollaboratorStatusEnum;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Collaborator>
 */
class CollaboratorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id'         => User::factory(),
            'status'          => CollaboratorStatusEnum::ACTIVE->value,
            'commission_rate' => 10,
            'approved_at'     => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status'      => CollaboratorStatusEnum::PENDING->value,
            'approved_at' => null,
        ]);
    }
}
