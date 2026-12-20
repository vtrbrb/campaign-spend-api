<?php

use App\Models\Campaign;
use App\Models\CampaignDailyStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Records one campaign's day. Amounts are in euros, as in an export.
 */
function campaignDay(Campaign $campaign, string $date, float $spend, int $conversions, float $revenue): CampaignDailyStat
{
    return CampaignDailyStat::factory()->for($campaign)->create([
        'date' => $date,
        'spend_cents' => (int) round($spend * 100),
        'conversions' => $conversions,
        'revenue_cents' => (int) round($revenue * 100),
    ]);
}
