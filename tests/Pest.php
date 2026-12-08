<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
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
