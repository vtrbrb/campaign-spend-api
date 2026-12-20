<?php

namespace Database\Factories;

use App\Models\Campaign;
use App\Models\CampaignDailyStat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CampaignDailyStat>
 */
class CampaignDailyStatFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory(),
            'date' => fake()->dateTimeBetween('-90 days')->format('Y-m-d'),
            'spend_cents' => fake()->numberBetween(1_000, 500_000),
            'conversions' => fake()->numberBetween(0, 40),
            'revenue_cents' => fake()->numberBetween(0, 2_000_000),
        ];
    }
}
