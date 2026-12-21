import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import type {
    ServiceRequestSort,
    ServiceRequestSortColumn,
} from '@/types/service-request';

type Props = {
    label: string;
    column: ServiceRequestSortColumn;
    sort?: ServiceRequestSort;
    onSort?: (column: ServiceRequestSortColumn) => void;
    align?: 'left' | 'right';
};

export function SortableTableHeader({
    label,
    column,
    sort,
    onSort,
    align = 'left',
}: Props) {
    const isActive = sort?.column === column;

    const Icon = isActive
        ? sort.direction === 'asc'
            ? ArrowUp
            : ArrowDown
        : ArrowUpDown;

    return (
        <th
            className={`px-4 py-3 font-medium ${
                align === 'right' ? 'text-right' : 'text-left'
            }`}
            aria-sort={
                isActive
                    ? sort.direction === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : undefined
            }
        >
            {sort && onSort ? (
                <button
                    type="button"
                    className="inline-flex cursor-pointer items-center gap-2 hover:text-foreground"
                    onClick={() => onSort(column)}
                >
                    {label}

                    <Icon className="size-3.5 shrink-0" aria-hidden="true" />
                </button>
            ) : (
                label
            )}
        </th>
    );
}
