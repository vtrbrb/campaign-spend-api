<?php

namespace App\Imports;

use App\Enums\Channel;

/**
 * One valid row of the spend export: a campaign's results on one day.
 */
final readonly class SpendRow
{
    public function __construct(
        /** Y-m-d */
        public string $date,
        public Channel $channel,
        /** The platform's campaign id. */
        public string $campaignId,
        public string $campaignName,
        public int $spendCents,
        public int $conversions,
        public int $revenueCents,
    ) {}

    /**
     * Identifies the campaign across rows. Campaign ids are only unique per channel.
     */
    public function campaignKey(): string
    {
        return $this->channel->value.'|'.$this->campaignId;
    }
}
