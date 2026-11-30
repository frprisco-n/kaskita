<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->member(),
            'member_number' => 'MBR-'.fake()->unique()->numerify('######'),
            'membership_status' => 'active',
            'joined_at' => fake()->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
            'left_at' => null,
        ];
    }

    /**
     * Indicate that the member's membership is inactive.
     */
    public function inactive(?string $leftAt = null): static
    {
        return $this->state(fn (array $attributes) => [
            'membership_status' => 'inactive',
            'left_at' => $leftAt ?? now()->toDateString(),
        ]);
    }
}
