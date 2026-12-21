<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexServiceRequestRequest;
use App\Http\Requests\StoreServiceRequestRequest;
use App\Http\Requests\UpdateServiceRequestRequest;
use App\Models\ServiceRequest;
use App\Services\FrankfurterService;
use App\Support\ServiceRequestOrdering;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use UnexpectedValueException;

class ServiceRequestController extends Controller
{
    /**
     * Show the shared list of service requests, newest first, optionally
     * searched and filtered by status and priority.
     */
    public function index(IndexServiceRequestRequest $request): Response
    {
        $filters = [
            'search' => $request->validated('search'),
            'status' => $request->validated('status'),
            'priority' => $request->validated('priority'),
        ];

        $sort = match ($request->validated('sort')) {
            'title' => 'title',
            'status' => 'status',
            'priority' => 'priority',
            'created_by' => 'created_by',
            default => 'created_at',
        };

        $direction = $request->validated('direction') === 'asc'
            ? 'asc'
            : 'desc';

        $query = ServiceRequest::query()
            ->with('creator:id,name')
            ->search($filters['search'])
            ->when($filters['status'], fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['priority'], fn (Builder $query, string $priority) => $query->where('priority', $priority));

        return Inertia::render('service-requests/index', [
            'serviceRequests' => ServiceRequestOrdering::apply(
                $query,
                $sort,
                $direction
            )
                ->paginate(15)
                ->withQueryString(),

            'filters' => $filters,

            'sort' => [
                'column' => $sort,
                'direction' => $direction,
            ],
        ]);
    }

    /**
     * Show the form to create a service request.
     */
    public function create(FrankfurterService $frankfurter): Response
    {
        Gate::authorize('create', ServiceRequest::class);

        return Inertia::render(
            'service-requests/create',
            $this->getCurrencyFormProps($frankfurter)
        );
    }

    /**
     * Show a single service request.
     */
    public function show(ServiceRequest $serviceRequest): Response
    {
        Gate::authorize('view', $serviceRequest);

        return Inertia::render('service-requests/show', [
            'serviceRequest' => $serviceRequest->load('creator:id,name'),
            // Computed by the policy so the UI never re-implements the rule.
            'can' => [
                'update' => Gate::allows('update', $serviceRequest),
                'delete' => Gate::allows('delete', $serviceRequest),
            ],
        ]);
    }

    /**
     * Show the form to edit a service request.
     */
    public function edit(
        ServiceRequest $serviceRequest,
        FrankfurterService $frankfurter
    ): Response {
        Gate::authorize('update', $serviceRequest);

        return Inertia::render('service-requests/edit', [
            'serviceRequest' => $serviceRequest,
            ...$this->getCurrencyFormProps($frankfurter),
        ]);
    }

    /**
     * Store a new service request created by the authenticated user.
     */
    public function store(
        StoreServiceRequestRequest $request,
        FrankfurterService $frankfurter
    ): RedirectResponse {
        $result = $this->prepareBudgetData(
            $request->validated(),
            $frankfurter
        );

        $serviceRequest = $request->user()
            ->serviceRequests()
            ->create($result['data']);

        $this->flashSaveToast($result['conversionFailed']);

        return to_route('service-requests.show', $serviceRequest);
    }

    /**
     * Update an existing service request. The creator is never changed.
     */
    public function update(
        UpdateServiceRequestRequest $request,
        ServiceRequest $serviceRequest,
        FrankfurterService $frankfurter
    ): RedirectResponse {
        $result = $this->prepareBudgetData(
            $request->validated(),
            $frankfurter,
            $serviceRequest
        );

        $serviceRequest->update($result['data']);

        $this->flashSaveToast($result['conversionFailed']);

        return to_route('service-requests.show', $serviceRequest);
    }

    /**
     * Delete a service request.
     */
    public function destroy(ServiceRequest $serviceRequest): RedirectResponse
    {
        Gate::authorize('delete', $serviceRequest);

        $serviceRequest->delete();

        return to_route('service-requests.index');
    }

    /**
     * Prepare budget data and attempt currency conversion.
     *
     * @param  array<string, mixed>  $data
     * @return array{data: array<string, mixed>, conversionFailed: bool}
     */
    private function prepareBudgetData(
        array $data,
        FrankfurterService $frankfurter,
        ?ServiceRequest $serviceRequest = null
    ): array {
        $conversionFailed = false;

        if (
            $serviceRequest !== null
            && ! array_key_exists('amount_usd', $data)
            && ! array_key_exists('target_currency', $data)
        ) {
            return [
                'data' => $data,
                'conversionFailed' => $conversionFailed,
            ];
        }

        $hasPositiveAmount = (float) ($data['amount_usd'] ?? 0) > 0;

        if (! $hasPositiveAmount) {
            $data['target_currency'] = null;
        }

        if ($hasPositiveAmount && ! empty($data['target_currency'])) {
            try {
                $exchangeRate = $frankfurter->getExchangeRate($data['target_currency']);

                $convertedAmount = round(
                    $data['amount_usd'] * $exchangeRate['rate'],
                    2
                );

                // The decimal(18, 2) column supports up to 16 integer digits.
                if (! is_finite($convertedAmount) || $convertedAmount >= 1e16) {
                    throw new UnexpectedValueException(
                        'Converted amount exceeds the supported range.'
                    );
                }

                $data['converted_amount'] = $convertedAmount;
                $data['exchange_rate_date'] = $exchangeRate['date'];
            } catch (ConnectionException|RequestException|UnexpectedValueException $e) {
                $conversionFailed = true;

                // Preserve the previous conversion only when the amount and currency
                // are unchanged. Compare amounts numerically to ignore decimal formatting.
                if (
                    ! $serviceRequest ||
                    $serviceRequest->amount_usd != $data['amount_usd'] ||
                    $serviceRequest->target_currency !== $data['target_currency']
                ) {
                    $data['converted_amount'] = null;
                    $data['exchange_rate_date'] = null;
                }
            }
        } else {
            $data['converted_amount'] = null;
            $data['exchange_rate_date'] = null;
        }

        return [
            'data' => $data,
            'conversionFailed' => $conversionFailed,
        ];
    }

    /**
     * Get the currency-related props for the service request form.
     *
     * @return array{
     *     currencies: list<array{
     *         iso_code: string,
     *         name: string,
     *         symbol: string|null,
     *         type: string
     *     }>,
     *     currenciesAvailable: bool
     * }
     */
    private function getCurrencyFormProps(FrankfurterService $frankfurter): array
    {
        try {
            return [
                'currencies' => $frankfurter->getCurrencies(),
                'currenciesAvailable' => true,
            ];
        } catch (ConnectionException|RequestException|UnexpectedValueException $e) {
            return [
                'currencies' => [],
                'currenciesAvailable' => false,
            ];
        }
    }

    /**
     * Flash the appropriate notification after saving a service request.
     */
    private function flashSaveToast(bool $conversionFailed): void
    {
        Inertia::flash('toast', [
            'type' => $conversionFailed ? 'warning' : 'success',
            'message' => $conversionFailed
                ? __('Request saved, but currency conversion could not be updated.')
                : __('Request saved successfully.'),
        ]);
    }
}
