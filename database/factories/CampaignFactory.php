<?php

namespace Database\Factories;

use App\Enums\Channel;
use App\Models\Campaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel' => fake()->randomElement(Channel::cases()),
            'external_id' => (string) fake()->unique()->numberBetween(100_000_000, 999_999_999),
            'name' => sprintf(
                '%s | %s | %s',
                fake()->randomElement(['DE', 'AT', 'CH', 'NL', 'PL']),
                ucfirst(fake()->word()),
                fake()->randomElement(['Prospecting', 'Retargeting', 'Brand']),
            ),
        ];
    }
}
