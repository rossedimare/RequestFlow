import { Link } from '@inertiajs/react';
import { PriorityBadge } from '@/components/service-requests/priority-badge';
import { StatusBadge } from '@/components/service-requests/status-badge';
import { show } from '@/routes/service-requests';
import type {
    ServiceRequest,
    ServiceRequestSort,
    ServiceRequestSortColumn,
} from '@/types/service-request';
import { SortableTableHeader } from '@/components/service-requests/sortable-table-header';
import { dateFormat } from '@/lib/formatters';

type Props = {
    serviceRequests: ServiceRequest[];
    variant?: 'requests' | 'budgets';
    sort?: ServiceRequestSort;
    onSort?: (column: ServiceRequestSortColumn) => void;
    linkTitles?: boolean;
};

const localDateFormat = new Intl.DateTimeFormat('en-US', {
    dateStyle: 'medium',
});

const budgetFormat = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export function ServiceRequestTable({
    serviceRequests,
    variant = 'requests',
    sort,
    onSort,
    linkTitles = true,
}: Props) {
    const isBudgetView = variant === 'budgets';
    const createdDateFormat = isBudgetView ? dateFormat : localDateFormat;

    return (
        <div className="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
            <table className="w-full text-sm">
                <thead className="border-b bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <SortableTableHeader
                            label="Title"
                            column="title"
                            sort={sort}
                            onSort={onSort}
                        />

                        <SortableTableHeader
                            label="Status"
                            column="status"
                            sort={sort}
                            onSort={onSort}
                        />

                        <SortableTableHeader
                            label="Priority"
                            column="priority"
                            sort={sort}
                            onSort={onSort}
                        />

                        {isBudgetView ? (
                            <SortableTableHeader
                                label="Original Budget (USD)"
                                column="amount_usd"
                                sort={sort}
                                onSort={onSort}
                                align="right"
                            />
                        ) : (
                            <SortableTableHeader
                                label="Created by"
                                column="created_by"
                                sort={sort}
                                onSort={onSort}
                            />
                        )}

                        <SortableTableHeader
                            label="Created"
                            column="created_at"
                            sort={sort}
                            onSort={onSort}
                        />
                    </tr>
                </thead>

                <tbody className="divide-y">
                    {serviceRequests.map((serviceRequest) => (
                        <tr key={serviceRequest.id}>
                            <td className="px-4 py-3 font-medium">
                                {linkTitles ? (
                                    <Link
                                        href={show(serviceRequest.id)}
                                        className="hover:underline"
                                    >
                                        {serviceRequest.title}
                                    </Link>
                                ) : (
                                    serviceRequest.title
                                )}
                            </td>

                            <td className="px-4 py-3">
                                <StatusBadge status={serviceRequest.status} />
                            </td>

                            <td className="px-4 py-3">
                                <PriorityBadge
                                    priority={serviceRequest.priority}
                                />
                            </td>

                            {isBudgetView ? (
                                <td className="px-4 py-3 text-right font-medium whitespace-nowrap tabular-nums">
                                    {serviceRequest.amount_usd
                                        ? budgetFormat.format(
                                              Number(serviceRequest.amount_usd),
                                          )
                                        : '—'}
                                </td>
                            ) : (
                                <td className="px-4 py-3 text-muted-foreground">
                                    {serviceRequest.creator?.name ??
                                        'Unknown user'}
                                </td>
                            )}

                            <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                {createdDateFormat.format(
                                    new Date(serviceRequest.created_at),
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>

            {serviceRequests.length === 0 && (
                <p className="px-4 py-10 text-center text-sm text-muted-foreground">
                    No requests match your search or filters.
                </p>
            )}
        </div>
    );
}
