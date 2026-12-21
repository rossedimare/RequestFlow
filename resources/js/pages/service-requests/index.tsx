import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Pagination } from '@/components/service-requests/pagination';
import { ServiceRequestFilters } from '@/components/service-requests/service-request-filters';
import { ServiceRequestTable } from '@/components/service-requests/service-request-table';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/service-requests';
import type {
    Paginated,
    ServiceRequest,
    ServiceRequestFilters as Filters,
    ServiceRequestSort,
    ServiceRequestSortColumn,
} from '@/types/service-request';

type Props = {
    serviceRequests: Paginated<ServiceRequest>;
    filters: Filters;
    sort: ServiceRequestSort;
};

export default function ServiceRequestsIndex({
    serviceRequests,
    filters,
    sort,
}: Props) {
    function handleSort(column: ServiceRequestSortColumn) {
        const direction =
            sort.column === column && sort.direction === 'asc' ? 'desc' : 'asc';

        router.get(
            index().url,
            {
                ...filters,
                sort: column,
                direction,
            },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }
    return (
        <>
            <Head title="Requests" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Requests"
                        description="Internal requests shared by everyone on the team"
                    />

                    <Button asChild>
                        <Link
                            href={create()}
                            data-test="new-service-request-link"
                        >
                            New request
                        </Link>
                    </Button>
                </div>

                <ServiceRequestFilters filters={filters} sort={sort} />

                <ServiceRequestTable
                    serviceRequests={serviceRequests.data}
                    sort={sort}
                    onSort={handleSort}
                />

                <Pagination paginator={serviceRequests} />
            </div>
        </>
    );
}

ServiceRequestsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Requests',
            href: index(),
        },
    ],
};
