<?php

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function budgetPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'New laptops',
        'description' => 'Two laptops for the design team.',
        'status' => 'open',
        'priority' => 'medium',
        'amount_usd' => '100.00',
        'target_currency' => 'EUR',
    ], $overrides);
}

/** A request that already has a stored conversion: USD 100.00 -> EUR 80.00. */
function convertedRequest(): ServiceRequest
{
    return ServiceRequest::factory()->create([
        'amount_usd' => '100.00',
        'target_currency' => 'EUR',
        'converted_amount' => '80.00',
        'exchange_rate_date' => '2026-11-01',
    ]);
}

function expectBudget(ServiceRequest $request, ?string $amount, ?string $currency, ?string $converted, ?string $date): void
{
    expect($request->amount_usd)->toBe($amount)
        ->and($request->target_currency)->toBe($currency)
        ->and($request->converted_amount)->toBe($converted)
        ->and($request->exchange_rate_date?->toDateString())->toBe($date);
}

function saveBudget(string $operation, array $payload): array
{
    if ($operation === 'create') {
        $response = test()->actingAs(User::factory()->create())
            ->post(route('service-requests.store'), $payload);

        return [$response, fn () => ServiceRequest::sole()];
    }

    $existing = ServiceRequest::factory()->create();
    $response = test()->actingAs($existing->creator)
        ->put(route('service-requests.update', $existing), $payload);

    return [$response, fn () => $existing->fresh()];
}

function rateRequestCount(): int
{
    return Http::recorded(fn (Request $request) => str_contains($request->url(), '/v2/rate/'))->count();
}

dataset('operations', ['create', 'update']);

dataset('rate failures', [
    'connection failure' => [fn () => Http::failedConnection()],
    'HTTP 404' => [fn () => Http::response([], 404)],
    'HTTP 500' => [fn () => Http::response([], 500)],
]);

describe('saving a budget', function () {
    test('a request can be saved without a budget', function (string $operation, array $budget) {
        fakeFrankfurter();
        $payload = array_diff_key(budgetPayload(), ['amount_usd' => 1, 'target_currency' => 1]) + $budget;

        [$response, $saved] = saveBudget($operation, $payload);

        $response->assertSessionHasNoErrors()->assertRedirect();
        expectBudget($saved(), null, null, null, null);
        expect(rateRequestCount())->toBe(0);
    })->with('operations')->with([
        'fields omitted' => [[]],
        'fields null' => [['amount_usd' => null, 'target_currency' => null]],
        'fields empty' => [['amount_usd' => '', 'target_currency' => '']],
    ]);

    test('a USD-only budget is saved without conversion', function (string $operation) {
        fakeFrankfurter();

        [$response, $saved] = saveBudget($operation, budgetPayload(['target_currency' => null]));

        $response->assertSessionHasNoErrors();
        expectBudget($saved(), '100.00', null, null, null);
        expect(rateRequestCount())->toBe(0);
    })->with('operations');

    test('a conversion is calculated, rounded and persisted with its rate date', function (string $operation) {
        fakeFrankfurter(Http::response(['date' => '2026-12-03', 'rate' => 0.91234]));

        [$response, $saved] = saveBudget($operation, budgetPayload(['amount_usd' => '123.45']));

        $response->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Request saved successfully.']);
        // 123.45 * 0.91234 = 112.628373
        expectBudget($saved(), '123.45', 'EUR', '112.63', '2026-12-03');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.frankfurter.dev/v2/rate/USD/EUR');
    })->with('operations');

    test('client-sent conversion values are ignored', function (string $operation) {
        fakeFrankfurter();

        [, $saved] = saveBudget($operation, budgetPayload([
            'converted_amount' => '999999',
            'exchange_rate_date' => '2000-01-01',
        ]));

        expectBudget($saved(), '100.00', 'EUR', '90.00', '2026-12-03');
    })->with('operations');

    test('a zero amount typed as "0" drops the currency and does not convert', function (string $operation) {
        fakeFrankfurter();

        [$response, $saved] = saveBudget($operation, budgetPayload(['amount_usd' => '0']));

        $response->assertSessionHasNoErrors();
        expectBudget($saved(), '0.00', null, null, null);
        expect(rateRequestCount())->toBe(0);
    })->with('operations');

    // The form does not ask for confirmation for any zero, so "0.00" should behave like "0".
    test('a zero amount typed as "0.00" behaves like "0"', function (string $operation) {
        fakeFrankfurter();

        [, $saved] = saveBudget($operation, budgetPayload(['amount_usd' => '0.00']));

        expectBudget($saved(), '0.00', null, null, null);
        expect(rateRequestCount())->toBe(0);
    })->with('operations');

    test('invalid budget input is rejected', function (string $operation, array $overrides, string $field) {
        fakeFrankfurter();
        $before = ServiceRequest::count();

        [$response] = saveBudget($operation, budgetPayload($overrides));

        $response->assertSessionHasErrors($field);
        expect(ServiceRequest::where('title', 'New laptops')->count())->toBe(0)
            ->and(rateRequestCount())->toBe(0);
    })->with('operations')->with([
        'currency without amount' => [['amount_usd' => null], 'amount_usd'],
        'negative amount' => [['amount_usd' => '-1'], 'amount_usd'],
        'non-numeric amount' => [['amount_usd' => 'abc'], 'amount_usd'],
        'unknown currency' => [['target_currency' => 'ZZZ'], 'target_currency'],
        'lowercase currency' => [['target_currency' => 'eur'], 'target_currency'],
        'non-currency asset' => [['target_currency' => 'XAU'], 'target_currency'],
        'form sentinel value' => [['target_currency' => 'NONE'], 'target_currency'],
    ]);
});

describe('changing a stored budget', function () {
    beforeEach(function () {
        $this->serviceRequest = convertedRequest();
        $this->actingAs($this->serviceRequest->creator);
    });

    test('changing the amount or currency recalculates the conversion', function (string $amount, string $currency, string $converted) {
        fakeFrankfurter();

        $this->put(route('service-requests.update', $this->serviceRequest), budgetPayload([
            'amount_usd' => $amount,
            'target_currency' => $currency,
        ]))->assertSessionHasNoErrors();

        expectBudget($this->serviceRequest->fresh(), $amount, $currency, $converted, '2026-12-03');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), "/v2/rate/USD/{$currency}"));
    })->with([
        'new amount' => ['200.00', 'EUR', '180.00'],
        'new currency' => ['100.00', 'GBP', '90.00'],
    ]);

    test('saving an unchanged budget refreshes the rate', function () {
        fakeFrankfurter();

        $this->put(route('service-requests.update', $this->serviceRequest), budgetPayload());

        expectBudget($this->serviceRequest->fresh(), '100.00', 'EUR', '90.00', '2026-12-03');
    });

    test('removing the budget or currency clears the conversion', function (?string $amount, ?string $currency, ?string $storedAmount) {
        fakeFrankfurter();

        $this->put(route('service-requests.update', $this->serviceRequest), budgetPayload([
            'amount_usd' => $amount,
            'target_currency' => $currency,
        ]))->assertSessionHasNoErrors();

        expectBudget($this->serviceRequest->fresh(), $storedAmount, null, null, null);
        expect(rateRequestCount())->toBe(0);
    })->with([
        'budget removed' => [null, null, null],
        'currency removed' => ['100.00', null, '100.00'],
    ]);

    test('an API failure keeps the previous conversion when the budget is unchanged', function (Closure $failure, string $amount) {
        fakeFrankfurter($failure());

        $this->put(route('service-requests.update', $this->serviceRequest), budgetPayload([
            'title' => 'Renamed',
            'amount_usd' => $amount,
        ]))
            ->assertRedirect(route('service-requests.show', $this->serviceRequest))
            ->assertInertiaFlash('toast', [
                'type' => 'warning',
                'message' => 'Request saved, but currency conversion could not be updated.',
            ]);

        expect($this->serviceRequest->fresh()->title)->toBe('Renamed');
        expectBudget($this->serviceRequest->fresh(), '100.00', 'EUR', '80.00', '2026-11-01');
    })->with('rate failures')->with(['same format' => '100.00', 'different format' => '100']);

    test('an API failure clears the outdated conversion when the budget changed', function (Closure $failure, string $amount, string $currency) {
        fakeFrankfurter($failure());

        $this->put(route('service-requests.update', $this->serviceRequest), budgetPayload([
            'amount_usd' => $amount,
            'target_currency' => $currency,
        ]))->assertInertiaFlash('toast.type', 'warning');

        expectBudget($this->serviceRequest->fresh(), $amount, $currency, null, null);
    })->with('rate failures')->with([
        'new amount' => ['200.00', 'EUR'],
        'new currency' => ['100.00', 'GBP'],
    ]);
});

describe('Frankfurter being unavailable', function () {
    test('a new request is still saved when the rate lookup fails', function (Closure $failure) {
        fakeFrankfurter($failure());

        [$response, $saved] = saveBudget('create', budgetPayload());

        $response->assertRedirect()->assertInertiaFlash('toast.type', 'warning');
        expectBudget($saved(), '100.00', 'EUR', null, null);
    })->with('rate failures');

    // A 200 response without a usable rate should be treated like any other failure.
    test('a malformed rate response does not crash the save', function () {
        fakeFrankfurter(Http::response(['unexpected' => true]));

        [$response, $saved] = saveBudget('create', budgetPayload());

        $response->assertRedirect();
        expectBudget($saved(), '100.00', 'EUR', null, null);
    });

    // The budget is optional, so a currency API outage must not block basic CRUD.
    test('a request without a budget can still be saved when the currency list fails', function (string $operation, Closure $failure) {
        fakeFrankfurter(currencies: $failure());

        [$response, $saved] = saveBudget($operation, budgetPayload(['amount_usd' => null, 'target_currency' => null]));

        $response->assertSessionHasNoErrors()->assertRedirect();
        expect($saved()->title)->toBe('New laptops');
    })->with('operations')->with('rate failures');

    test('the form pages still open when the currency list fails', function (string $page, Closure $failure) {
        fakeFrankfurter(currencies: $failure());
        $serviceRequest = convertedRequest();

        $this->actingAs($serviceRequest->creator)
            ->get($page === 'create'
                ? route('service-requests.create')
                : route('service-requests.edit', $serviceRequest))
            ->assertOk();
    })->with(['create', 'edit'])->with('rate failures');
});

describe('Inertia props', function () {
    test('the show page receives the budget fields without calling Frankfurter', function () {
        $serviceRequest = convertedRequest();

        $this->actingAs($serviceRequest->creator)
            ->get(route('service-requests.show', $serviceRequest))
            ->assertInertia(fn (Assert $page) => $page
                ->component('service-requests/show')
                ->where('serviceRequest.amount_usd', '100.00')
                ->where('serviceRequest.target_currency', 'EUR')
                ->where('serviceRequest.converted_amount', '80.00')
                ->where('serviceRequest.exchange_rate_date', fn (string $date) => str_starts_with($date, '2026-11-01')));

        Http::assertNothingSent();
    });

    test('the show page receives nulls for a request without a budget', function () {
        $serviceRequest = ServiceRequest::factory()->create();

        $this->actingAs($serviceRequest->creator)
            ->get(route('service-requests.show', $serviceRequest))
            ->assertInertia(fn (Assert $page) => $page
                ->where('serviceRequest.amount_usd', null)
                ->where('serviceRequest.target_currency', null)
                ->where('serviceRequest.converted_amount', null)
                ->where('serviceRequest.exchange_rate_date', null));
    });

    test('the edit page receives the budget fields and the filtered currencies', function () {
        fakeFrankfurter();
        $serviceRequest = convertedRequest();

        $this->actingAs($serviceRequest->creator)
            ->get(route('service-requests.edit', $serviceRequest))
            ->assertInertia(fn (Assert $page) => $page
                ->component('service-requests/edit')
                ->where('serviceRequest.amount_usd', '100.00')
                ->where('serviceRequest.target_currency', 'EUR')
                ->where('serviceRequest.converted_amount', '80.00')
                ->where('serviceRequest.exchange_rate_date', fn (string $date) => str_starts_with($date, '2026-11-01'))
                ->has('currencies', 2)
                ->where('currencies.0.iso_code', 'EUR')
                ->where('currencies.1.iso_code', 'GBP'));
    });

    test('the create page receives currencies and caches the list', function () {
        fakeFrankfurter();
        $this->actingAs(User::factory()->create());

        $this->get(route('service-requests.create'))
            ->assertInertia(fn (Assert $page) => $page->has('currencies', 2));
        $this->get(route('service-requests.create'))->assertOk();

        Http::assertSentCount(1);
    });
});

describe('authorization', function () {
    test('guests and non-creators never reach Frankfurter or change the budget', function (bool $signedIn) {
        $serviceRequest = convertedRequest();

        if ($signedIn) {
            $this->actingAs(User::factory()->create());
        }

        $update = $this->put(route('service-requests.update', $serviceRequest), budgetPayload(['amount_usd' => '5']));
        $edit = $this->get(route('service-requests.edit', $serviceRequest));

        foreach ([$update, $edit] as $response) {
            $signedIn ? $response->assertForbidden() : $response->assertRedirect(route('login'));
        }

        expectBudget($serviceRequest->fresh(), '100.00', 'EUR', '80.00', '2026-11-01');
        Http::assertNothingSent();
    })->with(['guest' => false, 'non-creator' => true]);
});

describe('validation and Frankfurter calls', function () {
    test('saving without a budget does not call Frankfurter at all', function (string $operation) {
        fakeFrankfurter();

        [$response] = saveBudget($operation, budgetPayload(['amount_usd' => null, 'target_currency' => null]));

        $response->assertSessionHasNoErrors();
        Http::assertNothingSent();
    })->with('operations');

    test('a badly formatted currency is rejected without calling Frankfurter', function (string $operation, mixed $currency) {
        fakeFrankfurter();

        [$response] = saveBudget($operation, budgetPayload(['target_currency' => $currency]));

        $response->assertSessionHasErrors('target_currency');
        Http::assertNothingSent();
    })->with('operations')->with([
        'too short' => ['EU'],
        'too long' => ['EURO'],
        'integer' => [123],
        'array' => [['EUR']],
    ]);

    test('a failing or invalid currency list is a validation error and nothing is saved', function (string $operation, Closure $currencies) {
        fakeFrankfurter(currencies: $currencies());

        [$response] = saveBudget($operation, budgetPayload());

        $response->assertSessionHasErrors([
            'target_currency' => 'Unable to validate the currency at this time. Please try again later.',
        ]);
        expect(ServiceRequest::where('title', 'New laptops')->exists())->toBeFalse()
            ->and(rateRequestCount())->toBe(0);
    })->with('operations')->with([
        'connection failure' => [fn () => Http::failedConnection()],
        'HTTP 500' => [fn () => Http::response([], 500)],
        'empty list' => [fn () => Http::response([])],
        'not a list' => [fn () => Http::response(['message' => 'maintenance'])],
        'invalid entry' => [fn () => Http::response([['type' => 'currency', 'iso_code' => 'EUR']])],
    ]);

    test('an amount outside the allowed format or range is rejected', function (string $operation, string $amount) {
        fakeFrankfurter();

        [$response] = saveBudget($operation, budgetPayload(['amount_usd' => $amount, 'target_currency' => null]));

        $response->assertSessionHasErrors('amount_usd');
        expect(ServiceRequest::where('title', 'New laptops')->exists())->toBeFalse();
        Http::assertNothingSent();
    })->with('operations')->with([
        'negative decimal' => ['-0.01'],
        'three decimals' => ['10.005'],
        'just above the maximum' => ['1000000000.00'],
        'far above the maximum' => ['99999999999999999'],
    ]);

    test('boundary amounts are accepted', function (string $operation, string $amount, string $stored) {
        fakeFrankfurter();

        [$response, $saved] = saveBudget($operation, budgetPayload(['amount_usd' => $amount, 'target_currency' => null]));

        $response->assertSessionHasNoErrors();
        expect($saved()->amount_usd)->toBe($stored);
    })->with('operations')->with([
        'smallest positive' => ['0.01', '0.01'],
        'one decimal' => ['10.5', '10.50'],
        'maximum' => ['999999999.99', '999999999.99'],
    ]);

    test('every representation of zero drops the currency without a rate lookup', function (string $operation, mixed $zero) {
        fakeFrankfurter();

        [$response, $saved] = saveBudget($operation, budgetPayload(['amount_usd' => $zero]));

        $response->assertSessionHasNoErrors();
        expectBudget($saved(), '0.00', null, null, null);
        expect(rateRequestCount())->toBe(0);
    })->with('operations')->with([
        'integer' => [0],
        'float' => [0.0],
        'one decimal string' => ['0.0'],
    ]);
});

describe('partial budget updates', function () {
    beforeEach(function () {
        $this->serviceRequest = convertedRequest();
        $this->actingAs($this->serviceRequest->creator);

        // Send the required non-budget fields plus only the given budget fields.
        $this->updateBudget = fn (array $budget) => $this->put(
            route('service-requests.update', $this->serviceRequest),
            array_diff_key(budgetPayload(), ['amount_usd' => 1, 'target_currency' => 1]) + $budget,
        );
    });

    test('omitting both fields keeps the whole budget without calling Frankfurter', function () {
        fakeFrankfurter();

        ($this->updateBudget)([])->assertSessionHasNoErrors();

        expect($this->serviceRequest->fresh()->title)->toBe('New laptops');
        expectBudget($this->serviceRequest->fresh(), '100.00', 'EUR', '80.00', '2026-11-01');
        Http::assertNothingSent();
    });

    test('sending only the amount keeps the currency and recalculates', function () {
        fakeFrankfurter();

        ($this->updateBudget)(['amount_usd' => '200'])->assertSessionHasNoErrors();

        expectBudget($this->serviceRequest->fresh(), '200.00', 'EUR', '180.00', '2026-12-03');
    });

    test('sending only the currency keeps the amount and recalculates', function () {
        fakeFrankfurter();

        ($this->updateBudget)(['target_currency' => 'GBP'])->assertSessionHasNoErrors();

        expectBudget($this->serviceRequest->fresh(), '100.00', 'GBP', '90.00', '2026-12-03');
    });

    test('a null or empty amount on its own removes the whole budget', function (?string $amount) {
        fakeFrankfurter();

        ($this->updateBudget)(['amount_usd' => $amount])->assertSessionHasNoErrors();

        expectBudget($this->serviceRequest->fresh(), null, null, null, null);
        Http::assertNothingSent();
    })->with(['null' => [null], 'empty string' => ['']]);

    test('a null currency on its own keeps the amount and removes the conversion', function () {
        fakeFrankfurter();

        ($this->updateBudget)(['target_currency' => null])->assertSessionHasNoErrors();

        expectBudget($this->serviceRequest->fresh(), '100.00', null, null, null);
        Http::assertNothingSent();
    });

    test('a zero amount on its own removes the currency and conversion', function (mixed $zero) {
        fakeFrankfurter();

        ($this->updateBudget)(['amount_usd' => $zero])->assertSessionHasNoErrors();

        expectBudget($this->serviceRequest->fresh(), '0.00', null, null, null);
        Http::assertNothingSent();
    })->with(['integer' => [0], 'string' => ['0'], 'decimals' => ['0.00']]);

    test('an invalid amount on its own changes nothing', function () {
        fakeFrankfurter();

        ($this->updateBudget)(['amount_usd' => 'abc'])->assertSessionHasErrors('amount_usd');

        expectBudget($this->serviceRequest->fresh(), '100.00', 'EUR', '80.00', '2026-11-01');
        expect(rateRequestCount())->toBe(0);
    });

    test('sending only a currency requires a stored amount', function () {
        fakeFrankfurter();
        $this->serviceRequest->update([
            'amount_usd' => null, 'target_currency' => null,
            'converted_amount' => null, 'exchange_rate_date' => null,
        ]);

        ($this->updateBudget)(['target_currency' => 'EUR'])->assertSessionHasErrors('amount_usd');

        expectBudget($this->serviceRequest->fresh(), null, null, null, null);
    });

    test('equal numeric formats count as unchanged when the rate lookup fails', function (mixed $amount) {
        fakeFrankfurter(Http::response([], 500));

        ($this->updateBudget)(['amount_usd' => $amount])->assertInertiaFlash('toast.type', 'warning');

        expectBudget($this->serviceRequest->fresh(), '100.00', 'EUR', '80.00', '2026-11-01');
    })->with(['integer' => [100], 'float' => [100.0], 'one decimal' => ['100.0']]);
});

describe('invalid Frankfurter data', function () {
    test('an unusable rate response saves the request with a warning and no conversion', function (array $body) {
        fakeFrankfurter(Http::response($body));

        [$response, $saved] = saveBudget('create', budgetPayload());

        $response->assertRedirect()->assertInertiaFlash('toast.type', 'warning');
        expectBudget($saved(), '100.00', 'EUR', null, null);
    })->with([
        'zero rate' => [['rate' => 0, 'date' => '2026-12-03']],
        'negative rate' => [['rate' => -1, 'date' => '2026-12-03']],
        'non-numeric rate' => [['rate' => 'abc', 'date' => '2026-12-03']],
        'missing date' => [['rate' => 0.9]],
        'impossible date' => [['rate' => 0.9, 'date' => '2026-02-30']],
        'converted amount too large' => [['rate' => 1e15, 'date' => '2026-12-03']],
    ]);

    test('the form pages report whether currencies are available', function (string $page, bool $available) {
        fakeFrankfurter(currencies: $available ? null : Http::response([]));
        $serviceRequest = convertedRequest();

        $this->actingAs($serviceRequest->creator)
            ->get($page === 'create'
                ? route('service-requests.create')
                : route('service-requests.edit', $serviceRequest))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('currenciesAvailable', $available)
                ->has('currencies', $available ? 2 : 0));
    })->with(['create', 'edit'])->with(['available' => true, 'unavailable' => false]);
});

describe('further invalid rate responses', function () {
    test('they save the request with a warning and no conversion', function (Closure $response) {
        fakeFrankfurter($response());

        [$result, $saved] = saveBudget('create', budgetPayload());

        $result->assertRedirect()->assertInertiaFlash('toast.type', 'warning');
        expectBudget($saved(), '100.00', 'EUR', null, null);
    })->with([
        'missing rate' => [fn () => Http::response(['date' => '2026-12-03'])],
        'null rate' => [fn () => Http::response(['rate' => null, 'date' => '2026-12-03'])],
        'infinite rate' => [fn () => Http::response(['rate' => '1e999', 'date' => '2026-12-03'])],
        'non-JSON body' => [fn () => Http::response('<html>maintenance</html>')],
        'scalar JSON body' => [fn () => Http::response('5')],
        'empty date' => [fn () => Http::response(['rate' => 0.9, 'date' => ''])],
        'non-string date' => [fn () => Http::response(['rate' => 0.9, 'date' => 20261203])],
        'wrong date format' => [fn () => Http::response(['rate' => 0.9, 'date' => '03/12/2026'])],
        'date with time' => [fn () => Http::response(['rate' => 0.9, 'date' => '2026-12-03T00:00:00Z'])],
        'impossible month' => [fn () => Http::response(['rate' => 0.9, 'date' => '2026-13-01'])],
    ]);

    test('on update they keep an unchanged conversion and clear a changed one', function (array $body, string $amount, ?string $converted, ?string $date) {
        fakeFrankfurter(Http::response($body));
        $serviceRequest = convertedRequest();

        $this->actingAs($serviceRequest->creator)
            ->put(route('service-requests.update', $serviceRequest), budgetPayload(['amount_usd' => $amount]))
            ->assertInertiaFlash('toast.type', 'warning');

        expectBudget($serviceRequest->fresh(), $amount, 'EUR', $converted, $date);
    })->with([
        'invalid rate' => [['rate' => 0, 'date' => '2026-12-03']],
        'overflow' => [['rate' => 1e15, 'date' => '2026-12-03']],
    ])->with([
        'unchanged' => ['100.00', '80.00', '2026-11-01'],
        'changed' => ['200.00', null, null],
    ]);
});

dataset('invalid currency lists', [
    'non-JSON body' => [fn () => Http::response('<html>maintenance</html>')],
    'empty list' => [fn () => Http::response([])],
    'only non-currency items' => [fn () => Http::response([['iso_code' => 'XAU', 'name' => 'Gold', 'type' => 'metal']])],
    'entry is not an object' => [fn () => Http::response(['EUR'])],
    'missing type' => [fn () => Http::response([['iso_code' => 'EUR', 'name' => 'Euro']])],
    'missing iso_code' => [fn () => Http::response([['name' => 'Euro', 'type' => 'currency']])],
    'invalid iso_code' => [fn () => Http::response([['iso_code' => 'eur', 'name' => 'Euro', 'type' => 'currency']])],
    'missing name' => [fn () => Http::response([['iso_code' => 'EUR', 'type' => 'currency']])],
    'blank name' => [fn () => Http::response([['iso_code' => 'EUR', 'name' => ' ', 'type' => 'currency']])],
    'non-string symbol' => [fn () => Http::response([['iso_code' => 'EUR', 'name' => 'Euro', 'symbol' => 1, 'type' => 'currency']])],
]);

describe('currency list handling', function () {
    test('the symbol is optional', function () {
        fakeFrankfurter(currencies: Http::response([['iso_code' => 'EUR', 'name' => 'Euro', 'type' => 'currency']]));

        $this->actingAs(User::factory()->create())
            ->get(route('service-requests.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('currenciesAvailable', true)
                ->where('currencies.0.symbol', null));
    });

    test('both form pages report an API failure as unavailable', function (string $page, Closure $failure) {
        fakeFrankfurter(currencies: $failure());
        $serviceRequest = convertedRequest();

        $this->actingAs($serviceRequest->creator)
            ->get($page === 'create'
                ? route('service-requests.create')
                : route('service-requests.edit', $serviceRequest))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('currenciesAvailable', false)
                ->has('currencies', 0));
    })->with(['create', 'edit'])->with('rate failures');

    // First response is bad, second is good: the second visit must ask again.
    test('a failed or invalid list is reported as unavailable and not cached', function (Closure $bad) {
        fakeFrankfurter(currencies: Http::sequence()
            ->pushResponse($bad())
            ->push([['iso_code' => 'EUR', 'name' => 'Euro', 'type' => 'currency']]));
        $this->actingAs(User::factory()->create());

        $this->get(route('service-requests.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currenciesAvailable', false)
                ->has('currencies', 0));
        $this->get(route('service-requests.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('currenciesAvailable', true)
                ->has('currencies', 1));

        Http::assertSentCount(2);
    })->with('invalid currency lists');

    test('an HTTP error is not cached', function () {
        fakeFrankfurter(currencies: Http::sequence()
            ->pushStatus(500)
            ->push([['iso_code' => 'EUR', 'name' => 'Euro', 'type' => 'currency']]));
        $this->actingAs(User::factory()->create());

        $this->get(route('service-requests.create'))
            ->assertInertia(fn (Assert $page) => $page->where('currenciesAvailable', false));
        $this->get(route('service-requests.create'))
            ->assertInertia(fn (Assert $page) => $page->where('currenciesAvailable', true));

        Http::assertSentCount(2);
    });

    test('the cached list is shared by the pages and validation, then expires after a day', function () {
        $this->freezeTime();
        fakeFrankfurter();
        $serviceRequest = convertedRequest();
        $this->actingAs($serviceRequest->creator);
        $listRequests = fn () => Http::recorded(
            fn (Request $request) => str_ends_with($request->url(), '/v2/currencies'),
        )->count();

        $this->get(route('service-requests.create'))->assertOk();
        $this->get(route('service-requests.edit', $serviceRequest))->assertOk();
        $this->put(route('service-requests.update', $serviceRequest), budgetPayload())
            ->assertSessionHasNoErrors();
        expect($listRequests())->toBe(1);

        $this->travel(23)->hours();
        $this->get(route('service-requests.create'))->assertOk();
        expect($listRequests())->toBe(1);

        $this->travel(61)->minutes();
        $this->get(route('service-requests.create'))->assertOk();
        expect($listRequests())->toBe(2);
    });

    test('omitting both budget fields during an outage preserves the budget', function (Closure $failure) {
        fakeFrankfurter($failure(), $failure());
        $serviceRequest = convertedRequest();
        $payload = array_diff_key(budgetPayload(), ['amount_usd' => 1, 'target_currency' => 1]);

        $this->actingAs($serviceRequest->creator)
            ->put(route('service-requests.update', $serviceRequest), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('service-requests.show', $serviceRequest))
            ->assertInertiaFlash('toast.type', 'success');

        expect($serviceRequest->fresh()->title)->toBe('New laptops');
        expectBudget($serviceRequest->fresh(), '100.00', 'EUR', '80.00', '2026-11-01');
        Http::assertNothingSent();
    })->with('rate failures');
});

function listRequestCount(): int
{
    return Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/v2/currencies'))->count();
}

describe('keeping the stored currency', function () {
    beforeEach(function () {
        $this->serviceRequest = convertedRequest();
        $this->actingAs($this->serviceRequest->creator);
        $this->save = fn (array $overrides = []) => $this->put(
            route('service-requests.update', $this->serviceRequest),
            budgetPayload($overrides),
        );
    });

    test('it skips the currency list but still fetches the rate', function () {
        fakeFrankfurter();

        ($this->save)()->assertSessionHasNoErrors();

        expect(listRequestCount())->toBe(0)
            ->and(rateRequestCount())->toBe(1);
        expectBudget($this->serviceRequest->fresh(), '100.00', 'EUR', '90.00', '2026-12-03');
    });

    test('a total outage still saves a new title and keeps the conversion with a warning', function (Closure $failure) {
        fakeFrankfurter($failure(), $failure());

        ($this->save)(['title' => 'Renamed'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('service-requests.show', $this->serviceRequest))
            ->assertInertiaFlash('toast.type', 'warning');

        expect($this->serviceRequest->fresh()->title)->toBe('Renamed')
            ->and(listRequestCount())->toBe(0);
        expectBudget($this->serviceRequest->fresh(), '100.00', 'EUR', '80.00', '2026-11-01');
    })->with('rate failures');

    test('a total outage still saves a new amount and clears the old conversion', function (Closure $failure, bool $sendCurrency) {
        fakeFrankfurter($failure(), $failure());
        $payload = budgetPayload(['amount_usd' => '200.00']);

        if (! $sendCurrency) {
            unset($payload['target_currency']);
        }

        $this->put(route('service-requests.update', $this->serviceRequest), $payload)
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'warning');

        expect(listRequestCount())->toBe(0);
        expectBudget($this->serviceRequest->fresh(), '200.00', 'EUR', null, null);
    })->with('rate failures')->with(['currency sent' => true, 'currency omitted' => false]);

    test('a different currency is still checked against the list', function () {
        fakeFrankfurter();

        ($this->save)(['target_currency' => 'ZZZ'])->assertSessionHasErrors('target_currency');

        expect(listRequestCount())->toBe(1)
            ->and(rateRequestCount())->toBe(0);
        expectBudget($this->serviceRequest->fresh(), '100.00', 'EUR', '80.00', '2026-11-01');
    });

    test('a different currency cannot be saved while the list is down', function (Closure $failure) {
        fakeFrankfurter(currencies: $failure());

        ($this->save)(['target_currency' => 'GBP'])->assertSessionHasErrors('target_currency');

        expect(rateRequestCount())->toBe(0);
        expectBudget($this->serviceRequest->fresh(), '100.00', 'EUR', '80.00', '2026-11-01');
    })->with('rate failures');

    test('a stored currency that is no longer listed can be kept', function () {
        // BRL is not in the faked currency list.
        $this->serviceRequest->update(['target_currency' => 'BRL']);
        fakeFrankfurter();

        ($this->save)(['target_currency' => 'BRL'])->assertSessionHasNoErrors();

        expect(listRequestCount())->toBe(0);
        expectBudget($this->serviceRequest->fresh(), '100.00', 'BRL', '90.00', '2026-12-03');
    });

    test('an unlisted stored currency with no rate keeps its previous conversion', function () {
        $this->serviceRequest->update(['target_currency' => 'BRL']);
        fakeFrankfurter(Http::response([], 404));

        ($this->save)(['target_currency' => 'BRL'])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'warning');

        expectBudget($this->serviceRequest->fresh(), '100.00', 'BRL', '80.00', '2026-11-01');
    });
});

test('creating with a currency consults the list before the rate', function () {
    fakeFrankfurter();

    saveBudget('create', budgetPayload());

    expect(listRequestCount())->toBe(1)
        ->and(rateRequestCount())->toBe(1);
});
