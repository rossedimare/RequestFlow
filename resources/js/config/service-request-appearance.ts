import type { RequestPriority, RequestStatus } from '@/types/service-request';

export type RGBColor = [number, number, number];

export type RequestAppearance = {
    badgeClassName: string;
    barColor: RGBColor;
};

export const STATUS_APPEARANCE: Record<RequestStatus, RequestAppearance> = {
    open: {
        badgeClassName:
            'border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-400/20 dark:bg-blue-400/10 dark:text-blue-300',
        barColor: [37, 99, 235],
    },
    in_progress: {
        badgeClassName:
            'border-yellow-200 bg-yellow-50 text-yellow-800 dark:border-yellow-400/20 dark:bg-yellow-400/10 dark:text-yellow-300',
        barColor: [234, 179, 8],
    },
    resolved: {
        badgeClassName:
            'border-green-200 bg-green-50 text-green-700 dark:border-green-400/20 dark:bg-green-400/10 dark:text-green-300',
        barColor: [22, 163, 74],
    },
    closed: {
        badgeClassName: 'text-muted-foreground',
        barColor: [107, 114, 128],
    },
};

export const PRIORITY_APPEARANCE: Record<RequestPriority, RequestAppearance> = {
    low: {
        badgeClassName: 'text-muted-foreground',
        barColor: [156, 163, 175],
    },
    medium: {
        badgeClassName:
            'border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-400/20 dark:bg-violet-400/10 dark:text-violet-300',
        barColor: [139, 92, 246],
    },
    high: {
        badgeClassName:
            'border-orange-200 bg-orange-50 text-orange-700 dark:border-orange-400/20 dark:bg-orange-400/10 dark:text-orange-300',
        barColor: [234, 88, 12],
    },
    urgent: {
        badgeClassName:
            'border-red-200 bg-red-50 text-red-700 dark:border-red-400/20 dark:bg-red-400/10 dark:text-red-300',
        barColor: [220, 38, 38],
    },
};

export const FALLBACK_BAR_COLOR: RGBColor = [107, 114, 128];
