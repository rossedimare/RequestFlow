<?php

use App\Models\ServiceRequest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the list is ordered by creation date, newest first, by default', function () {
    $fixture = createBudgetSortFixture();
    $expected = array_map(fn (string $label) => $fixture[$label]->id, ['A', 'D', 'B', 'C']);

    $this->get(route('service-requests.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', hasIds($expected, ordered: true))
            ->where('sort', ['column' => 'created_at', 'direction' => 'desc']));
});

test('it orders by every supported column in both directions', function (string $column, string $direction, array $labels) {
    $fixture = createBudgetSortFixture();
    $expected = array_map(fn (string $label) => $fixture[$label]->id, $labels);

    $this->get(route('service-requests.index', ['sort' => $column, 'direction' => $direction]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', hasIds($expected, ordered: true))
            ->where('sort', ['column' => $column, 'direction' => $direction]));
})->with('service request sort orders');

test('the direction defaults to descending when only a column is given', function () {
    $fixture = createBudgetSortFixture();
    $expected = array_map(fn (string $label) => $fixture[$label]->id, ['D', 'C', 'A', 'B']);

    $this->get(route('service-requests.index', ['sort' => 'title']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', hasIds($expected, ordered: true))
            ->where('sort', ['column' => 'title', 'direction' => 'desc']));
});

test('the column defaults to the creation date when only a direction is given', function () {
    $fixture = createBudgetSortFixture();
    $expected = array_map(fn (string $label) => $fixture[$label]->id, ['C', 'B', 'D', 'A']);

    $this->get(route('service-requests.index', ['direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', hasIds($expected, ordered: true))
            ->where('sort', ['column' => 'created_at', 'direction' => 'asc']));
});

test('statuses and priorities follow their lifecycle order, not the alphabet', function () {
    createBudgetSortFixture();

    $this->get(route('service-requests.index', ['sort' => 'status', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', fn ($rows) => collect($rows)->pluck('status')->all() === ['open', 'in_progress', 'resolved', 'closed']));

    $this->get(route('service-requests.index', ['sort' => 'priority', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', fn ($rows) => collect($rows)->pluck('priority')->all() === ['low', 'medium', 'high', 'urgent']));
});

test('titles and creators are ordered regardless of letter case', function () {
    createBudgetSortFixture();

    $this->get(route('service-requests.index', ['sort' => 'title', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', fn ($rows) => collect($rows)->pluck('title')->all() === ['Apple', 'banana', 'cherry', 'Date']));

    $this->get(route('service-requests.index', ['sort' => 'created_by', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', fn ($rows) => collect($rows)->pluck('creator.name')->all() === ['alice', 'Bob', 'Mallory', null]));
});

test('requests without a creator sort as "unknown user"', function () {
    $zed = ServiceRequest::factory()->for(User::factory()->create(['name' => 'Zed']), 'creator')->create();
    $orphan = ServiceRequest::factory()->create(['user_id' => null]);
    $adam = ServiceRequest::factory()->for(User::factory()->create(['name' => 'Adam']), 'creator')->create();

    $this->get(route('service-requests.index', ['sort' => 'created_by', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', hasIds([$adam->id, $orphan->id, $zed->id], ordered: true)));
});

test('equal values are ordered by id, newest first, in both directions', function (string $column, string $direction) {
    $creator = User::factory()->create(['name' => 'Same creator']);
    $values = [
        'user_id' => $creator->id,
        'title' => 'Same title',
        'status' => 'open',
        'priority' => 'high',
        'created_at' => '2026-03-10 09:00:00',
    ];

    $ids = collect(range(1, 3))
        ->map(fn () => ServiceRequest::factory()->create($values)->id)
        ->sortDesc()
        ->values()
        ->all();

    $this->get(route('service-requests.index', ['sort' => $column, 'direction' => $direction]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', hasIds($ids, ordered: true)));
})->with(['title', 'status', 'priority', 'created_by', 'created_at'])
    ->with(['asc', 'desc']);

test('the ordering works together with search and filters', function () {
    $fixture = createBudgetSortFixture();
    $other = createBudgetedRequest(['title' => 'Apple pie', 'status' => 'open', 'priority' => 'low', 'created_at' => '2026-02-01 09:00:00']);
    createBudgetedRequest(['title' => 'Banana', 'status' => 'closed']);

    $this->get(route('service-requests.index', ['search' => 'apple', 'status' => 'open', 'sort' => 'priority', 'direction' => 'desc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', hasIds([$fixture['B']->id, $other->id], ordered: true))
            ->where('filters', ['search' => 'apple', 'status' => 'open', 'priority' => null])
            ->where('sort', ['column' => 'priority', 'direction' => 'desc']));
});

test('the filters prop does not include the ordering', function () {
    $this->get(route('service-requests.index', ['sort' => 'title', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['search' => null, 'status' => null, 'priority' => null]));
});

test('pagination links keep the ordering and the filters', function () {
    ServiceRequest::factory()->count(16)->create(['status' => 'open']);

    $query = ['status' => 'open', 'sort' => 'title', 'direction' => 'asc'];

    $this->get(route('service-requests.index', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->has('serviceRequests.data', 15)
            ->where('serviceRequests.next_page_url', fn (string $url) => str_contains($url, 'status=open')
                && str_contains($url, 'sort=title')
                && str_contains($url, 'direction=asc')
                && str_contains($url, 'page=2')));
});

test('no request is repeated or skipped across pages when the values tie', function () {
    $ids = collect(range(1, 16))
        ->map(fn () => ServiceRequest::factory()->create(['status' => 'open', 'priority' => 'low', 'title' => 'Same'])->id)
        ->sortDesc()
        ->values();

    foreach (['title', 'status', 'priority'] as $column) {
        $query = ['sort' => $column, 'direction' => 'asc'];

        $this->get(route('service-requests.index', $query))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds($ids->take(15)->all(), ordered: true)));

        $this->get(route('service-requests.index', [...$query, 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequests.data', hasIds($ids->slice(15)->values()->all(), ordered: true)));
    }
});

test('the list includes requests without a budget', function () {
    $withoutBudget = ServiceRequest::factory()->create();
    $withBudget = createBudgetedRequest();

    $this->get(route('service-requests.index', ['sort' => 'title']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('serviceRequests.data', hasIds([$withoutBudget->id, $withBudget->id])));
});

test('invalid ordering values are rejected with validation errors', function (array $query, string $field) {
    $this->from(route('service-requests.index'))
        ->get(route('service-requests.index', $query))
        ->assertRedirect(route('service-requests.index'))
        ->assertSessionHasErrors($field);
})->with([
    'unknown column' => [['sort' => 'description'], 'sort'],
    'the amount column only exists in Budgets' => [['sort' => 'amount_usd'], 'sort'],
    'column as array' => [['sort' => ['title']], 'sort'],
    'unknown direction' => [['direction' => 'up'], 'direction'],
    'uppercase direction' => [['direction' => 'ASC'], 'direction'],
]);
