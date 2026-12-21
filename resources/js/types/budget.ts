import type { RequestPriority, RequestStatus } from '@/types/service-request';

export type BudgetFilters = {
    search?: string | null;
    status?: RequestStatus | null;
    priority?: RequestPriority | null;
    date_from?: string | null;
    date_to?: string | null;
    min_amount?: string | number | null;
    max_amount?: string | number | null;
};

export type BudgetMetrics = {
    totalBudget: string;
    budgetedRequestsCount: number;
    activeBudget: string;
    averageBudget: string;
};
