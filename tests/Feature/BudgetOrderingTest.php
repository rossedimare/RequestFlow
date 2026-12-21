<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

describe('ordering', function () {
    test('requests are ordered by creation date, newest first, by default', function () {
        $fixture = createBudgetSortFixture();
        $expected = array_map(fn (string $label) => $fixture[$label]->id, ['A', 'D', 'B', 'C']);

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds($expected, ordered: true))
                ->where('sort', ['column' => 'created_at', 'direction' => 'desc']));
    });

    test('it orders by every supported column in both directions', function (string $column, string $direction, array $labels) {
        $fixture = createBudgetSortFixture();
        $expected = array_map(fn (string $label) => $fixture[$label]->id, $labels);

        $this->get(route('budgets.index', ['sort' => $column, 'direction' => $direction]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds($expected, ordered: true))
                ->where('sort', ['column' => $column, 'direction' => $direction]));
    })->with('budget sort orders');

    test('the direction defaults to descending when only a column is given', function () {
        $fixture = createBudgetSortFixture();
        $expected = array_map(fn (string $label) => $fixture[$label]->id, ['C', 'A', 'B', 'D']);

        $this->get(route('budgets.index', ['sort' => 'amount_usd']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds($expected, ordered: true))
                ->where('sort', ['column' => 'amount_usd', 'direction' => 'desc']));
    });

    test('the column defaults to the creation date when only a direction is given', function () {
        $fixture = createBudgetSortFixture();
        $expected = array_map(fn (string $label) => $fixture[$label]->id, ['C', 'B', 'D', 'A']);

        $this->get(route('budgets.index', ['direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds($expected, ordered: true))
                ->where('sort', ['column' => 'created_at', 'direction' => 'asc']));
    });

    test('statuses and priorities follow their lifecycle order, not the alphabet', function () {
        $fixture = createBudgetSortFixture();

        // Alphabetically the statuses would read closed, in_progress, open, resolved
        // and the priorities high, low, medium, urgent.
        $this->get(route('budgets.index', ['sort' => 'status', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', fn ($rows) => collect($rows)->pluck('status')->all() === ['open', 'in_progress', 'resolved', 'closed']));

        $this->get(route('budgets.index', ['sort' => 'priority', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', fn ($rows) => collect($rows)->pluck('priority')->all() === ['low', 'medium', 'high', 'urgent']));
    });

    test('titles are ordered regardless of letter case', function () {
        $fixture = createBudgetSortFixture();

        $this->get(route('budgets.index', ['sort' => 'title', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', fn ($rows) => collect($rows)->pluck('title')->all() === ['Apple', 'banana', 'cherry', 'Date']));
    });

    test('amounts are ordered as numbers, not as text', function () {
        // As text, "1000.00" < "50.00" < "7.50".
        $fixture = createBudgetSortFixture();

        $this->get(route('budgets.index', ['sort' => 'amount_usd', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', fn ($rows) => collect($rows)->pluck('amount_usd')->all() === ['7.50', '50.00', '300.00', '1000.00']));
    });

    test('equal values are ordered by id, newest first, in both directions', function (string $column, string $direction) {
        $values = [
            'title' => 'Same title',
            'status' => 'open',
            'priority' => 'high',
            'amount_usd' => '100.00',
            'created_at' => '2026-03-10 09:00:00',
        ];

        $ids = collect(range(1, 3))
            ->map(fn () => createBudgetedRequest($values)->id)
            ->sortDesc()
            ->values()
            ->all();

        $this->get(route('budgets.index', ['sort' => $column, 'direction' => $direction]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds($ids, ordered: true)));
    })->with(['title', 'status', 'priority', 'amount_usd', 'created_at'])
        ->with(['asc', 'desc']);

    test('ties inside a larger ordering are broken by id', function () {
        $firstOpen = createBudgetedRequest(['status' => 'open']);
        $secondOpen = createBudgetedRequest(['status' => 'open']);
        $closed = createBudgetedRequest(['status' => 'closed']);

        $this->get(route('budgets.index', ['sort' => 'status', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$secondOpen->id, $firstOpen->id, $closed->id], ordered: true)));

        $this->get(route('budgets.index', ['sort' => 'status', 'direction' => 'desc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$closed->id, $secondOpen->id, $firstOpen->id], ordered: true)));
    });

    test('the ordering applies to the filtered requests only', function () {
        $fixture = createBudgetSortFixture();
        createBudgetedRequest(['status' => 'open', 'amount_usd' => '1.00']);

        $this->get(route('budgets.index', ['status' => 'closed', 'sort' => 'amount_usd', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds([$fixture['A']->id], ordered: true)));
    });
});

describe('pagination', function () {
    test('the dashboard shows 15 requests per page', function () {
        foreach (range(1, 17) as $_) {
            createBudgetedRequest();
        }

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests.data', 15)
                ->where('serviceRequests.total', 17)
                ->where('serviceRequests.per_page', 15)
                ->where('serviceRequests.last_page', 2));

        $this->get(route('budgets.index', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests.data', 2)
                ->where('serviceRequests.current_page', 2));
    });

    test('exactly 15 requests fit on a single page', function () {
        foreach (range(1, 15) as $_) {
            createBudgetedRequest();
        }

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests.data', 15)
                ->where('serviceRequests.last_page', 1)
                ->where('serviceRequests.next_page_url', null));
    });

    test('pagination links keep every filter and the ordering', function () {
        foreach (range(1, 16) as $_) {
            createBudgetedRequest(['title' => 'Replace router', 'status' => 'open', 'priority' => 'high']);
        }
        createBudgetedRequest(['title' => 'Other', 'status' => 'closed', 'priority' => 'low']);

        $query = [
            'search' => 'router',
            'status' => 'open',
            'priority' => 'high',
            'date_from' => '2020-01-01',
            'date_to' => '2099-12-31',
            'min_amount' => '10',
            'max_amount' => '500',
            'sort' => 'amount_usd',
            'direction' => 'asc',
        ];

        $keepsEverything = fn (string $url): bool => collect($query)->every(
            fn (string $value, string $key) => str_contains(urldecode($url), "{$key}={$value}")
        );

        $this->get(route('budgets.index', $query))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.total', 16)
                ->where('serviceRequests.next_page_url', fn (string $url) => $keepsEverything($url) && str_contains($url, 'page=2'))
                ->where('serviceRequests.first_page_url', $keepsEverything)
                ->where('serviceRequests.last_page_url', $keepsEverything)
                ->where('serviceRequests.links', fn ($links) => collect($links)->pluck('url')->filter()->every($keepsEverything)));

        $this->get(route('budgets.index', [...$query, 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests.data', 1)
                ->where('serviceRequests.prev_page_url', fn (string $url) => $keepsEverything($url)));
    });

    test('no request is repeated or skipped across pages when the values tie', function () {
        $ids = collect(range(1, 16))
            ->map(fn () => createBudgetedRequest(['amount_usd' => '10.00', 'status' => 'open'])->id)
            ->sortDesc()
            ->values();

        foreach (['asc', 'desc'] as $direction) {
            $query = ['sort' => 'amount_usd', 'direction' => $direction];

            $this->get(route('budgets.index', $query))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds($ids->take(15)->all(), ordered: true)));

            $this->get(route('budgets.index', [...$query, 'page' => 2]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('serviceRequests.data', hasIds($ids->slice(15)->values()->all(), ordered: true)));
        }
    });

    test('the pages continue the requested ordering', function () {
        foreach (range(1, 20) as $position) {
            createBudgetedRequest(['amount_usd' => number_format($position * 10, 2, '.', '')]);
        }

        $this->get(route('budgets.index', ['sort' => 'amount_usd', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data.0.amount_usd', '10.00')
                ->where('serviceRequests.data.14.amount_usd', '150.00'));

        $this->get(route('budgets.index', ['sort' => 'amount_usd', 'direction' => 'asc', 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests.data', 5)
                ->where('serviceRequests.data.0.amount_usd', '160.00')
                ->where('serviceRequests.data.4.amount_usd', '200.00'));
    });
});
