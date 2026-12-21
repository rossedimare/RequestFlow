<?php

use App\Models\ServiceRequest;
use App\Models\User;

const CSV_BOM = "\xEF\xBB\xBF";

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * Parse a CSV export the way a spreadsheet would: semicolon separated, with
 * the UTF-8 byte order mark removed. The first row holds the headers.
 *
 * @return list<list<string|null>>
 */
function parseBudgetCsv(string $body): array
{
    if (str_starts_with($body, CSV_BOM)) {
        $body = substr($body, strlen(CSV_BOM));
    }

    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $body);
    rewind($handle);

    $rows = [];

    while (($row = fgetcsv($handle, null, ';', '"', '')) !== false) {
        $rows[] = $row;
    }

    fclose($handle);

    return $rows;
}

/**
 * The data rows of an export (everything after the header row).
 *
 * @return list<list<string|null>>
 */
function budgetCsvDataRows(string $body): array
{
    return array_slice(parseBudgetCsv($body), 1);
}

describe('file format', function () {
    test('it is a UTF-8 CSV download that must not be cached', function () {
        $this->travelTo('2026-12-19 10:30:45');
        createBudgetedRequest();

        $response = $this->get(route('budgets.exportCsv'))
            ->assertOk()
            ->assertDownload('budgets-2026-12-19_103045.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        expect(cacheDirectives($response))->toBe(['no-store', 'private']);
    });

    test('it starts with a UTF-8 byte order mark', function () {
        createBudgetedRequest();

        $body = bodyOf($this->get(route('budgets.exportCsv')));

        expect(substr($body, 0, 3))->toBe("\xEF\xBB\xBF");
        // Only one BOM, followed directly by the headers.
        expect(substr($body, 3, 5))->toBe('Title');
    });

    test('it has the expected headers separated by semicolons', function () {
        createBudgetedRequest();

        $body = bodyOf($this->get(route('budgets.exportCsv')));
        $rows = parseBudgetCsv($body);

        expect($rows[0])->toBe(['Title', 'Status', 'Priority', 'Original Budget (USD)', 'Created']);

        // A comma is a regular character in this format: every row has exactly five columns.
        foreach ($rows as $row) {
            expect($row)->toHaveCount(5);
        }
    });

    test('rows end with a Windows line break', function () {
        createBudgetedRequest(['title' => 'First']);
        createBudgetedRequest(['title' => 'Second']);

        $body = bodyOf($this->get(route('budgets.exportCsv')));

        expect(substr_count($body, "\r\n"))->toBe(3);
        expect(str_ends_with($body, "\r\n"))->toBeTrue();
    });

    test('it writes readable status and priority labels, plain amounts and ISO dates', function () {
        createBudgetedRequest([
            'title' => 'Replace router',
            'status' => 'in_progress',
            'priority' => 'urgent',
            'amount_usd' => '1250.50',
            'created_at' => '2026-03-15 18:30:00',
        ]);

        $body = bodyOf($this->get(route('budgets.exportCsv')));

        expect(budgetCsvDataRows($body))->toBe([
            ['Replace router', 'In progress', 'Urgent', '1250.50', '2026-03-15'],
        ]);
    });

    test('every status and priority has a readable label', function () {
        foreach (['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'] as $status => $label) {
            createBudgetedRequest(['title' => $status, 'status' => $status]);
        }

        foreach (['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent'] as $priority => $label) {
            createBudgetedRequest(['title' => $priority, 'priority' => $priority, 'status' => 'open']);
        }

        $rows = collect(budgetCsvDataRows(bodyOf($this->get(route('budgets.exportCsv')))))->keyBy(0);

        expect($rows['open'][1])->toBe('Open')
            ->and($rows['in_progress'][1])->toBe('In progress')
            ->and($rows['resolved'][1])->toBe('Resolved')
            ->and($rows['closed'][1])->toBe('Closed')
            ->and($rows['low'][2])->toBe('Low')
            ->and($rows['medium'][2])->toBe('Medium')
            ->and($rows['high'][2])->toBe('High')
            ->and($rows['urgent'][2])->toBe('Urgent');
    });

    test('amounts carry two decimals and no currency symbol or thousands separator', function () {
        createBudgetedRequest(['title' => 'small', 'amount_usd' => '0.05']);
        createBudgetedRequest(['title' => 'whole', 'amount_usd' => '1000']);
        createBudgetedRequest(['title' => 'big', 'amount_usd' => '999999999.99']);

        $rows = collect(budgetCsvDataRows(bodyOf($this->get(route('budgets.exportCsv')))))->keyBy(0);

        expect($rows['small'][3])->toBe('0.05')
            ->and($rows['whole'][3])->toBe('1000.00')
            ->and($rows['big'][3])->toBe('999999999.99');

        foreach ($rows as $row) {
            expect($row[3])->toMatch('/^\d+\.\d{2}$/');
        }
    });

    test('it does not export the converted amount or the target currency', function () {
        createBudgetedRequest(['amount_usd' => '250.00', 'target_currency' => 'EUR', 'converted_amount' => '225.00', 'exchange_rate_date' => '2026-12-03']);

        $body = bodyOf($this->get(route('budgets.exportCsv')));

        expect(budgetCsvDataRows($body)[0][3])->toBe('250.00');
        expect($body)->not->toContain('225')->not->toContain('EUR');
    });
});

describe('content', function () {
    test('it exports only requests with a budget above zero', function () {
        createBudgetedRequest(['title' => 'Budgeted']);
        ServiceRequest::factory()->create(['title' => 'No budget']);
        ServiceRequest::factory()->create(['title' => 'Zero budget', 'amount_usd' => '0.00']);

        $rows = budgetCsvDataRows(bodyOf($this->get(route('budgets.exportCsv'))));

        expect(array_column($rows, 0))->toBe(['Budgeted']);
    });

    test('it exports only the header row when nothing matches', function () {
        createBudgetedRequest(['status' => 'open']);

        $response = $this->get(route('budgets.exportCsv', ['status' => 'closed']))
            ->assertOk()
            ->assertDownload();

        $rows = parseBudgetCsv(bodyOf($response));

        expect($rows)->toBe([['Title', 'Status', 'Priority', 'Original Budget (USD)', 'Created']]);
    });

    test('it exports only the header row when there are no requests at all', function () {
        $body = bodyOf($this->get(route('budgets.exportCsv'))->assertOk());

        expect($body)->toStartWith(CSV_BOM.'Title;Status;Priority;')
            ->and(parseBudgetCsv($body))->toHaveCount(1);
    });

    test('it applies every filter', function () {
        createBudgetedRequest(['title' => 'Replace router', 'status' => 'open', 'priority' => 'high', 'created_at' => '2026-03-15 10:00:00', 'amount_usd' => '250.00']);
        createBudgetedRequest(['title' => 'Replace keyboard', 'status' => 'open', 'priority' => 'high', 'created_at' => '2026-03-15 10:00:00', 'amount_usd' => '250.00']);
        createBudgetedRequest(['title' => 'Replace router', 'status' => 'closed', 'priority' => 'high', 'created_at' => '2026-03-15 10:00:00', 'amount_usd' => '250.00']);
        createBudgetedRequest(['title' => 'Replace router', 'status' => 'open', 'priority' => 'low', 'created_at' => '2026-03-15 10:00:00', 'amount_usd' => '250.00']);
        createBudgetedRequest(['title' => 'Replace router', 'status' => 'open', 'priority' => 'high', 'created_at' => '2026-04-15 10:00:00', 'amount_usd' => '250.00']);
        createBudgetedRequest(['title' => 'Replace router', 'status' => 'open', 'priority' => 'high', 'created_at' => '2026-03-15 10:00:00', 'amount_usd' => '999.00']);

        $response = $this->get(route('budgets.exportCsv', [
            'search' => 'router',
            'status' => 'open',
            'priority' => 'high',
            'date_from' => '2026-03-01',
            'date_to' => '2026-03-31',
            'min_amount' => '100',
            'max_amount' => '500',
        ]));

        expect(budgetCsvDataRows(bodyOf($response)))->toBe([
            ['Replace router', 'Open', 'High', '250.00', '2026-03-15'],
        ]);
    });

    test('it exports every filtered record in one file, without pagination', function () {
        foreach (range(1, 40) as $position) {
            createBudgetedRequest([
                'title' => sprintf('Request %02d', $position),
                'status' => $position <= 30 ? 'open' : 'closed',
                'amount_usd' => number_format($position, 2, '.', ''),
            ]);
        }

        // Ignored: page=2 must not slice the export.
        $response = $this->get(route('budgets.exportCsv', ['status' => 'open', 'sort' => 'amount_usd', 'direction' => 'asc', 'page' => 2]));

        $titles = array_column(budgetCsvDataRows(bodyOf($response)), 0);

        expect($titles)->toHaveCount(30)
            ->and($titles[0])->toBe('Request 01')
            ->and($titles[29])->toBe('Request 30');
    });

    test('it exports in the default order, newest first', function () {
        $fixture = createBudgetSortFixture();

        $titles = array_column(budgetCsvDataRows(bodyOf($this->get(route('budgets.exportCsv')))), 0);

        expect($titles)->toBe(array_map(fn (string $label) => $fixture[$label]->title, ['A', 'D', 'B', 'C']));
    });

    test('it exports in the requested order', function (string $column, string $direction, array $labels) {
        $fixture = createBudgetSortFixture();

        $response = $this->get(route('budgets.exportCsv', ['sort' => $column, 'direction' => $direction]));

        expect(array_column(budgetCsvDataRows(bodyOf($response)), 0))
            ->toBe(array_map(fn (string $label) => $fixture[$label]->title, $labels));
    })->with('budget sort orders');

    test('equal values are exported by id, newest first', function () {
        $first = createBudgetedRequest(['title' => 'First', 'status' => 'open']);
        $second = createBudgetedRequest(['title' => 'Second', 'status' => 'open']);
        $third = createBudgetedRequest(['title' => 'Third', 'status' => 'open']);

        foreach (['asc', 'desc'] as $direction) {
            $response = $this->get(route('budgets.exportCsv', ['sort' => 'status', 'direction' => $direction]));

            expect(array_column(budgetCsvDataRows(bodyOf($response)), 0))->toBe(['Third', 'Second', 'First']);
        }
    });
});

describe('special characters', function () {
    test('titles with quotes, semicolons, commas and line breaks survive a round trip', function (string $title) {
        createBudgetedRequest(['title' => $title]);

        expect(budgetCsvDataRows(bodyOf($this->get(route('budgets.exportCsv'))))[0][0])->toBe($title);
    })->with([
        'double quotes' => ['The "big" router'],
        'a semicolon' => ['Router; switch'],
        'a comma' => ['Router, switch'],
        'quotes and semicolons together' => ['Say "hello"; then "bye"'],
        'a line break' => ["First line\nSecond line"],
        'a Windows line break' => ["First line\r\nSecond line"],
        'a leading quote' => ['"quoted" title'],
        'surrounding spaces' => ['  padded title  '],
    ]);

    test('quotes are doubled and fields with semicolons are enclosed', function () {
        createBudgetedRequest(['title' => 'Say "hello"; world']);

        $body = bodyOf($this->get(route('budgets.exportCsv')));

        expect($body)->toContain('"Say ""hello""; world"');
    });

    test('non-ASCII characters are written as UTF-8', function () {
        createBudgetedRequest(['title' => 'Café ☕ ünïcödé — 日本語']);

        $body = bodyOf($this->get(route('budgets.exportCsv')));

        expect($body)->toContain('Café ☕ ünïcödé — 日本語')
            ->and(mb_check_encoding($body, 'UTF-8'))->toBeTrue()
            ->and(budgetCsvDataRows($body)[0][0])->toBe('Café ☕ ünïcödé — 日本語');
    });
});

describe('formula injection', function () {
    test('titles that a spreadsheet could execute as a formula are neutralised', function (string $title) {
        createBudgetedRequest(['title' => $title]);

        $exported = budgetCsvDataRows(bodyOf($this->get(route('budgets.exportCsv'))))[0][0];

        expect($exported)->toBe("'".$title);
    })->with([
        'equals' => ['=SUM(1+1)'],
        'plus' => ['+1+1'],
        'minus' => ['-2+3'],
        'at sign' => ['@SUM(A1)'],
        'a DDE payload' => ['=cmd|\' /C calc\'!A0'],
        'a hyperlink formula' => ['=HYPERLINK("http://example.com";"click")'],
        'a leading tab' => ["\t=1+1"],
        'a leading line feed' => ["\n=1+1"],
        'a leading carriage return' => ["\r=1+1"],
        'leading spaces before the equals sign' => ['   =1+1'],
        'leading spaces before a plus sign' => [' +1'],
        'a full-width equals sign' => ['＝1+1'],
        'a full-width plus sign' => ['＋1+1'],
        'a full-width minus sign' => ['－1+1'],
        'a full-width at sign' => ['＠SUM(A1)'],
    ]);

    test('ordinary titles are left untouched', function (string $title) {
        createBudgetedRequest(['title' => $title]);

        expect(budgetCsvDataRows(bodyOf($this->get(route('budgets.exportCsv'))))[0][0])->toBe($title);
    })->with([
        'an equals sign in the middle' => ['Budget = 5k'],
        'a plus sign in the middle' => ['A+B plan'],
        'a hyphen in the middle' => ['Q1-Q2 plan'],
        'an email address' => ['Ask admin@example.com'],
        'an apostrophe' => ["Don't panic"],
        'a digit' => ['2026 plan'],
        'a plain word' => ['Router'],
    ]);

    test('the formula protection does not alter the other columns', function () {
        createBudgetedRequest(['title' => '=1+1', 'status' => 'in_progress', 'priority' => 'high', 'amount_usd' => '10.00', 'created_at' => '2026-03-15 10:00:00']);

        expect(budgetCsvDataRows(bodyOf($this->get(route('budgets.exportCsv'))))[0])
            ->toBe(["'=1+1", 'In progress', 'High', '10.00', '2026-03-15']);
    });
});

test('the export rejects invalid filters', function (array $query, string $field) {
    $this->from(route('budgets.index'))
        ->get(route('budgets.exportCsv', $query))
        ->assertRedirect(route('budgets.index'))
        ->assertSessionHasErrors($field);
})->with([
    'unknown priority' => [['priority' => 'critical'], 'priority'],
    'end date before the start date' => [['date_from' => '2026-03-10', 'date_to' => '2026-03-01'], 'date_to'],
    'maximum below the minimum' => [['min_amount' => '50', 'max_amount' => '10'], 'max_amount'],
    'unknown sort column' => [['sort' => 'created_by'], 'sort'],
]);
