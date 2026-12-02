<?php

namespace Database\Factories;

use App\Models\BillMember;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bill_member_id' => BillMember::factory(),
            'amount' => fake()->randomElement([25000, 50000, 75000, 100000]),
            'proof_path' => 'payment-proofs/'.Str::uuid().'.jpg',
            'status' => 'pending',
            'reviewed_by' => null,
            'reviewed_at' => null,
            'rejection_reason' => null,
        ];
    }

    /**
     * Indicate that the payment submission is pending review.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending',
            'reviewed_by' => null,
            'reviewed_at' => null,
            'rejection_reason' => null,
        ]);
    }

    /**
     * Indicate that the payment submission has been verified.
     */
    public function verified(?User $reviewer = null, ?CarbonInterface $reviewedAt = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'verified',
            'reviewed_by' => $reviewer?->id ?? User::factory()->admin(),
            'reviewed_at' => $reviewedAt ?? now(),
            'rejection_reason' => null,
        ]);
    }

    /**
     * Indicate that the payment submission has been rejected.
     */
    public function rejected(
        string $reason = 'Bukti pembayaran tidak jelas atau tidak sesuai.',
        ?User $reviewer = null,
        ?CarbonInterface $reviewedAt = null
    ): static {
        return $this->state(fn (array $attributes) => [
            'status' => 'rejected',
            'reviewed_by' => $reviewer?->id ?? User::factory()->admin(),
            'reviewed_at' => $reviewedAt ?? now(),
            'rejection_reason' => $reason,
        ]);
    }
}
