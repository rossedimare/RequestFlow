<?php

/*
|--------------------------------------------------------------------------
| Sort orders for createBudgetSortFixture()
|--------------------------------------------------------------------------
|
| Each entry is [column, direction, expected labels]. The ascending order of
| status and priority follows the enum case order (ServiceRequestOrdering), not
| the alphabet, and the title and creator orders ignore letter case.
|
*/

$budgetAscending = [
    'title' => ['B', 'A', 'C', 'D'],
    'status' => ['B', 'D', 'C', 'A'],
    'priority' => ['A', 'C', 'D', 'B'],
    'amount_usd' => ['D', 'B', 'A', 'C'],
    'created_at' => ['C', 'B', 'D', 'A'],
];

// The service request list also sorts by creator (a deleted creator counts as "unknown user")
// but has no amount column.
$serviceRequestAscending = [
    'title' => $budgetAscending['title'],
    'status' => $budgetAscending['status'],
    'priority' => $budgetAscending['priority'],
    'created_at' => $budgetAscending['created_at'],
    'created_by' => ['B', 'C', 'A', 'D'],
];

$expand = function (array $ascending): array {
    $datasets = [];

    foreach ($ascending as $column => $order) {
        $datasets["{$column} ascending"] = [$column, 'asc', $order];
        $datasets["{$column} descending"] = [$column, 'desc', array_reverse($order)];
    }

    return $datasets;
};

dataset('budget sort orders', $expand($budgetAscending));
dataset('service request sort orders', $expand($serviceRequestAscending));
