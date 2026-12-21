import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    PRIORITY_LABELS,
    REQUEST_PRIORITIES,
    REQUEST_STATUSES,
    STATUS_LABELS,
} from '@/types/service-request';

const ALL = 'all';

type Props = {
    search: string;
    status: string | null;
    priority: string | null;
    onSearchChange: (value: string) => void;
    onStatusChange: (value: string | null) => void;
    onPriorityChange: (value: string | null) => void;
};

export function ServiceRequestFilterFields({
    search,
    status,
    priority,
    onSearchChange,
    onStatusChange,
    onPriorityChange,
}: Props) {
    return (
        <>
            <Input
                type="search"
                value={search}
                onChange={(event) => onSearchChange(event.target.value)}
                placeholder="Search by title or description"
                aria-label="Search requests"
                maxLength={100}
                className="sm:max-w-xs"
            />

            <Select
                value={status ?? ALL}
                onValueChange={(value) =>
                    onStatusChange(value === ALL ? null : value)
                }
            >
                <SelectTrigger
                    aria-label="Filter by status"
                    className="sm:w-44"
                >
                    <SelectValue />
                </SelectTrigger>

                <SelectContent>
                    <SelectItem value={ALL}>All statuses</SelectItem>

                    {REQUEST_STATUSES.map((status) => (
                        <SelectItem key={status} value={status}>
                            {STATUS_LABELS[status]}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <Select
                value={priority ?? ALL}
                onValueChange={(value) =>
                    onPriorityChange(value === ALL ? null : value)
                }
            >
                <SelectTrigger
                    aria-label="Filter by priority"
                    className="sm:w-44"
                >
                    <SelectValue />
                </SelectTrigger>

                <SelectContent>
                    <SelectItem value={ALL}>All priorities</SelectItem>

                    {REQUEST_PRIORITIES.map((priority) => (
                        <SelectItem key={priority} value={priority}>
                            {PRIORITY_LABELS[priority]}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </>
    );
}
