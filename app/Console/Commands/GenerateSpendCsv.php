<?php

namespace App\Console\Commands;

use App\Enums\Channel;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('spend:generate
    {file : Where to write the CSV}
    {--days=365 : Days of data, ending yesterday}
    {--campaigns=3000 : Campaigns per day; rows = days x campaigns}
    {--seed=42 : The same seed writes the same file}')]
#[Description('Write a fake ad-spend export, for demos and load tests.')]
class GenerateSpendCsv extends Command
{
    private const COUNTRIES = ['DE', 'AT', 'CH', 'NL', 'BE', 'PL', 'CZ', 'FR'];

    private const THEMES = ['Brand', 'Sneakers', 'Denim', 'Outerwear', 'Sale', 'Accessories', 'Sportswear'];

    private const TACTICS = ['Prospecting', 'Retargeting', 'Search'];

    public function handle(): int
    {
        mt_srand((int) $this->option('seed'));

        $days = max(1, (int) $this->option('days'));
        $campaigns = array_map(fn (int $i) => $this->campaign($i), range(1, max(1, (int) $this->option('campaigns'))));

        $handle = fopen((string) $this->argument('file'), 'wb')
            ?: throw new RuntimeException('Cannot write '.$this->argument('file'));
        fputcsv($handle, ['date', 'channel', 'campaign_id', 'campaign_name', 'spend', 'conversions', 'revenue'], escape: '');

        $first = now()->subDays($days)->startOfDay();
        $progress = $this->output->createProgressBar($days);

        for ($day = 0; $day < $days; $day++) {
            $date = $first->copy()->addDays($day);

            foreach ($campaigns as $campaign) {
                fputcsv($handle, $this->row($campaign, $date->toDateString(), $this->seasonality($date)), escape: '');
            }

            $progress->advance();
        }

        fclose($handle);
        $progress->finish();
        $this->newLine();
        $this->info(sprintf('Wrote %s rows to %s.', number_format($days * count($campaigns)), $this->argument('file')));

        return self::SUCCESS;
    }

    /**
     * A campaign with its own daily budget, cost per conversion and basket size.
     *
     * @return array{channel: Channel, id: string, name: string, budget: float, cpa: float, basket: float}
     */
    private function campaign(int $number): array
    {
        $channel = [Channel::Google, Channel::Google, Channel::Meta, Channel::Meta, Channel::TikTok][mt_rand(0, 4)];

        return [
            'channel' => $channel,
            'id' => match ($channel) {
                Channel::Google => (string) (21_000_000_000 + $number),
                Channel::Meta => (string) (120_200_000_000_000 + $number),
                Channel::TikTok => (string) (1_800_000_000_000 + $number),
            },
            'name' => sprintf(
                '%s | %s | %s',
                self::COUNTRIES[mt_rand(0, count(self::COUNTRIES) - 1)],
                self::THEMES[mt_rand(0, count(self::THEMES) - 1)],
                self::TACTICS[mt_rand(0, count(self::TACTICS) - 1)],
            ),
            'budget' => mt_rand(2_000, 80_000) / 100,
            'cpa' => mt_rand(1_200, 6_000) / 100,
            'basket' => mt_rand(6_000, 14_000) / 100,
        ];
    }

    /**
     * @param  array{channel: Channel, id: string, name: string, budget: float, cpa: float, basket: float}  $campaign
     * @return list<string|int>
     */
    private function row(array $campaign, string $date, float $seasonality): array
    {
        $spend = $campaign['budget'] * $seasonality * $this->noise(0.7, 1.3);
        $conversions = (int) round($spend / $campaign['cpa'] * $this->noise(0.5, 1.5));

        return [
            $date,
            $campaign['channel']->value,
            $campaign['id'],
            $campaign['name'],
            number_format($spend, 2, '.', ''),
            $conversions,
            number_format($conversions * $campaign['basket'] * $this->noise(0.8, 1.2), 2, '.', ''),
        ];
    }

    /**
     * Busier weekends, and the Black Friday week at roughly three times the usual budget.
     */
    private function seasonality(CarbonInterface $date): float
    {
        $weekend = $date->isWeekend() ? 1.25 : 1.0;
        $blackFriday = $date->month === 11 && $date->day >= 22 && $date->day <= 30 ? 3.0 : 1.0;

        return $weekend * $blackFriday;
    }

    private function noise(float $min, float $max): float
    {
        return $min + mt_rand() / mt_getrandmax() * ($max - $min);
    }
}
