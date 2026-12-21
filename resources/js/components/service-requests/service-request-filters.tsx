import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/service-requests';
import type {
    ServiceRequestFilters as Filters,
    ServiceRequestSort,
} from '@/types/service-request';
import { ServiceRequestFilterFields } from '@/components/service-requests/service-request-filter-fields';

const SEARCH_DEBOUNCE_MS = 300;

type Params = {
    search: string;
    status: string | null;
    priority: string | null;
    sort: ServiceRequestSort;
};

// Only non-empty filters are sent, while preserving the selected ordering.
function visit({ search, status, priority, sort }: Params) {
    const query: Record<string, string> = {
        sort: sort.column,
        direction: sort.direction,
    };

    if (search.trim() !== '') {
        query.search = search.trim();
    }

    if (status) {
        query.status = status;
    }

    if (priority) {
        query.priority = priority;
    }

    router.get(index.url(), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

type Props = {
    filters: Filters;
    sort: ServiceRequestSort;
};

export function ServiceRequestFilters({ filters, sort }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    // Debounced automatic search: wait until the user stops typing.
    // Re-running when filters or ordering change cancels a stale pending search.
    useEffect(() => {
        if (search.trim() === (filters.search ?? '')) {
            return;
        }

        const timeout = setTimeout(
            () =>
                visit({
                    search,
                    status: filters.status,
                    priority: filters.priority,
                    sort,
                }),
            SEARCH_DEBOUNCE_MS,
        );

        return () => clearTimeout(timeout);
    }, [search, filters.search, filters.status, filters.priority, sort]);

    const hasActiveFilters =
        search !== '' || filters.status !== null || filters.priority !== null;

    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
            <ServiceRequestFilterFields
                search={search}
                status={filters.status}
                priority={filters.priority}
                onSearchChange={setSearch}
                onStatusChange={(status) =>
                    visit({
                        search,
                        status,
                        priority: filters.priority,
                        sort,
                    })
                }
                onPriorityChange={(priority) =>
                    visit({
                        search,
                        status: filters.status,
                        priority,
                        sort,
                    })
                }
            />

            {hasActiveFilters && (
                <Button
                    variant="ghost"
                    onClick={() => {
                        setSearch('');

                        visit({
                            search: '',
                            status: null,
                            priority: null,
                            sort,
                        });
                    }}
                >
                    Clear filters
                </Button>
            )}
        </div>
    );
}
