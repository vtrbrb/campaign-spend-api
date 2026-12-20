<?php

namespace App\Reports;

use App\Enums\Channel;

/**
 * What a report covers: an inclusive date range and, optionally, one channel.
 */
final readonly class ReportFilters
{
    public function __construct(
        /** Y-m-d, inclusive */
        public string $from,
        /** Y-m-d, inclusive */
        public string $to,
        public ?Channel $channel = null,
    ) {}

    /**
     * @return array{from: string, to: string, channel: string|null}
     */
    public function toArray(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'channel' => $this->channel?->value,
        ];
    }
}
