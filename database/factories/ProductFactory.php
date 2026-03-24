<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ProductFactory extends Factory
{
    private static array $categories = [
        'engine',
        'brakes',
        'suspension',
        'electrical',
        'body',
        'transmission',
        'cooling',
        'exhaust',
    ];

    public function definition(): array
    {
        return [
            'name'           => fake()->words(3, true),
            'sku'            => strtoupper(fake()->bothify('??-####-??')),
            'price'          => fake()->randomFloat(2, 5, 5000),
            'stock_quantity' => fake()->numberBetween(0, 200),
            'category'       => fake()->randomElement(self::$categories),
        ];
    }

    public function inStock(int $quantity = 10): static
    {
        return $this->state(['stock_quantity' => $quantity]);
    }

    public function outOfStock(): static
    {
        return $this->state(['stock_quantity' => 0]);
    }

    public function inCategory(string $category): static
    {
        return $this->state(['category' => $category]);
    }
}
