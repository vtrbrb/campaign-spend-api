<?php

namespace App\Http\Resources;

use App\Models\Import;
use App\Models\ImportRowError;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Import
 */
class ImportResource extends JsonResource
{
    /**
     * How many rejected rows the status lists; rows.rejected has the total.
     */
    public const REJECTED_ROWS_LISTED = 20;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'file' => $this->original_name,
            'status' => $this->status,
            'rows' => [
                'total' => $this->rows_total,
                'imported' => $this->rows_imported,
                'rejected' => $this->rows_rejected,
            ],
            'rejected_rows' => $this->whenLoaded('rowErrors', fn () => $this->rowErrors->map(
                fn (ImportRowError $error) => ['row' => $error->row, 'message' => $error->message],
            )),
            'failure_reason' => $this->failure_reason,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'links' => [
                'self' => route('imports.show', $this->id),
            ],
        ];
    }
}
