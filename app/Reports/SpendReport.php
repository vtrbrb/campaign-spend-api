<?php

namespace App\Reports;

use App\Enums\Channel;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Spend, conversions, revenue, CPA and ROAS from the daily campaign stats.
 *
 * The database does all the arithmetic: SUM() for the totals, and CPA and ROAS
 * as ratios of those sums. They are never averaged per day or per campaign,
 * which would weigh a €5 day as much as a €5,000 one.
 */
class SpendReport
{
    /**
     * The currency of every amount (see the README's assumptions).
     */
    public const CURRENCY = 'EUR';

    /**
     * What the campaign report can be sorted by, and the result column behind it.
     */
    public const SORTABLE = [
        'spend' => 'spend_cents',
        'conversions' => 'conversions',
        'revenue' => 'revenue_cents',
        'cpa' => 'cpa',
        'roas' => 'roas',
    ];

    /**
     * The metric columns, money in cents. NULLIF turns a zero divisor into
     * NULL, so CPA without conversions and ROAS without spend come out as
     * NULL instead of an error. The * 1.0 keeps SQLite from dividing integers.
     */
    private const METRICS = <<<'SQL'
        SUM(s.spend_cents) AS spend_cents,
        SUM(s.conversions) AS conversions,
        SUM(s.revenue_cents) AS revenue_cents,
        ROUND(SUM(s.spend_cents) / 100.0 / NULLIF(SUM(s.conversions), 0), 2) AS cpa,
        ROUND(SUM(s.revenue_cents) * 1.0 / NULLIF(SUM(s.spend_cents), 0), 2) AS roas
        SQL;

    /**
     * @return array<int, array<string, mixed>> a row per channel with data, by channel name
     */
    public function byChannel(ReportFilters $filters): array
    {
        return $this->query($filters)
            ->addSelect('c.channel')
            ->groupBy('c.channel')
            ->orderBy('c.channel')
            ->get()
            ->map(fn (object $row) => self::present($row))
            ->all();
    }

    /**
     * @return array<string, mixed> the metrics over the whole selection
     */
    public function totals(ReportFilters $filters): array
    {
        return self::present($this->query($filters)->sole());
    }

    /**
     * @return array<int, array<string, mixed>> a row per day with data, oldest first
     */
    public function daily(ReportFilters $filters): array
    {
        return $this->query($filters)
            ->addSelect('s.date')
            ->groupBy('s.date')
            ->orderBy('s.date')
            ->get()
            ->map(fn (object $row) => self::present($row))
            ->all();
    }

    /**
     * @param  string  $sort  a key of SORTABLE, with a "-" prefix for descending
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function byCampaign(ReportFilters $filters, string $sort, int $perPage): LengthAwarePaginator
    {
        $column = self::SORTABLE[ltrim($sort, '-')];

        return $this->query($filters)
            ->addSelect('c.id', 'c.channel', 'c.external_id', 'c.name')
            ->groupBy('c.id', 'c.channel', 'c.external_id', 'c.name')
            // A campaign without a CPA or ROAS goes last, whichever the direction.
            ->when(in_array($column, ['cpa', 'roas'], true), fn (Builder $query) => $query->orderByRaw("{$column} IS NULL"))
            ->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy('c.id')
            ->paginate($perPage)
            ->through(fn (object $row) => self::present($row));
    }

    private function query(ReportFilters $filters): Builder
    {
        return DB::table('campaign_daily_stats as s')
            ->join('campaigns as c', 'c.id', '=', 's.campaign_id')
            ->whereBetween('s.date', [$filters->from, $filters->to])
            ->when($filters->channel, fn (Builder $query, Channel $channel) => $query->where('c.channel', $channel->value))
            ->selectRaw(self::METRICS);
    }

    /**
     * A result row as the API shows it: euros instead of cents, and numbers
     * where a driver returns sums and decimals as strings (MySQL does).
     *
     * @return array<string, mixed>
     */
    private static function present(object $row): array
    {
        $values = (array) $row;
        $metrics = ['spend_cents', 'conversions', 'revenue_cents', 'cpa', 'roas'];

        return [
            ...array_diff_key($values, array_flip($metrics)),
            'spend' => round((int) $values['spend_cents'] / 100, 2),
            'conversions' => (int) $values['conversions'],
            'revenue' => round((int) $values['revenue_cents'] / 100, 2),
            'cpa' => $values['cpa'] === null ? null : (float) $values['cpa'],
            'roas' => $values['roas'] === null ? null : (float) $values['roas'],
        ];
    }
}
