<?php

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // Safety net: any HTTP request a test has not faked throws instead of leaving the machine.
    ->beforeEach(function () {
        config(['inertia.ssr.enabled' => false]);
        Http::preventStrayRequests();
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Fake both Frankfurter endpoints. Pass $rate to replace the rate endpoint's
 * behaviour (an error response, a failed connection, ...).
 */
function fakeFrankfurter(mixed $rate = null, mixed $currencies = null): void
{
    Http::fake([
        'api.frankfurter.dev/v2/currencies' => $currencies ?? Http::response([
            ['iso_code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'type' => 'currency'],
            ['iso_code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'type' => 'currency'],
            ['iso_code' => 'XAU', 'name' => 'Gold', 'symbol' => null, 'type' => 'metal'],
        ]),
        'api.frankfurter.dev/v2/rate/*' => $rate ?? Http::response([
            'date' => '2026-12-03',
            'base' => 'USD',
            'quote' => 'EUR',
            'rate' => 0.9,
        ]),
    ]);
}

/**
 * Create a service request with a positive USD budget. Override 'amount_usd'
 * with null or '0.00' to build requests that Budgets must ignore.
 *
 * @param  array<string, mixed>  $attributes
 */
function createBudgetedRequest(array $attributes = []): ServiceRequest
{
    return ServiceRequest::factory()->create(['amount_usd' => '100.00', ...$attributes]);
}

/**
 * Four budgeted requests whose values differ in every sortable column, so each
 * column has exactly one expected order. The keys are labels (A-D) that the
 * 'budget sort orders' datasets use to describe that order.
 *
 *        title    status       priority  amount    created     creator
 *   A    banana   closed       low       300.00    2026-01-04  Mallory
 *   B    Apple    open         urgent    50.00     2026-01-02  alice
 *   C    cherry   resolved     medium    1000.00   2026-01-01  Bob
 *   D    Date     in_progress  high      7.50      2026-01-03  (deleted user)
 *
 * @return array<string, ServiceRequest>
 */
function createBudgetSortFixture(): array
{
    $make = fn (?string $creator, array $attributes): ServiceRequest => createBudgetedRequest([
        'user_id' => $creator === null ? null : User::factory()->create(['name' => $creator]),
        ...$attributes,
    ]);

    return [
        'A' => $make('Mallory', ['title' => 'banana', 'status' => 'closed', 'priority' => 'low', 'amount_usd' => '300.00', 'created_at' => '2026-01-04 09:00:00']),
        'B' => $make('alice', ['title' => 'Apple', 'status' => 'open', 'priority' => 'urgent', 'amount_usd' => '50.00', 'created_at' => '2026-01-02 09:00:00']),
        'C' => $make('Bob', ['title' => 'cherry', 'status' => 'resolved', 'priority' => 'medium', 'amount_usd' => '1000.00', 'created_at' => '2026-01-01 09:00:00']),
        'D' => $make(null, ['title' => 'Date', 'status' => 'in_progress', 'priority' => 'high', 'amount_usd' => '7.50', 'created_at' => '2026-01-03 09:00:00']),
    ];
}

/**
 * Inertia's where() callback that matches a list of rows by id. Rows are
 * compared as a set unless $ordered is true.
 *
 * @param  list<int>  $expected
 */
function hasIds(array $expected, bool $ordered = false): Closure
{
    return function (mixed $rows) use ($expected, $ordered): bool {
        $actual = collect($rows)->pluck('id')->all();

        if (! $ordered) {
            sort($actual);
            sort($expected);
        }

        return $actual === $expected;
    };
}

/**
 * Inertia's where() callback that compares a money amount numerically, so the
 * tests do not depend on how each database formats SUM() and AVG().
 */
function sameMoney(float|int|string $expected): Closure
{
    return fn (mixed $actual): bool => abs((float) $actual - (float) $expected) < 0.005;
}

/**
 * The props of an Inertia response, for comparing them with a JSON response.
 *
 * @param  TestResponse<Response>  $response
 * @return array<string, mixed>
 */
function inertiaProps(TestResponse $response): array
{
    return AssertableInertia::fromTestResponse($response)->toArray()['props'];
}

/**
 * The full body of a response, including a streamed one such as a CSV download.
 *
 * @param  TestResponse<Response>  $response
 */
function bodyOf(TestResponse $response): string
{
    return $response->baseResponse instanceof StreamedResponse
        ? $response->streamedContent()
        : (string) $response->getContent();
}

/**
 * The Cache-Control directives of a response, sorted. Symfony normalises the
 * header, so the tests compare directives instead of the raw string.
 *
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function cacheDirectives(TestResponse $response): array
{
    $directives = array_map('trim', explode(',', (string) $response->headers->get('Cache-Control')));
    sort($directives);

    return $directives;
}
