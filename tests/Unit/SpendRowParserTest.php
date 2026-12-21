<?php

use App\Enums\Channel;
use App\Imports\InvalidRow;
use App\Imports\SpendRow;
use App\Imports\SpendRowParser;

/**
 * Parses a valid export row, with some values replaced.
 *
 * @param  array<string, string>  $overrides
 */
function parseSpendRow(array $overrides = []): SpendRow
{
    $values = array_merge([
        'date' => '2026-11-03',
        'channel' => 'meta',
        'campaign_id' => '120210',
        'campaign_name' => 'DE | Winter Sale | Prospecting',
        'spend' => '1250.40',
        'conversions' => '31',
        'revenue' => '4890.10',
    ], $overrides);

    return (new SpendRowParser)->parse(array_keys($values), array_values($values));
}

it('parses a row, keeping money in cents', function () {
    $row = parseSpendRow(['channel' => ' TikTok ', 'spend' => '0.5']);

    expect($row)
        ->date->toBe('2026-11-03')
        ->channel->toBe(Channel::TikTok)
        ->campaignId->toBe('120210')
        ->spendCents->toBe(50)
        ->conversions->toBe(31)
        ->revenueCents->toBe(489010);
});

it('rejects a row with an invalid value and says why', function (array $values, string $reason) {
    expect(fn () => parseSpendRow($values))->toThrow(InvalidRow::class, $reason);
})->with([
    'impossible date' => [['date' => '2026-02-30'], 'date "2026-02-30" is not a valid YYYY-MM-DD date'],
    'unknown channel' => [['channel' => 'bing'], 'channel "bing" is not one of google, meta, tiktok'],
    'missing campaign id' => [['campaign_id' => ' '], 'campaign_id is empty'],
    'decimal comma' => [['spend' => '12,50'], 'spend "12,50" is not an amount like 1234.56'],
    'negative revenue' => [['revenue' => '-3.00'], 'revenue "-3.00" is not an amount like 1234.56'],
    'fractional conversions' => [['conversions' => '2.5'], 'conversions "2.5" is not a whole number'],
]);

it('rejects a row whose values do not line up with the header', function () {
    expect(fn () => (new SpendRowParser)->parse(['date', 'channel'], ['2026-11-03']))
        ->toThrow(InvalidRow::class, 'expected 2 values, found 1');
});
