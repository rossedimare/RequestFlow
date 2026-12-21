<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexBudgetRequest;
use App\Models\ServiceRequest;
use App\Support\ServiceRequestOrdering;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BudgetController extends Controller
{
    /**
     * Show the budget dashboard.
     */
    public function index(IndexBudgetRequest $request): Response
    {
        $query = $this->budgetQuery($request);

        [
            'column' => $sort,
            'direction' => $direction,
        ] = $this->budgetSort($request);

        return Inertia::render('budgets/index', [
            ...$this->budgetSummary($query),

            'serviceRequests' => ServiceRequestOrdering::apply(
                clone $query,
                $sort,
                $direction
            )
                ->paginate(15)
                ->withQueryString(),

            'filters' => $request->safe()->except(['sort', 'direction']),

            'sort' => [
                'column' => $sort,
                'direction' => $direction,
            ],
        ]);
    }

    /**
     * Export all filtered and ordered budgets as a CSV file.
     */
    public function exportCsv(
        IndexBudgetRequest $request
    ): StreamedResponse {
        $query = $this->budgetQuery($request);

        [
            'column' => $sort,
            'direction' => $direction,
        ] = $this->budgetSort($request);

        $query = ServiceRequestOrdering::apply(
            $query,
            $sort,
            $direction
        );

        $filename = 'budgets-'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(
            function () use ($query): void {
                $handle = fopen('php://output', 'w');

                if ($handle === false) {
                    throw new RuntimeException(
                        'Unable to open the CSV output stream.'
                    );
                }

                try {
                    // UTF-8 BOM for spreadsheet compatibility.
                    fwrite($handle, "\xEF\xBB\xBF");

                    fputcsv($handle, [
                        'Title',
                        'Status',
                        'Priority',
                        'Original Budget (USD)',
                        'Created',
                    ], ';', '"', '', "\r\n");

                    foreach ($query->cursor() as $serviceRequest) {
                        fputcsv($handle, [
                            $this->sanitizeCsvCell($serviceRequest->title),
                            ucfirst(str_replace(
                                '_',
                                ' ',
                                $serviceRequest->status->value
                            )),
                            ucfirst($serviceRequest->priority->value),
                            $serviceRequest->amount_usd,
                            $serviceRequest->created_at?->format('Y-m-d') ?? '',
                        ], ';', '"', '', "\r\n");
                    }
                } finally {
                    fclose($handle);
                }
            },
            $filename,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    /**
     * Show the complete filtered and ordered budget report.
     */
    public function report(IndexBudgetRequest $request): Response|JsonResponse
    {
        $query = $this->budgetQuery($request);

        [
            'column' => $sort,
            'direction' => $direction,
        ] = $this->budgetSort($request);

        $data = [
            ...$this->budgetSummary($query),

            'serviceRequests' => ServiceRequestOrdering::apply(
                clone $query,
                $sort,
                $direction
            )
                ->get(),

            'filters' => $request->safe()->except(['sort', 'direction']),

            'sort' => [
                'column' => $sort,
                'direction' => $direction,
            ],

            'generatedAt' => now()->toIso8601String(),
        ];

        if ($request->wantsJson()) {
            return response()->json($data)
                ->header('Cache-Control', 'private, no-store');
        }

        return Inertia::render('budgets/report', $data);
    }

    /**
     * Build the budget query with the validated filters.
     *
     * @return Builder<ServiceRequest>
     */
    private function budgetQuery(IndexBudgetRequest $request): Builder
    {
        /**
         * @var array{
         *     search?: string|null,
         *     status?: string|null,
         *     priority?: string|null,
         *     date_from?: string|null,
         *     date_to?: string|null,
         *     min_amount?: numeric-string|int|float|null,
         *     max_amount?: numeric-string|int|float|null
         * } $filters
         */
        $filters = $request->validated();

        $query = ServiceRequest::query()
            ->budgeted()
            ->search($filters['search'] ?? null);

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        if (isset($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        if (isset($filters['min_amount'])) {
            $query->where('amount_usd', '>=', $filters['min_amount']);
        }

        if (isset($filters['max_amount'])) {
            $query->where('amount_usd', '<=', $filters['max_amount']);
        }

        return $query;
    }

    /**
     * Group the filtered budgets by the given column.
     *
     * @param  Builder<ServiceRequest>  $query
     * @param  'status'|'priority'  $column
     * @return list<array{value: string, total: string}>
     */
    private function groupedBudget(Builder $query, string $column): array
    {
        $groups = (clone $query)
            ->toBase()
            ->select($column)
            ->selectRaw('SUM(amount_usd) AS total')
            ->groupBy($column)
            ->orderByDesc('total')
            ->pluck('total', $column)
            ->map(static fn ($total, $value): array => [
                'value' => (string) $value,
                'total' => (string) $total,
            ])
            ->all();

        return array_values($groups);
    }

    /**
     * Build the summary of the filtered budgets.
     *
     * @param  Builder<ServiceRequest>  $query
     * @return array{
     *     metrics: array{
     *         totalBudget: string,
     *         budgetedRequestsCount: int,
     *         activeBudget: string,
     *         averageBudget: string
     *     },
     *     budgetByStatus: list<array{value: string, total: string}>,
     *     budgetByPriority: list<array{value: string, total: string}>
     * }
     */
    private function budgetSummary(Builder $query): array
    {
        return [
            'metrics' => [
                'totalBudget' => (string) (clone $query)
                    ->sum('amount_usd'),

                'budgetedRequestsCount' => (clone $query)
                    ->count(),

                'activeBudget' => (string) (clone $query)
                    ->whereIn('status', ['open', 'in_progress'])
                    ->sum('amount_usd'),

                'averageBudget' => (string) (
                    (clone $query)->avg('amount_usd') ?? 0
                ),
            ],

            'budgetByStatus' => $this->groupedBudget($query, 'status'),
            'budgetByPriority' => $this->groupedBudget($query, 'priority'),
        ];
    }

    /**
     * Resolve the validated budget ordering.
     *
     * @return array{
     *     column: 'title'|'status'|'priority'|'amount_usd'|'created_at',
     *     direction: 'asc'|'desc'
     * }
     */
    private function budgetSort(IndexBudgetRequest $request): array
    {
        return [
            'column' => match ($request->validated('sort')) {
                'title' => 'title',
                'status' => 'status',
                'priority' => 'priority',
                'amount_usd' => 'amount_usd',
                default => 'created_at',
            },
            'direction' => $request->validated('direction') === 'asc'
                ? 'asc'
                : 'desc',
        ];
    }

    /**
     * Mitigate spreadsheet formula injection in exported text.
     */
    private function sanitizeCsvCell(string $value): string
    {
        if (preg_match('/^(?:[\t\r\n\x00]|\s*[=+\-@＝＋－＠])/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
