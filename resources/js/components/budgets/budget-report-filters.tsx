import { ArrowDownWideNarrow, ListFilter } from 'lucide-react';
import { formatBudgetCurrency } from '@/lib/formatters';
import type { BudgetFilters } from '@/types/budget';
import { PRIORITY_LABELS, STATUS_LABELS } from '@/types/service-request';
import type {
    ServiceRequestSort,
    ServiceRequestSortColumn,
} from '@/types/service-request';

type Props = {
    filters: BudgetFilters;
    sort: ServiceRequestSort;
};

const SORT_LABELS: Record<ServiceRequestSortColumn, string> = {
    title: 'Title',
    status: 'Status',
    priority: 'Priority',
    created_by: 'Created by',
    amount_usd: 'Original Budget',
    created_at: 'Created',
};

export function BudgetReportFilters({ filters, sort }: Props) {
    const appliedFilters: { label: string; value: string }[] = [];

    if (filters.search) {
        appliedFilters.push({
            label: 'Search',
            value: filters.search,
        });
    }

    if (filters.status) {
        appliedFilters.push({
            label: 'Status',
            value: STATUS_LABELS[filters.status],
        });
    }

    if (filters.priority) {
        appliedFilters.push({
            label: 'Priority',
            value: PRIORITY_LABELS[filters.priority],
        });
    }

    if (filters.date_from) {
        appliedFilters.push({
            label: 'Date from',
            value: filters.date_from,
        });
    }

    if (filters.date_to) {
        appliedFilters.push({
            label: 'Date to',
            value: filters.date_to,
        });
    }

    if (filters.min_amount != null) {
        appliedFilters.push({
            label: 'Min. budget',
            value: formatBudgetCurrency(String(filters.min_amount)),
        });
    }

    if (filters.max_amount != null) {
        appliedFilters.push({
            label: 'Max. budget',
            value: formatBudgetCurrency(String(filters.max_amount)),
        });
    }

    return (
        <div className="budget-report-filters flex flex-col gap-4 rounded-xl border p-4">
            <div className="budget-report-filters-heading flex items-center gap-2">
                <ListFilter className="size-4 text-muted-foreground" />

                <h2 className="text-sm font-semibold">Applied Filters</h2>
            </div>

            {appliedFilters.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No filters applied.
                </p>
            ) : (
                <div className="budget-report-filters-grid grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {appliedFilters.map((filter) => (
                        <div key={filter.label} className="flex flex-col gap-1">
                            <p className="text-xs text-muted-foreground">
                                {filter.label}
                            </p>

                            <p className="text-sm font-medium wrap-break-word">
                                {filter.value}
                            </p>
                        </div>
                    ))}
                </div>
            )}

            <div className="flex items-center gap-2 border-t pt-3 text-sm">
                <ArrowDownWideNarrow className="size-4 text-muted-foreground" />

                <span>
                    Sorted by: {SORT_LABELS[sort.column]} (
                    {sort.direction === 'asc' ? 'Ascending' : 'Descending'})
                </span>
            </div>
        </div>
    );
}
