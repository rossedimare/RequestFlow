<?php

use App\Models\ServiceRequest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * Four budgets with distinct totals per status and per priority, so the
 * descending order of the chart groups is unambiguous.
 *
 *   open         100.00  high
 *   in_progress  200.50  high
 *   resolved      50.00  low
 *   closed        25.25  urgent
 *
 * plus a zero budget and a request without budget, which must be ignored.
 */
function createMetricsFixture(): void
{
    createBudgetedRequest(['status' => 'open', 'priority' => 'high', 'amount_usd' => '100.00']);
    createBudgetedRequest(['status' => 'in_progress', 'priority' => 'high', 'amount_usd' => '200.50']);
    createBudgetedRequest(['status' => 'resolved', 'priority' => 'low', 'amount_usd' => '50.00']);
    createBudgetedRequest(['status' => 'closed', 'priority' => 'urgent', 'amount_usd' => '25.25']);

    ServiceRequest::factory()->create(['status' => 'open', 'priority' => 'urgent', 'amount_usd' => '0.00']);
    ServiceRequest::factory()->create(['status' => 'open', 'priority' => 'urgent', 'amount_usd' => null]);
}

describe('KPIs', function () {
    test('the dashboard summarises the budgets', function () {
        createMetricsFixture();

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.totalBudget', sameMoney(375.75))
                ->where('metrics.budgetedRequestsCount', 4)
                ->where('metrics.activeBudget', sameMoney(300.50))
                ->where('metrics.averageBudget', sameMoney(93.9375)));
    });

    test('the active budget counts only open and in progress requests', function () {
        createBudgetedRequest(['status' => 'open', 'amount_usd' => '10.00']);
        createBudgetedRequest(['status' => 'in_progress', 'amount_usd' => '20.00']);
        createBudgetedRequest(['status' => 'resolved', 'amount_usd' => '400.00']);
        createBudgetedRequest(['status' => 'closed', 'amount_usd' => '8000.00']);

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.totalBudget', sameMoney(8430))
                ->where('metrics.activeBudget', sameMoney(30)));
    });

    test('the active budget is zero when every request is resolved or closed', function () {
        createBudgetedRequest(['status' => 'resolved', 'amount_usd' => '10.00']);
        createBudgetedRequest(['status' => 'closed', 'amount_usd' => '20.00']);

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.activeBudget', sameMoney(0))
                ->where('metrics.totalBudget', sameMoney(30)));
    });

    test('the average is the mean of the budgeted requests only', function () {
        createBudgetedRequest(['amount_usd' => '10.00']);
        createBudgetedRequest(['amount_usd' => '20.00']);
        createBudgetedRequest(['amount_usd' => '60.00']);
        ServiceRequest::factory()->count(5)->create(['amount_usd' => '0.00']);
        ServiceRequest::factory()->count(5)->create();

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.averageBudget', sameMoney(30))
                ->where('metrics.budgetedRequestsCount', 3));
    });

    test('the KPIs follow the filters', function () {
        createMetricsFixture();

        $this->get(route('budgets.index', ['priority' => 'high']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.totalBudget', sameMoney(300.50))
                ->where('metrics.budgetedRequestsCount', 2)
                ->where('metrics.activeBudget', sameMoney(300.50))
                ->where('metrics.averageBudget', sameMoney(150.25)));

        $this->get(route('budgets.index', ['status' => 'closed']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.totalBudget', sameMoney(25.25))
                ->where('metrics.budgetedRequestsCount', 1)
                ->where('metrics.activeBudget', sameMoney(0))
                ->where('metrics.averageBudget', sameMoney(25.25)));
    });

    test('the KPIs are zero when there are no budgets', function () {
        ServiceRequest::factory()->create(['amount_usd' => '0.00']);
        ServiceRequest::factory()->create();

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.totalBudget', sameMoney(0))
                ->where('metrics.budgetedRequestsCount', 0)
                ->where('metrics.activeBudget', sameMoney(0))
                ->where('metrics.averageBudget', sameMoney(0))
                ->has('budgetByStatus', 0)
                ->has('budgetByPriority', 0));
    });

    test('the KPIs are zero when the filters match nothing', function () {
        createMetricsFixture();

        $this->get(route('budgets.index', ['search' => 'nothing matches this']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.totalBudget', sameMoney(0))
                ->where('metrics.budgetedRequestsCount', 0)
                ->where('metrics.averageBudget', sameMoney(0))
                ->has('budgetByStatus', 0)
                ->has('budgetByPriority', 0));
    });
});

describe('charts', function () {
    test('the budget is grouped by status, largest group first', function () {
        createMetricsFixture();

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('budgetByStatus', 4)
                ->where('budgetByStatus.0.value', 'in_progress')
                ->where('budgetByStatus.0.total', sameMoney(200.50))
                ->where('budgetByStatus.1.value', 'open')
                ->where('budgetByStatus.1.total', sameMoney(100))
                ->where('budgetByStatus.2.value', 'resolved')
                ->where('budgetByStatus.2.total', sameMoney(50))
                ->where('budgetByStatus.3.value', 'closed')
                ->where('budgetByStatus.3.total', sameMoney(25.25)));
    });

    test('the budget is grouped by priority, largest group first', function () {
        createMetricsFixture();

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('budgetByPriority', 3)
                ->where('budgetByPriority.0.value', 'high')
                ->where('budgetByPriority.0.total', sameMoney(300.50))
                ->where('budgetByPriority.1.value', 'low')
                ->where('budgetByPriority.1.total', sameMoney(50))
                ->where('budgetByPriority.2.value', 'urgent')
                ->where('budgetByPriority.2.total', sameMoney(25.25)));
    });

    test('several requests in the same group are added up', function () {
        createBudgetedRequest(['status' => 'open', 'priority' => 'low', 'amount_usd' => '10.00']);
        createBudgetedRequest(['status' => 'open', 'priority' => 'low', 'amount_usd' => '15.50']);
        createBudgetedRequest(['status' => 'closed', 'priority' => 'low', 'amount_usd' => '1.00']);

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('budgetByStatus', 2)
                ->where('budgetByStatus.0.value', 'open')
                ->where('budgetByStatus.0.total', sameMoney(25.50))
                ->has('budgetByPriority', 1)
                ->where('budgetByPriority.0.total', sameMoney(26.50)));
    });

    test('groups without budgeted requests are left out, and zero budgets add nothing', function () {
        createBudgetedRequest(['status' => 'open', 'priority' => 'low', 'amount_usd' => '10.00']);
        ServiceRequest::factory()->create(['status' => 'closed', 'priority' => 'urgent', 'amount_usd' => '0.00']);
        ServiceRequest::factory()->create(['status' => 'resolved', 'priority' => 'high']);

        $this->get(route('budgets.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('budgetByStatus', 1)
                ->where('budgetByStatus.0.value', 'open')
                ->has('budgetByPriority', 1)
                ->where('budgetByPriority.0.value', 'low'));
    });

    test('the groups follow the filters', function () {
        createMetricsFixture();

        $this->get(route('budgets.index', ['priority' => 'high']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('budgetByStatus', 2)
                ->where('budgetByStatus.0.value', 'in_progress')
                ->where('budgetByStatus.1.value', 'open')
                ->has('budgetByPriority', 1)
                ->where('budgetByPriority.0.value', 'high')
                ->where('budgetByPriority.0.total', sameMoney(300.50)));
    });
});

describe('pagination', function () {
    test('the KPIs and the groups cover every filtered record, not only the current page', function () {
        // 16 requests of 10.00 and one of 40.00. Sorted by amount, the 40.00 one lands on page 2.
        foreach (range(1, 16) as $_) {
            createBudgetedRequest(['status' => 'open', 'priority' => 'low', 'amount_usd' => '10.00']);
        }
        createBudgetedRequest(['status' => 'closed', 'priority' => 'urgent', 'amount_usd' => '40.00']);

        $this->get(route('budgets.index', ['sort' => 'amount_usd', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('serviceRequests.data', 15)
                ->where('serviceRequests.total', 17)
                ->where('serviceRequests.data', fn ($rows) => collect($rows)->every(fn ($row) => $row['amount_usd'] === '10.00'))
                ->where('metrics.totalBudget', sameMoney(200))
                ->where('metrics.budgetedRequestsCount', 17)
                ->where('metrics.activeBudget', sameMoney(160))
                ->where('metrics.averageBudget', sameMoney(200 / 17))
                ->where('budgetByStatus.0.value', 'open')
                ->where('budgetByStatus.0.total', sameMoney(160))
                ->where('budgetByStatus.1.value', 'closed')
                ->where('budgetByStatus.1.total', sameMoney(40))
                ->where('budgetByPriority.0.value', 'low')
                ->where('budgetByPriority.1.value', 'urgent'));
    });

    test('the KPIs do not change from one page to the next', function () {
        foreach (range(1, 20) as $_) {
            createBudgetedRequest(['amount_usd' => '10.00']);
        }

        foreach ([1, 2] as $page) {
            $this->get(route('budgets.index', ['page' => $page]))
                ->assertInertia(fn (Assert $inertia) => $inertia
                    ->where('metrics.totalBudget', sameMoney(200))
                    ->where('metrics.budgetedRequestsCount', 20)
                    ->where('metrics.averageBudget', sameMoney(10)));
        }
    });
});
