import { formatBudgetCurrency } from '@/lib/formatters';
import type { RequestAppearance } from '@/config/service-request-appearance';
import { FALLBACK_BAR_COLOR } from '@/config/service-request-appearance';

export type BudgetBreakdownItem = {
    value: string;
    total: string;
};

type Props = {
    title: string;
    items: BudgetBreakdownItem[];
    totalBudget: string;
    appearance: Partial<Record<string, RequestAppearance>>;
};

export default function BudgetBreakdown({
    title,
    items,
    totalBudget,
    appearance,
}: Props) {
    const total = Number(totalBudget);

    return (
        <div className="flex flex-col gap-4 rounded-xl border p-6">
            <h2 className="text-lg font-semibold">{title}</h2>

            {items.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No budget data available.
                </p>
            ) : (
                items.map((item) => {
                    const percentage =
                        total > 0 ? (Number(item.total) / total) * 100 : 0;
                    const barColor =
                        appearance[item.value]?.barColor ?? FALLBACK_BAR_COLOR;

                    return (
                        <div
                            key={item.value}
                            className="budget-report-chart-item flex flex-col gap-2"
                        >
                            <div className="flex items-center justify-between gap-2 text-sm">
                                <span className="capitalize">
                                    {item.value.replace(/_/g, ' ')}
                                </span>

                                <span className="font-medium tabular-nums">
                                    {formatBudgetCurrency(item.total)}
                                </span>
                            </div>

                            <div className="budget-report-chart-track h-3 w-full overflow-hidden rounded-full bg-muted">
                                <div
                                    className="h-full rounded-full"
                                    style={{
                                        width: `${percentage}%`,
                                        backgroundColor: `rgb(${barColor.join(', ')})`,
                                    }}
                                />
                            </div>

                            <p className="budget-report-chart-percentage text-right text-xs text-muted-foreground tabular-nums">
                                {percentage.toFixed(1)}%
                            </p>
                        </div>
                    );
                })
            )}
        </div>
    );
}
