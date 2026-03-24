<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id'  => Customer::factory(),
            'status'       => OrderStatus::New,
            'total_amount' => fake()->randomFloat(2, 10, 10000),
            'confirmed_at' => null,
            'shipped_at'   => null,
        ];
    }

    public function confirmed(): static
    {
        return $this->state([
            'status'       => OrderStatus::Confirmed,
            'confirmed_at' => now(),
        ]);
    }

    public function processing(): static
    {
        return $this->state([
            'status'       => OrderStatus::Processing,
            'confirmed_at' => now()->subHours(1),
        ]);
    }

    public function shipped(): static
    {
        return $this->state([
            'status'       => OrderStatus::Shipped,
            'confirmed_at' => now()->subDays(2),
            'shipped_at'   => now(),
        ]);
    }

    public function completed(): static
    {
        return $this->state([
            'status'       => OrderStatus::Completed,
            'confirmed_at' => now()->subDays(3),
            'shipped_at'   => now()->subDays(1),
        ]);
    }
}
