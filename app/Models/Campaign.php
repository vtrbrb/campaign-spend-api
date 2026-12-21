<?php

namespace App\Models;

use App\Enums\Channel;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An ad campaign on one channel, identified by the platform's own campaign id.
 */
#[Fillable(['channel', 'external_id', 'name'])]
class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
        ];
    }

    /**
     * @return HasMany<CampaignDailyStat, $this>
     */
    public function dailyStats(): HasMany
    {
        return $this->hasMany(CampaignDailyStat::class);
    }
}
