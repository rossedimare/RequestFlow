import { Badge } from '@/components/ui/badge';
import { STATUS_APPEARANCE } from '@/config/service-request-appearance';
import { cn } from '@/lib/utils';
import { STATUS_LABELS } from '@/types/service-request';
import type { RequestStatus } from '@/types/service-request';

export function StatusBadge({ status }: { status: RequestStatus }) {
    return (
        <Badge
            variant="outline"
            className={cn(STATUS_APPEARANCE[status].badgeClassName)}
        >
            {STATUS_LABELS[status]}
        </Badge>
    );
}
