<?php

namespace App\Models;

use Database\Factories\CampaignDailyStatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One campaign's spend, conversions and revenue on one day.
 *
 * The primary key is (campaign_id, date), which Eloquent can't address as one
 * key: the import writes these rows with upsert() and the reports read them
 * with aggregate queries.
 */
#[Fillable(['campaign_id', 'date', 'spend_cents', 'conversions', 'revenue_cents'])]
#[Table(key: false)]
class CampaignDailyStat extends Model
{
    /** @use HasFactory<CampaignDailyStatFactory> */
    use HasFactory;

    /**
     * `date` is deliberately not cast: a date cast would save "2026-11-01 00:00:00",
     * which SQLite compares as text, so a range ending on 2026-11-01 would miss it.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'spend_cents' => 'integer',
            'conversions' => 'integer',
            'revenue_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
