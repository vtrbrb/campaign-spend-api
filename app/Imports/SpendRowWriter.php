<?php

namespace App\Imports;

use App\Models\Campaign;
use App\Models\CampaignDailyStat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Writes parsed rows with three statements per chunk, however many rows it
 * holds: upsert the campaigns, look up their ids, upsert the daily stats.
 *
 * Upserts make the import idempotent: a campaign's day that already exists
 * is overwritten, so importing a file again, or an export with restated
 * numbers, never duplicates anything.
 */
class SpendRowWriter
{
    /**
     * @param  list<SpendRow>  $rows
     */
    public function write(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $campaignIds = $this->upsertCampaigns($rows);

        $stats = [];
        foreach ($rows as $row) {
            $campaignId = $campaignIds[$row->campaignKey()];

            // If a file repeats a campaign's day, the later row wins.
            $stats["{$campaignId}|{$row->date}"] = [
                'campaign_id' => $campaignId,
                'date' => $row->date,
                'spend_cents' => $row->spendCents,
                'conversions' => $row->conversions,
                'revenue_cents' => $row->revenueCents,
            ];
        }

        CampaignDailyStat::upsert(
            $this->inKeyOrder($stats),
            uniqueBy: ['campaign_id', 'date'],
            update: ['spend_cents', 'conversions', 'revenue_cents'],
        );
    }

    /**
     * @param  list<SpendRow>  $rows
     * @return array<string, int> campaign ids, keyed by SpendRow::campaignKey()
     */
    private function upsertCampaigns(array $rows): array
    {
        $campaigns = [];
        foreach ($rows as $row) {
            $campaigns[$row->campaignKey()] = [
                'channel' => $row->channel->value,
                'external_id' => $row->campaignId,
                'name' => $row->campaignName,
            ];
        }

        Campaign::upsert($this->inKeyOrder($campaigns), uniqueBy: ['channel', 'external_id'], update: ['name']);

        return Campaign::query()
            ->where(function (Builder $query) use ($campaigns) {
                foreach (collect($campaigns)->groupBy('channel') as $channel => $group) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('channel', $channel)
                        ->whereIn('external_id', $group->pluck('external_id')));
                }
            })
            ->get(['id', 'channel', 'external_id'])
            ->mapWithKeys(fn (Campaign $campaign) => [
                "{$campaign->channel->value}|{$campaign->external_id}" => $campaign->id,
            ])
            ->all();
    }

    /**
     * Rows sorted by their unique key. Workers importing chunks in parallel then
     * lock the rows they share in the same order, which avoids deadlocks.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function inKeyOrder(array $rows): array
    {
        ksort($rows);

        return array_values($rows);
    }
}
