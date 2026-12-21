<?php

namespace App\Imports;

use App\Enums\Channel;
use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Turns one CSV record into a SpendRow, or says why it can't.
 *
 * Plain checks instead of Laravel's validator: this runs once per row, which
 * for a large export means millions of times.
 */
final class SpendRowParser
{
    /**
     * The columns an export must have. Their order doesn't matter and extra
     * columns are ignored.
     */
    public const COLUMNS = ['date', 'channel', 'campaign_id', 'campaign_name', 'spend', 'conversions', 'revenue'];

    /**
     * @param  list<string>  $header
     * @return list<string>
     */
    public static function missingColumns(array $header): array
    {
        return array_values(array_diff(self::COLUMNS, $header));
    }

    /**
     * @param  list<string>  $header  column names, as CsvFile::header() returns them
     * @param  list<string|null>  $fields  one record's values, in header order
     *
     * @throws InvalidRow
     */
    public function parse(array $header, array $fields): SpendRow
    {
        if (count($fields) !== count($header)) {
            throw new InvalidRow(sprintf('expected %d values, found %d', count($header), count($fields)));
        }

        $values = array_combine($header, $fields);
        $value = fn (string $column): string => trim((string) ($values[$column] ?? ''));

        return new SpendRow(
            date: $this->date($value('date')),
            channel: $this->channel($value('channel')),
            campaignId: $this->text('campaign_id', $value('campaign_id'), maxLength: 64),
            campaignName: $this->text('campaign_name', $value('campaign_name'), maxLength: 255),
            spendCents: $this->cents('spend', $value('spend')),
            conversions: $this->wholeNumber('conversions', $value('conversions')),
            revenueCents: $this->cents('revenue', $value('revenue')),
        );
    }

    private function date(string $value): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        // The round trip rejects dates PHP would roll over, like 2026-02-30.
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidRow("date {$this->quote($value)} is not a valid YYYY-MM-DD date");
        }

        return $value;
    }

    private function channel(string $value): Channel
    {
        return Channel::tryFrom(strtolower($value)) ?? throw new InvalidRow(sprintf(
            'channel %s is not one of %s',
            $this->quote($value),
            implode(', ', array_column(Channel::cases(), 'value')),
        ));
    }

    private function text(string $column, string $value, int $maxLength): string
    {
        if ($value === '') {
            throw new InvalidRow("{$column} is empty");
        }

        if (mb_strlen($value) > $maxLength) {
            throw new InvalidRow("{$column} is longer than {$maxLength} characters");
        }

        return $value;
    }

    /**
     * "1234.5" becomes 123450. The string is split rather than multiplied as a
     * float, so no rounding error can creep in.
     */
    private function cents(string $column, string $value): int
    {
        if (! preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $value, $matches)) {
            throw new InvalidRow("{$column} {$this->quote($value)} is not an amount like 1234.56");
        }

        return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    private function wholeNumber(string $column, string $value): int
    {
        if (! preg_match('/^\d{1,9}$/', $value)) {
            throw new InvalidRow("{$column} {$this->quote($value)} is not a whole number");
        }

        return (int) $value;
    }

    private function quote(string $value): string
    {
        return '"'.Str::limit($value, 40).'"';
    }
}
