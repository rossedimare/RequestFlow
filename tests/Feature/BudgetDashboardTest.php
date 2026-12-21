<?php

use App\Models\ServiceRequest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

describe('selection', function () {
    test('only requests with a budget above zero are listed', function () {
        $smallest = createBudgetedRequest(['amount_usd' => '0.01']);
        $largest = createBudgetedRequest(['amount_usd' => '999999999.99']);
        ServiceRequest::factory()->create();
        ServiceRequest::factory()->create(['amount_usd' => null]);
        ServiceRequest::factory()->create(['amount_usd' => '0.00']);

        $this->get(route('budgets.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('budgets/index')
                ->where('serviceRequests.total', 2)
                ->where('serviceRequests.data', hasIds([$smallest->id, $largest->id]))
                ->where('metrics.budgetedRequestsCount', 2));
    });

    test('a budget converted to another currency is still listed by its USD amount', function () {
        $converted = createBudgetedRequest([
            'amount_usd' => '250.00',
            'target_currency' => 'EUR',
            'converted_amount' => '225.00',
            'exchange_rate_date' => '2026-12-03',
        ]);

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$converted->id]))
                ->where('serviceRequests.data.0.amount_usd', '250.00'));
    });

    test('the dashboard is empty when there are no requests', function () {
        $this->get(route('budgets.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests.data', 0)
                ->where('serviceRequests.total', 0));
    });

    test('the dashboard is empty when no request has a budget', function () {
        ServiceRequest::factory()->count(3)->create();
        ServiceRequest::factory()->count(2)->create(['amount_usd' => '0.00']);

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests.data', 0)
                ->where('serviceRequests.total', 0));
    });

    test('each row carries the budget but does not load the creator', function () {
        $creator = User::factory()->create(['name' => 'Ada Lovelace']);
        $request = createBudgetedRequest(['user_id' => $creator->id, 'amount_usd' => '1250.50']);

        // The creator exists, so its absence shows the relation is not loaded (Budgets never displays it).
        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data.0.id', $request->id)
                ->where('serviceRequests.data.0.amount_usd', '1250.50')
                ->missing('serviceRequests.data.0.creator'));
    });

    test('a request whose creator was deleted is still listed', function () {
        $orphan = createBudgetedRequest(['user_id' => null]);

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$orphan->id]))
                ->missing('serviceRequests.data.0.creator'));
    });
});

describe('filters', function () {
    test('search matches the title and the description of budgeted requests', function () {
        $byTitle = createBudgetedRequest(['title' => 'Replace router', 'description' => 'x']);
        $byDescription = createBudgetedRequest(['title' => 'Network', 'description' => 'The ROUTER is dead']);
        createBudgetedRequest(['title' => 'New keyboard', 'description' => 'y']);

        $this->get(route('budgets.index', ['search' => 'router']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$byTitle->id, $byDescription->id]))
                ->where('filters.search', 'router'));
    });

    test('search never brings back requests without a budget', function () {
        $budgeted = createBudgetedRequest(['title' => 'Router']);
        ServiceRequest::factory()->create(['title' => 'Router']);
        ServiceRequest::factory()->create(['title' => 'Router', 'amount_usd' => '0.00']);

        $this->get(route('budgets.index', ['search' => 'router']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$budgeted->id])));
    });

    test('it filters by status', function () {
        $match = createBudgetedRequest(['status' => 'resolved']);
        createBudgetedRequest(['status' => 'open']);

        $this->get(route('budgets.index', ['status' => 'resolved']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$match->id]))
                ->where('filters.status', 'resolved'));
    });

    test('it filters by priority', function () {
        $match = createBudgetedRequest(['priority' => 'urgent']);
        createBudgetedRequest(['priority' => 'low']);

        $this->get(route('budgets.index', ['priority' => 'urgent']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$match->id]))
                ->where('filters.priority', 'urgent'));
    });

    describe('by creation date', function () {
        beforeEach(function () {
            $this->requests = [
                'before' => createBudgetedRequest(['created_at' => '2026-03-09 23:59:59']),
                'firstSecond' => createBudgetedRequest(['created_at' => '2026-03-10 00:00:00']),
                'lastSecond' => createBudgetedRequest(['created_at' => '2026-03-10 23:59:59']),
                'inside' => createBudgetedRequest(['created_at' => '2026-03-12 12:00:00']),
                'lastDay' => createBudgetedRequest(['created_at' => '2026-03-15 23:59:59']),
                'after' => createBudgetedRequest(['created_at' => '2026-03-16 00:00:00']),
            ];
        });

        test('the start date alone includes the whole first day', function () {
            $expected = collect($this->requests)->only(['firstSecond', 'lastSecond', 'inside', 'lastDay', 'after'])->pluck('id')->all();

            $this->get(route('budgets.index', ['date_from' => '2026-03-10']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds($expected))
                    ->where('filters.date_from', '2026-03-10'));
        });

        test('the end date alone includes the whole last day', function () {
            $expected = collect($this->requests)->only(['before', 'firstSecond', 'lastSecond', 'inside', 'lastDay'])->pluck('id')->all();

            $this->get(route('budgets.index', ['date_to' => '2026-03-15']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds($expected))
                    ->where('filters.date_to', '2026-03-15'));
        });

        test('both dates select an inclusive range', function () {
            $expected = collect($this->requests)->only(['firstSecond', 'lastSecond', 'inside', 'lastDay'])->pluck('id')->all();

            $this->get(route('budgets.index', ['date_from' => '2026-03-10', 'date_to' => '2026-03-15']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds($expected)));
        });

        test('the same date twice selects a single day', function () {
            $expected = collect($this->requests)->only(['firstSecond', 'lastSecond'])->pluck('id')->all();

            $this->get(route('budgets.index', ['date_from' => '2026-03-10', 'date_to' => '2026-03-10']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds($expected)));
        });

        test('a range with no requests returns an empty list', function () {
            $this->get(route('budgets.index', ['date_from' => '2027-01-01', 'date_to' => '2027-01-31']))
                ->assertInertia(fn (Assert $page) => $page->has('serviceRequests.data', 0));
        });
    });

    describe('by amount', function () {
        beforeEach(function () {
            $this->requests = [
                'cent' => createBudgetedRequest(['amount_usd' => '0.01']),
                'fifty' => createBudgetedRequest(['amount_usd' => '50.00']),
                'hundred' => createBudgetedRequest(['amount_usd' => '100.00']),
                'hundredFifty' => createBudgetedRequest(['amount_usd' => '150.00']),
                'thousand' => createBudgetedRequest(['amount_usd' => '1000.00']),
            ];

            // Never part of a budget result, whatever the limits are.
            ServiceRequest::factory()->create(['amount_usd' => '0.00']);
            ServiceRequest::factory()->create(['amount_usd' => null]);
        });

        test('the minimum is inclusive', function () {
            $expected = collect($this->requests)->only(['hundred', 'hundredFifty', 'thousand'])->pluck('id')->all();

            $this->get(route('budgets.index', ['min_amount' => '100']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds($expected))
                    ->where('filters.min_amount', '100'));
        });

        test('the maximum is inclusive', function () {
            $expected = collect($this->requests)->only(['cent', 'fifty', 'hundred'])->pluck('id')->all();

            $this->get(route('budgets.index', ['max_amount' => '100.00']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds($expected))
                    ->where('filters.max_amount', '100.00'));
        });

        test('both limits select an inclusive range', function () {
            $expected = collect($this->requests)->only(['fifty', 'hundred', 'hundredFifty'])->pluck('id')->all();

            $this->get(route('budgets.index', ['min_amount' => '50', 'max_amount' => '150']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds($expected)));
        });

        test('equal limits select the exact amount', function () {
            $this->get(route('budgets.index', ['min_amount' => '100', 'max_amount' => '100']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds([$this->requests['hundred']->id])));
        });

        test('a minimum of zero is accepted and still excludes unbudgeted requests', function () {
            $this->get(route('budgets.index', ['min_amount' => '0']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds(collect($this->requests)->pluck('id')->all()))
                    ->where('filters.min_amount', '0'));
        });

        test('a maximum of zero is accepted and matches nothing', function () {
            $this->get(route('budgets.index', ['max_amount' => '0']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('serviceRequests.data', 0)
                    ->where('filters.max_amount', '0'));
        });

        test('the largest allowed amount is accepted', function () {
            $this->get(route('budgets.index', ['min_amount' => '0', 'max_amount' => '999999999.99']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->has('serviceRequests.data', 5));
        });
    });

    test('all filters can be combined', function () {
        $filters = [
            'search' => 'router',
            'status' => 'open',
            'priority' => 'high',
            'date_from' => '2026-03-10',
            'date_to' => '2026-03-20',
            'min_amount' => '100',
            'max_amount' => '500',
        ];

        $match = createBudgetedRequest([
            'title' => 'Replace router',
            'status' => 'open',
            'priority' => 'high',
            'created_at' => '2026-03-15 10:00:00',
            'amount_usd' => '250.00',
        ]);

        // Each near miss satisfies every filter except one.
        $base = [
            'title' => 'Replace router',
            'status' => 'open',
            'priority' => 'high',
            'created_at' => '2026-03-15 10:00:00',
            'amount_usd' => '250.00',
        ];

        foreach ([
            ['title' => 'Replace keyboard'],
            ['status' => 'closed'],
            ['priority' => 'low'],
            ['created_at' => '2026-03-09 10:00:00'],
            ['created_at' => '2026-03-21 10:00:00'],
            ['amount_usd' => '99.99'],
            ['amount_usd' => '500.01'],
        ] as $override) {
            createBudgetedRequest([...$base, ...$override]);
        }

        $this->get(route('budgets.index', $filters))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$match->id]))
                ->where('serviceRequests.total', 1)
                ->where('filters', $filters));
    });

    test('empty parameters apply no filtering', function () {
        createBudgetedRequest();
        createBudgetedRequest();

        $this->get(route('budgets.index', [
            'search' => '',
            'status' => '',
            'priority' => '',
            'date_from' => '',
            'date_to' => '',
            'min_amount' => '',
            'max_amount' => '',
        ]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests.data', 2)
                ->where('filters.search', null)
                ->where('filters.min_amount', null));
    });

    test('the filters prop never contains the ordering', function () {
        createBudgetedRequest();

        $this->get(route('budgets.index', ['status' => 'open', 'sort' => 'title', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->missing('filters.sort')
                ->missing('filters.direction'));
    });
});

describe('validation', function () {
    test('invalid values are rejected with validation errors', function (array $query, string $field) {
        $this->from(route('budgets.index'))
            ->get(route('budgets.index', $query))
            ->assertRedirect(route('budgets.index'))
            ->assertSessionHasErrors($field);
    })->with([
        'unknown status' => [['status' => 'done'], 'status'],
        'unknown priority' => [['priority' => 'critical'], 'priority'],
        'search too long' => [['search' => str_repeat('a', 101)], 'search'],
        'search as array' => [['search' => ['a']], 'search'],
        'start date in another format' => [['date_from' => '19/12/2026'], 'date_from'],
        'end date in another format' => [['date_to' => '2026-12'], 'date_to'],
        'start date that does not exist' => [['date_from' => '2026-02-30'], 'date_from'],
        'end date before the start date' => [['date_from' => '2026-03-10', 'date_to' => '2026-03-09'], 'date_to'],
        'negative minimum' => [['min_amount' => '-1'], 'min_amount'],
        'non-numeric minimum' => [['min_amount' => 'abc'], 'min_amount'],
        'minimum with three decimals' => [['min_amount' => '10.123'], 'min_amount'],
        'minimum above the business limit' => [['min_amount' => '1000000000'], 'min_amount'],
        'negative maximum' => [['max_amount' => '-0.01'], 'max_amount'],
        'non-numeric maximum' => [['max_amount' => '12,5'], 'max_amount'],
        'maximum with three decimals' => [['max_amount' => '10.001'], 'max_amount'],
        'maximum above the business limit' => [['max_amount' => '1000000000.00'], 'max_amount'],
        'maximum below the minimum' => [['min_amount' => '100', 'max_amount' => '99.99'], 'max_amount'],
        'unknown sort column' => [['sort' => 'description'], 'sort'],
        'sort by creator (service requests only)' => [['sort' => 'created_by'], 'sort'],
        'unknown direction' => [['direction' => 'sideways'], 'direction'],
    ]);

    test('amounts with zero, one or two decimals are accepted', function (string $amount) {
        $this->get(route('budgets.index', ['min_amount' => $amount]))->assertOk();
    })->with(['10', '10.5', '10.50', '0.01']);

    test('every budget route rejects invalid filters', function (string $routeName) {
        $this->from(route('budgets.index'))
            ->get(route($routeName, ['status' => 'done']))
            ->assertRedirect(route('budgets.index'))
            ->assertSessionHasErrors('status');
    })->with([
        'dashboard' => ['budgets.index'],
        'CSV export' => ['budgets.exportCsv'],
        'report' => ['budgets.report'],
    ]);

    test('the JSON report answers invalid filters with a 422', function () {
        $this->withHeaders(['Accept' => 'application/json'])
            ->get(route('budgets.report', ['min_amount' => '100', 'max_amount' => '1']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('max_amount');
    });
});
