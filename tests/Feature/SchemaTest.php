<?php

use App\Enums\Channel;
use App\Models\Campaign;
use App\Models\CampaignDailyStat;
use Illuminate\Database\UniqueConstraintViolationException;

it('keeps one stats row per campaign and day', function () {
    $stat = CampaignDailyStat::factory()->create(['date' => '2026-11-01']);

    expect(fn () => CampaignDailyStat::factory()->for($stat->campaign)->create(['date' => '2026-11-01']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('treats campaign ids as unique per channel only', function () {
    Campaign::factory()->create(['channel' => Channel::Google, 'external_id' => '42']);
    Campaign::factory()->create(['channel' => Channel::Meta, 'external_id' => '42']);

    expect(fn () => Campaign::factory()->create(['channel' => Channel::Google, 'external_id' => '42']))
        ->toThrow(UniqueConstraintViolationException::class);
});
