<?php

namespace Database\Factories;

use App\Enums\ClientKind;
use App\Enums\RedemptionStatus;
use App\Enums\RewardKind;
use App\Models\Client;
use App\Models\RewardRedemption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RewardRedemption>
 */
class RewardRedemptionFactory extends Factory
{
    /**
     * A pending request for a walk-in client's points.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => fn () => Client::query()->forceCreate([
                'kind' => ClientKind::Direct,
                'user_id' => null,
                'full_name' => fake()->name(),
            ])->id,
            'reward' => fake()->randomElement(RewardKind::cases()),
            'points' => 1000,
            'status' => RedemptionStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => RedemptionStatus::Approved, 'decided_at' => now()]);
    }

    public function declined(): static
    {
        return $this->state(fn () => ['status' => RedemptionStatus::Declined, 'decided_at' => now()]);
    }
}
