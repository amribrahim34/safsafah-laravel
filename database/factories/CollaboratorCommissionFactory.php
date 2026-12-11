<?php

namespace Database\Factories;

use App\Models\Collaborator;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CollaboratorCommission>
 */
class CollaboratorCommissionFactory extends Factory
{
    public function definition(): array
    {
        $base = fake()->randomFloat(2, 200, 3000);

        return [
            'collaborator_id'   => Collaborator::factory(),
            'order_id'        => Order::factory(),
            'commission_base' => $base,
            'commission_rate' => 10,
            'amount'          => round($base * 0.10, 2),
        ];
    }
}
