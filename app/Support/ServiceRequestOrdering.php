<?php

namespace App\Support;

use App\Enums\RequestPriority;
use App\Enums\RequestStatus;
use App\Models\ServiceRequest;
use Illuminate\Database\Eloquent\Builder;

class ServiceRequestOrdering
{
    /**
     * Apply the selected ordering to a service request query.
     *
     * @param  Builder<ServiceRequest>  $query
     * @param  'title'|'status'|'priority'|'created_by'|'amount_usd'|'created_at'  $sort
     * @param  'asc'|'desc'  $direction
     * @return Builder<ServiceRequest>
     */
    public static function apply(
        Builder $query,
        string $sort,
        string $direction
    ): Builder {
        if ($sort === 'status' || $sort === 'priority') {
            $cases = $sort === 'status'
                ? RequestStatus::cases()
                : RequestPriority::cases();

            $conditions = [];
            $bindings = [];

            foreach ($cases as $position => $case) {
                $conditions[] = "WHEN ? THEN {$position}";
                $bindings[] = $case->value;
            }

            $expression = "CASE {$sort} "
                .implode(' ', $conditions)
                .' ELSE '.count($cases).' END';

            $query->orderByRaw(
                "{$expression} {$direction}",
                $bindings
            );
        } elseif ($sort === 'title') {
            $query->orderByRaw("LOWER(title) {$direction}");
        } elseif ($sort === 'created_by') {
            $query->orderByRaw(
                "COALESCE(
                    (SELECT LOWER(users.name)
                     FROM users
                     WHERE users.id = service_requests.user_id),
                    ?
                ) {$direction}",
                ['unknown user']
            );
        } else {
            $query->orderBy($sort, $direction);
        }

        return $query->orderByDesc('id');
    }
}
