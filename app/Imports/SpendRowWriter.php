<?php

namespace App\Imports;

use App\Models\Campaign;
use App\Models\CampaignDailyStat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Writes parsed rows in a handful of statements per chunk, however many rows
 * it holds.
 *
 * Built for several workers importing chunks of one file at the same time:
 * campaigns already in the database are only read, never written, and the
 * daily stats are upserted on their primary key in key order.
 */
class SpendRowWriter
{
    /**
     * The ids of the rows' campaigns. Creates the missing ones, renames the
     * ones whose name changed.
     *
     * Call it outside a transaction. Every statement then sees the campaigns
     * other workers have just committed, and existing campaigns, which after
     * a file's first day are all of them, stay unlocked. Two workers creating
     * the same new campaign at the same moment can still deadlock; the loser
     * retries and finds the campaign.
     *
     * @param  list<SpendRow>  $rows
     * @return array<string, int> campaign ids, keyed by SpendRow::campaignKey()
     */
    public function campaignIds(array $rows): array
    {
        $wanted = [];
        foreach ($rows as $row) {
            $wanted[$row->campaignKey()] = $row;
        }

        if ($wanted === []) {
            return [];
        }

        return retry(3, function () use ($wanted) {
            $campaigns = $this->find($wanted);

            if ($missing = array_diff_key($wanted, $campaigns)) {
                ksort($missing);
                Campaign::insertOrIgnore(array_values(array_map(fn (SpendRow $row) => [
                    'channel' => $row->channel->value,
                    'external_id' => $row->campaignId,
                    'name' => $row->campaignName,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], $missing)));

                $campaigns += $this->find($missing);
            }

            foreach ($wanted as $key => $row) {
                if ($campaigns[$key]->name !== $row->campaignName) {
                    $campaigns[$key]->update(['name' => $row->campaignName]);
                }
            }

            return array_map(fn (Campaign $campaign) => $campaign->id, $campaigns);
        }, sleepMilliseconds: 50, when: fn (Throwable $e) => $e instanceof QueryException && $e->getCode() === '40001');
    }

    /**
     * Upserts the rows' daily stats. Importing a day again overwrites it, so
     * re-running a file, or importing restated numbers, never duplicates.
     *
     * @param  list<SpendRow>  $rows
     * @param  array<string, int>  $campaignIds  from campaignIds()
     */
    public function writeStats(array $rows, array $campaignIds): void
    {
        if ($rows === []) {
            return;
        }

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

        // In primary key order, so parallel workers lock shared rows in the same order.
        usort($stats, fn (array $a, array $b) => [$a['campaign_id'], $a['date']] <=> [$b['campaign_id'], $b['date']]);

        CampaignDailyStat::upsert($stats, uniqueBy: ['campaign_id', 'date'], update: ['spend_cents', 'conversions', 'revenue_cents']);
    }

    /**
     * @param  array<string, SpendRow>  $rows  keyed by SpendRow::campaignKey()
     * @return array<string, Campaign> keyed the same way
     */
    private function find(array $rows): array
    {
        return Campaign::query()
            ->where(function (Builder $query) use ($rows) {
                foreach (collect($rows)->groupBy(fn (SpendRow $row) => $row->channel->value) as $channel => $group) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('channel', $channel)
                        ->whereIn('external_id', $group->map(fn (SpendRow $row) => $row->campaignId)));
                }
            })
            ->get(['id', 'channel', 'external_id', 'name'])
            ->keyBy(fn (Campaign $campaign) => "{$campaign->channel->value}|{$campaign->external_id}")
            ->all();
    }
}
