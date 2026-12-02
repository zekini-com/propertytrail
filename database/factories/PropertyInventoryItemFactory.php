<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PropertyInventoryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PropertyInventoryItem> */
final class PropertyInventoryItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'label' => fake()->words(2, true),
            'expected_quantity' => 1,
            'sort_order' => 0,
        ];
    }
}
