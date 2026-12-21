import { ChartNoAxesColumn, ClipboardList, Clock, Wallet } from 'lucide-react';
import BudgetBreakdown from '@/components/budgets/budget-breakdown';
import type { BudgetBreakdownItem } from '@/components/budgets/budget-breakdown';
import {
    PRIORITY_APPEARANCE,
    STATUS_APPEARANCE,
} from '@/config/service-request-appearance';
import { formatBudgetCurrency } from '@/lib/formatters';
import type { BudgetMetrics } from '@/types/budget';

type Props = {
    metrics: BudgetMetrics;
    budgetByStatus: BudgetBreakdownItem[];
    budgetByPriority: BudgetBreakdownItem[];
};

export function BudgetSummary({
    metrics,
    budgetByStatus,
    budgetByPriority,
}: Props) {
    const cards = [
        {
            title: 'Total Budget',
            value: formatBudgetCurrency(metrics.totalBudget),
            icon: Wallet,
            description: 'Total original budget',
        },
        {
            title: 'Budgeted Requests',
            value: metrics.budgetedRequestsCount,
            icon: ClipboardList,
            description: 'Requests with a positive budget',
        },
        {
            title: 'Active Budget',
            value: formatBudgetCurrency(metrics.activeBudget),
            icon: Clock,
            description: 'Open and in-progress requests',
        },
        {
            title: 'Average Budget',
            value: formatBudgetCurrency(metrics.averageBudget),
            icon: ChartNoAxesColumn,
            description: 'Average budget per request',
        },
    ];

    return (
        <>
            <div className="budget-report-kpis grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {cards.map((card) => (
                    <div
                        key={card.title}
                        className="budget-report-kpi flex flex-col gap-3 rounded-xl border p-6"
                    >
                        <div className="flex items-center justify-between">
                            <p className="budget-report-kpi-label text-sm font-medium">
                                {card.title}
                            </p>

                            <card.icon className="size-4 text-muted-foreground" />
                        </div>

                        <p className="budget-report-kpi-value text-2xl font-bold tabular-nums">
                            {card.value}
                        </p>

                        <p className="budget-report-kpi-description text-xs text-muted-foreground">
                            {card.description}
                        </p>
                    </div>
                ))}
            </div>

            <div className="budget-report-charts grid gap-4 lg:grid-cols-2">
                <BudgetBreakdown
                    title="Budget by Status"
                    items={budgetByStatus}
                    totalBudget={metrics.totalBudget}
                    appearance={STATUS_APPEARANCE}
                />

                <BudgetBreakdown
                    title="Budget by Priority"
                    items={budgetByPriority}
                    totalBudget={metrics.totalBudget}
                    appearance={PRIORITY_APPEARANCE}
                />
            </div>
        </>
    );
}
