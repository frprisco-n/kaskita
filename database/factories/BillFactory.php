<?php

namespace Database\Factories;

use App\Models\Bill;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bill>
 */
class BillFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by' => User::factory()->admin(),
            'title' => 'Iuran '.fake()->monthName().' '.fake()->numberBetween(2025, 2027),
            'description' => fake()->optional()->sentence(),
            'amount' => fake()->randomElement([25000, 50000, 75000, 100000]),
            'due_date' => now()->addDays(fake()->numberBetween(0, 30))->toDateString(),
            'status' => 'draft',
            'published_at' => null,
            'cancelled_at' => null,
        ];
    }

    /**
     * Indicate that the bill is published.
     */
    public function published(?CarbonInterface $publishedAt = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'published',
            'published_at' => $publishedAt ?? now(),
            'cancelled_at' => null,
        ]);
    }

    /**
     * Indicate that the bill is cancelled.
     */
    public function cancelled(?CarbonInterface $cancelledAt = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'cancelled',
            'cancelled_at' => $cancelledAt ?? now(),
        ]);
    }
}
