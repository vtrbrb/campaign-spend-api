<?php

use App\Enums\Channel;
use App\Models\Campaign;

beforeEach(function () {
    $brand = Campaign::factory()->create(['channel' => Channel::Google, 'external_id' => 'g-1', 'name' => 'Brand DE']);
    $retargeting = Campaign::factory()->create(['channel' => Channel::Meta, 'external_id' => 'm-1', 'name' => 'Retargeting DE']);
    $launch = Campaign::factory()->create(['channel' => Channel::TikTok, 'external_id' => 't-1', 'name' => 'Launch DE']);

    campaignDay($brand, '2026-10-31', spend: 999.00, conversions: 9, revenue: 999.00); // before the range
    campaignDay($brand, '2026-11-01', spend: 100.00, conversions: 4, revenue: 500.00);
    campaignDay($brand, '2026-11-02', spend: 300.00, conversions: 2, revenue: 300.00);
    campaignDay($retargeting, '2026-11-01', spend: 50.00, conversions: 5, revenue: 400.00);
    campaignDay($launch, '2026-11-02', spend: 80.00, conversions: 0, revenue: 0.00);
});

it('reports spend, conversions, revenue, CPA and ROAS per channel, with totals', function () {
    $this->getJson('/api/reports/channels?from=2026-11-01&to=2026-11-02')
        ->assertOk()
        ->assertExactJson([
            'data' => [
                ['channel' => 'google', 'spend' => 400, 'conversions' => 6, 'revenue' => 800, 'cpa' => 66.67, 'roas' => 2],
                ['channel' => 'meta', 'spend' => 50, 'conversions' => 5, 'revenue' => 400, 'cpa' => 10, 'roas' => 8],
                ['channel' => 'tiktok', 'spend' => 80, 'conversions' => 0, 'revenue' => 0, 'cpa' => null, 'roas' => 0],
            ],
            'meta' => [
                'from' => '2026-11-01',
                'to' => '2026-11-02',
                'channel' => null,
                'currency' => 'EUR',
                'totals' => ['spend' => 530, 'conversions' => 11, 'revenue' => 1200, 'cpa' => 48.18, 'roas' => 2.26],
            ],
        ]);
});

it('derives CPA and ROAS from the totals instead of averaging daily ratios', function () {
    // Brand DE: ROAS 5.0 on Nov 1st and 1.0 on Nov 2nd, CPA 25.00 and 150.00.
    // Averaging the days would claim ROAS 3.0 and CPA 87.50; the spend says otherwise.
    $this->getJson('/api/reports/channels?from=2026-11-01&to=2026-11-02&channel=google')
        ->assertOk()
        ->assertJsonPath('data.0.roas', 2)
        ->assertJsonPath('data.0.cpa', 66.67);
});

it('leaves CPA and ROAS empty rather than dividing by zero', function () {
    campaignDay(Campaign::factory()->create(), '2026-12-01', spend: 0.00, conversions: 0, revenue: 0.00);

    $this->getJson('/api/reports/channels?from=2026-12-01&to=2026-12-31')
        ->assertOk()
        ->assertJsonPath('meta.totals', ['spend' => 0, 'conversions' => 0, 'revenue' => 0, 'cpa' => null, 'roas' => null]);
});

it('reports one row per day, for one channel if asked', function () {
    $this->getJson('/api/reports/daily?from=2026-11-01&to=2026-11-02')
        ->assertOk()
        ->assertJsonPath('data', [
            ['date' => '2026-11-01', 'spend' => 150, 'conversions' => 9, 'revenue' => 900, 'cpa' => 16.67, 'roas' => 6],
            ['date' => '2026-11-02', 'spend' => 380, 'conversions' => 2, 'revenue' => 300, 'cpa' => 190, 'roas' => 0.79],
        ]);

    $this->getJson('/api/reports/daily?from=2026-11-01&to=2026-11-02&channel=meta')
        ->assertOk()
        ->assertJsonPath('data', [
            ['date' => '2026-11-01', 'spend' => 50, 'conversions' => 5, 'revenue' => 400, 'cpa' => 10, 'roas' => 8],
        ]);
});

it('ranks campaigns, listing those without a CPA or ROAS last, one page at a time', function () {
    $this->getJson('/api/reports/campaigns?from=2026-11-01&to=2026-11-02&sort=-roas')
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Retargeting DE', 'Brand DE', 'Launch DE']);

    $this->getJson('/api/reports/campaigns?from=2026-11-01&to=2026-11-02&sort=cpa&per_page=2')
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Retargeting DE', 'Brand DE'])
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.last_page', 2);

    $this->getJson('/api/reports/campaigns?from=2026-11-01&to=2026-11-02&sort=cpa&per_page=2&page=2')
        ->assertOk()
        ->assertJsonPath('data.0', [
            'id' => Campaign::where('external_id', 't-1')->value('id'),
            'channel' => 'tiktok',
            'external_id' => 't-1',
            'name' => 'Launch DE',
            'spend' => 80,
            'conversions' => 0,
            'revenue' => 0,
            'cpa' => null,
            'roas' => 0,
        ]);
});

it('rejects an invalid report request', function (string $query, string $field) {
    $this->getJson("/api/reports/channels?{$query}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing start' => ['to=2026-11-30', 'from'],
    'not a date' => ['from=2026-11-31&to=2026-12-01', 'from'],
    'end before start' => ['from=2026-11-30&to=2026-11-01', 'to'],
    'unknown channel' => ['from=2026-11-01&to=2026-11-30&channel=bing', 'channel'],
]);
