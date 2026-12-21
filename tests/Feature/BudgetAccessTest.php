<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

const BUDGET_SECRET_TITLE = 'Confidential budget line';

beforeEach(function () {
    createBudgetedRequest(['title' => BUDGET_SECRET_TITLE]);
});

describe('verified users', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->create());
    });

    test('can open the budget dashboard', function () {
        $this->get(route('budgets.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('budgets/index')
                ->has('serviceRequests.data', 1));
    });

    test('can open the budget report', function () {
        $this->get(route('budgets.report'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('budgets/report')
                ->has('serviceRequests', 1));
    });

    test('can download the CSV export', function () {
        $response = $this->get(route('budgets.exportCsv'))
            ->assertOk()
            ->assertDownload();

        expect(bodyOf($response))->toContain(BUDGET_SECRET_TITLE);
    });

    test('can request the report as JSON', function () {
        $this->withHeaders(['Accept' => 'application/json'])
            ->get(route('budgets.report'))
            ->assertOk()
            ->assertJsonPath('serviceRequests.0.title', BUDGET_SECRET_TITLE);
    });
});

describe('guests', function () {
    test('are redirected to the login page and never receive budget data', function (string $routeName) {
        $response = $this->get(route($routeName))
            ->assertRedirect(route('login'));

        expect(bodyOf($response))->not->toContain(BUDGET_SECRET_TITLE);
    })->with([
        'dashboard' => ['budgets.index'],
        'CSV export' => ['budgets.exportCsv'],
        'report' => ['budgets.report'],
    ]);

    test('get a 401 from the JSON report and never receive budget data', function () {
        $response = $this->withHeaders(['Accept' => 'application/json'])
            ->get(route('budgets.report'))
            ->assertUnauthorized();

        expect(bodyOf($response))->not->toContain(BUDGET_SECRET_TITLE);
    });
});

// The rest of the app (service requests, dashboard) requires a verified email address.
describe('users with an unverified email', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->unverified()->create());
    });

    test('are redirected to the verification notice and never receive budget data', function (string $routeName) {
        $response = $this->get(route($routeName))
            ->assertRedirect(route('verification.notice'));

        expect(bodyOf($response))->not->toContain(BUDGET_SECRET_TITLE);
    })->with([
        'dashboard' => ['budgets.index'],
        'CSV export' => ['budgets.exportCsv'],
        'report' => ['budgets.report'],
    ]);

    test('get a 403 from the JSON report and never receive budget data', function () {
        $response = $this->withHeaders(['Accept' => 'application/json'])
            ->get(route('budgets.report'))
            ->assertForbidden();

        expect(bodyOf($response))->not->toContain(BUDGET_SECRET_TITLE);
    });
});
