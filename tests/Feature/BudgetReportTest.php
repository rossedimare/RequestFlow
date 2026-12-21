<?php

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * Request the report as JSON, the way the PDF generator does.
 *
 * @param  array<string, mixed>  $query
 * @return TestResponse<JsonResponse>
 */
function getBudgetReportJson(array $query = []): TestResponse
{
    return test()->withHeaders(['Accept' => 'application/json'])
        ->get(route('budgets.report', $query));
}

describe('Inertia response', function () {
    test('it renders the report with every prop the page needs', function () {
        createBudgetedRequest();

        $this->get(route('budgets.report'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('budgets/report')
                ->has('metrics')
                ->has('budgetByStatus')
                ->has('budgetByPriority')
                ->has('serviceRequests')
                ->has('filters')
                ->has('sort')
                ->has('generatedAt'));
    });

    test('it contains every budgeted request, not a page of 15', function () {
        foreach (range(1, 20) as $_) {
            createBudgetedRequest();
        }
        ServiceRequest::factory()->create();
        ServiceRequest::factory()->create(['amount_usd' => '0.00']);

        $this->get(route('budgets.report'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests', 20)
                ->where('metrics.budgetedRequestsCount', 20)
                ->where('metrics.totalBudget', sameMoney(2000)));
    });

    test('the requests are a plain list, not a paginator', function () {
        createBudgetedRequest();

        $this->get(route('budgets.report'))
            ->assertInertia(fn (Assert $page) => $page
                ->missing('serviceRequests.data')
                ->missing('serviceRequests.links')
                ->has('serviceRequests.0.id'));
    });

    test('each request carries its budget but does not load the creator', function () {
        $creator = User::factory()->create(['name' => 'Ada Lovelace']);
        $request = createBudgetedRequest([
            'user_id' => $creator->id,
            'title' => 'Replace router',
            'status' => 'in_progress',
            'priority' => 'urgent',
            'amount_usd' => '1250.50',
        ]);

        $this->get(route('budgets.report'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.0.id', $request->id)
                ->where('serviceRequests.0.title', 'Replace router')
                ->where('serviceRequests.0.status', 'in_progress')
                ->where('serviceRequests.0.priority', 'urgent')
                ->where('serviceRequests.0.amount_usd', '1250.50')
                ->missing('serviceRequests.0.creator'));
    });

    test('it applies the filters', function () {
        $match = createBudgetedRequest(['title' => 'Replace router', 'status' => 'open', 'amount_usd' => '250.00', 'created_at' => '2026-03-15 10:00:00']);
        createBudgetedRequest(['title' => 'Replace router', 'status' => 'closed', 'amount_usd' => '250.00', 'created_at' => '2026-03-15 10:00:00']);
        createBudgetedRequest(['title' => 'Replace keyboard', 'status' => 'open', 'amount_usd' => '250.00', 'created_at' => '2026-03-15 10:00:00']);
        createBudgetedRequest(['title' => 'Replace router', 'status' => 'open', 'amount_usd' => '250.00', 'created_at' => '2025-03-15 10:00:00']);
        createBudgetedRequest(['title' => 'Replace router', 'status' => 'open', 'amount_usd' => '5.00', 'created_at' => '2026-03-15 10:00:00']);

        $filters = [
            'search' => 'router',
            'status' => 'open',
            'date_from' => '2026-01-01',
            'date_to' => '2026-12-31',
            'min_amount' => '100',
            'max_amount' => '500',
        ];

        $this->get(route('budgets.report', $filters))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests', hasIds([$match->id]))
                ->where('metrics.budgetedRequestsCount', 1)
                ->where('metrics.totalBudget', sameMoney(250))
                ->where('filters', $filters));
    });

    test('it returns the requests in the requested order', function (string $column, string $direction, array $labels) {
        $fixture = createBudgetSortFixture();
        $expected = array_map(fn (string $label) => $fixture[$label]->id, $labels);

        $this->get(route('budgets.report', ['sort' => $column, 'direction' => $direction]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests', hasIds($expected, ordered: true))
                ->where('sort', ['column' => $column, 'direction' => $direction]));
    })->with('budget sort orders');

    test('it uses the default order when none is requested', function () {
        $fixture = createBudgetSortFixture();
        $expected = array_map(fn (string $label) => $fixture[$label]->id, ['A', 'D', 'B', 'C']);

        $this->get(route('budgets.report'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests', hasIds($expected, ordered: true))
                ->where('sort', ['column' => 'created_at', 'direction' => 'desc']));
    });

    test('equal values are ordered by id, newest first', function () {
        $first = createBudgetedRequest(['status' => 'open']);
        $second = createBudgetedRequest(['status' => 'open']);

        $this->get(route('budgets.report', ['sort' => 'status', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests', hasIds([$second->id, $first->id], ordered: true)));
    });

    test('it stamps the moment the report was generated', function () {
        $this->travelTo('2026-12-19 10:30:45');

        $this->get(route('budgets.report'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('generatedAt', '2026-12-19T10:30:45+00:00'));
    });

    test('the KPIs and the groups cover the filtered records', function () {
        createBudgetedRequest(['status' => 'open', 'priority' => 'high', 'amount_usd' => '100.00']);
        createBudgetedRequest(['status' => 'closed', 'priority' => 'low', 'amount_usd' => '50.00']);

        $this->get(route('budgets.report', ['status' => 'open']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.totalBudget', sameMoney(100))
                ->where('metrics.activeBudget', sameMoney(100))
                ->where('metrics.averageBudget', sameMoney(100))
                ->has('budgetByStatus', 1)
                ->where('budgetByStatus.0.value', 'open')
                ->has('budgetByPriority', 1)
                ->where('budgetByPriority.0.value', 'high'));
    });

    test('an empty report still has every prop', function () {
        $this->get(route('budgets.report'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('budgets/report')
                ->has('serviceRequests', 0)
                ->where('metrics.budgetedRequestsCount', 0)
                ->where('metrics.totalBudget', sameMoney(0))
                ->has('budgetByStatus', 0)
                ->has('budgetByPriority', 0)
                ->has('generatedAt'));
    });
});

describe('JSON response', function () {
    test('it returns the data the PDF needs', function () {
        $creator = User::factory()->create(['name' => 'Ada Lovelace']);
        $request = createBudgetedRequest([
            'user_id' => $creator->id,
            'title' => 'Replace router',
            'status' => 'open',
            'priority' => 'high',
            'amount_usd' => '1250.50',
        ]);

        getBudgetReportJson(['status' => 'open', 'sort' => 'amount_usd', 'direction' => 'asc'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure([
                'metrics' => ['totalBudget', 'budgetedRequestsCount', 'activeBudget', 'averageBudget'],
                'budgetByStatus' => [['value', 'total']],
                'budgetByPriority' => [['value', 'total']],
                'serviceRequests' => [['id', 'title', 'status', 'priority', 'amount_usd', 'created_at']],
                'filters',
                'sort' => ['column', 'direction'],
                'generatedAt',
            ])
            ->assertJsonPath('metrics.budgetedRequestsCount', 1)
            ->assertJsonPath('serviceRequests.0.id', $request->id)
            ->assertJsonPath('serviceRequests.0.amount_usd', '1250.50')
            ->assertJsonMissingPath('serviceRequests.0.creator')
            ->assertJsonPath('filters', ['status' => 'open'])
            ->assertJsonPath('sort', ['column' => 'amount_usd', 'direction' => 'asc'])
            ->assertJsonPath('budgetByStatus.0.value', 'open')
            ->assertJsonPath('budgetByPriority.0.value', 'high');
    });

    test('it contains exactly the documented top-level keys', function () {
        createBudgetedRequest();

        expect(array_keys(getBudgetReportJson()->assertOk()->json()))->toEqualCanonicalizing([
            'metrics',
            'budgetByStatus',
            'budgetByPriority',
            'serviceRequests',
            'filters',
            'sort',
            'generatedAt',
        ]);
    });

    test('it contains every budgeted request, even when there are more than 15', function () {
        foreach (range(1, 20) as $_) {
            createBudgetedRequest();
        }
        ServiceRequest::factory()->create();

        getBudgetReportJson()
            ->assertOk()
            ->assertJsonCount(20, 'serviceRequests')
            ->assertJsonPath('metrics.budgetedRequestsCount', 20);
    });

    test('it returns the requests in the requested order', function (string $column, string $direction, array $labels) {
        $fixture = createBudgetSortFixture();
        $expected = array_map(fn (string $label) => $fixture[$label]->id, $labels);

        $response = getBudgetReportJson(['sort' => $column, 'direction' => $direction])->assertOk();

        expect(array_column($response->json('serviceRequests'), 'id'))->toBe($expected);
        expect($response->json('sort'))->toBe(['column' => $column, 'direction' => $direction]);
    })->with('budget sort orders');

    test('it applies the filters', function () {
        $match = createBudgetedRequest(['priority' => 'urgent', 'amount_usd' => '300.00']);
        createBudgetedRequest(['priority' => 'low', 'amount_usd' => '300.00']);
        createBudgetedRequest(['priority' => 'urgent', 'amount_usd' => '1.00']);

        getBudgetReportJson(['priority' => 'urgent', 'min_amount' => '100'])
            ->assertOk()
            ->assertJsonCount(1, 'serviceRequests')
            ->assertJsonPath('serviceRequests.0.id', $match->id)
            ->assertJsonPath('filters', ['priority' => 'urgent', 'min_amount' => '100']);
    });

    test('it stamps the moment the report was generated', function () {
        $this->travelTo('2026-12-19 10:30:45');

        getBudgetReportJson()->assertJsonPath('generatedAt', '2026-12-19T10:30:45+00:00');
    });

    test('it must not be cached by browsers or shared caches', function () {
        createBudgetedRequest();

        $directives = cacheDirectives(getBudgetReportJson()->assertOk());

        expect($directives)->toBe(['no-store', 'private']);
    });

    test('it answers an empty report with zeros and empty lists', function () {
        $response = getBudgetReportJson()->assertOk();

        expect($response->json('serviceRequests'))->toBe([])
            ->and($response->json('budgetByStatus'))->toBe([])
            ->and($response->json('budgetByPriority'))->toBe([])
            ->and($response->json('metrics.budgetedRequestsCount'))->toBe(0)
            ->and((float) $response->json('metrics.totalBudget'))->toBe(0.0)
            ->and((float) $response->json('metrics.activeBudget'))->toBe(0.0)
            ->and((float) $response->json('metrics.averageBudget'))->toBe(0.0);
    });

    test('a request that does not ask for JSON gets the Inertia page', function () {
        createBudgetedRequest();

        $response = $this->get(route('budgets.report'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('budgets/report'));

        expect(cacheDirectives($response))->not->toContain('no-store');
    });
});

describe('both responses', function () {
    test('carry equivalent data for the same filters and ordering', function (array $query) {
        $fixture = createBudgetSortFixture();
        createBudgetedRequest(['title' => 'Replace router', 'status' => 'open', 'priority' => 'high', 'amount_usd' => '75.25']);
        foreach (range(1, 18) as $_) {
            createBudgetedRequest(['status' => 'open', 'amount_usd' => '10.00']);
        }
        ServiceRequest::factory()->create();

        $this->travelTo('2026-12-19 10:30:45');

        $keys = ['metrics', 'budgetByStatus', 'budgetByPriority', 'serviceRequests', 'filters', 'sort', 'generatedAt'];

        $inertia = inertiaProps($this->get(route('budgets.report', $query)));
        $json = getBudgetReportJson($query)->assertOk()->json();

        expect(array_intersect_key($inertia, array_flip($keys)))->toEqual($json);
    })->with([
        'no parameters' => [[]],
        'a status filter' => [['status' => 'open']],
        'a search and a sort' => [['search' => 'router', 'sort' => 'title', 'direction' => 'asc']],
        'amount limits and an amount sort' => [['min_amount' => '10', 'max_amount' => '500', 'sort' => 'amount_usd', 'direction' => 'desc']],
        'a date range and a priority sort' => [['date_from' => '2026-01-01', 'date_to' => '2026-01-31', 'sort' => 'priority', 'direction' => 'asc']],
        'a filter that matches nothing' => [['search' => 'nothing matches this']],
    ]);
});
