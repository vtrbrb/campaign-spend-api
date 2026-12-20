<?php

namespace App\Http\Controllers;

use App\Http\Requests\CampaignReportRequest;
use App\Http\Requests\ReportRequest;
use App\Reports\ReportFilters;
use App\Reports\SpendReport;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function __construct(private readonly SpendReport $report) {}

    public function channels(ReportRequest $request): JsonResponse
    {
        $filters = $request->filters();

        return response()->json([
            'data' => $this->report->byChannel($filters),
            'meta' => [...$this->meta($filters), 'totals' => $this->report->totals($filters)],
        ]);
    }

    public function daily(ReportRequest $request): JsonResponse
    {
        $filters = $request->filters();

        return response()->json([
            'data' => $this->report->daily($filters),
            'meta' => $this->meta($filters),
        ]);
    }

    public function campaigns(CampaignReportRequest $request): JsonResponse
    {
        $filters = $request->filters();
        $page = $this->report->byCampaign($filters, $request->sort(), $request->perPage());

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                ...$this->meta($filters),
                'sort' => $request->sort(),
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * @return array<string, string|null>
     */
    private function meta(ReportFilters $filters): array
    {
        return [...$filters->toArray(), 'currency' => SpendReport::CURRENCY];
    }
}
