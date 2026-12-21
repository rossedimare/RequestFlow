import { Badge } from '@/components/ui/badge';
import { PRIORITY_APPEARANCE } from '@/config/service-request-appearance';
import { cn } from '@/lib/utils';
import { PRIORITY_LABELS } from '@/types/service-request';
import type { RequestPriority } from '@/types/service-request';

export function PriorityBadge({ priority }: { priority: RequestPriority }) {
    return (
        <Badge
            variant="outline"
            className={cn(PRIORITY_APPEARANCE[priority].badgeClassName)}
        >
            {PRIORITY_LABELS[priority]}
        </Badge>
    );
}
