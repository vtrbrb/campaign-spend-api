<?php

namespace App\Http\Requests;

use App\Reports\SpendReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class CampaignReportRequest extends ReportRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $sortable = array_keys(SpendReport::SORTABLE);

        return [
            ...parent::rules(),
            'sort' => ['nullable', Rule::in([...$sortable, ...array_map(fn (string $key) => "-{$key}", $sortable)])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    /**
     * A SpendReport::SORTABLE key, "-" first for descending. Biggest spenders first by default.
     */
    public function sort(): string
    {
        return $this->string('sort', '-spend')->value();
    }

    public function perPage(): int
    {
        return $this->integer('per_page', 25);
    }
}
