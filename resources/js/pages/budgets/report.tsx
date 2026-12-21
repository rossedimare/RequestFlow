import { Head } from '@inertiajs/react';
import { FileText, Printer } from 'lucide-react';
import type { BudgetBreakdownItem } from '@/components/budgets/budget-breakdown';
import { BudgetReportFilters } from '@/components/budgets/budget-report-filters';
import { BudgetSummary } from '@/components/budgets/budget-summary';
import { ServiceRequestTable } from '@/components/service-requests/service-request-table';
import { Button } from '@/components/ui/button';
import type { BudgetFilters, BudgetMetrics } from '@/types/budget';
import type {
    ServiceRequest,
    ServiceRequestSort,
} from '@/types/service-request';
import { useEffect } from 'react';
import { toast } from 'sonner';
import {
    downloadBudgetPdf,
    UnsupportedPdfCharactersError,
} from '@/lib/budget-pdf';

type Props = {
    metrics: BudgetMetrics;
    budgetByStatus: BudgetBreakdownItem[];
    budgetByPriority: BudgetBreakdownItem[];
    serviceRequests: ServiceRequest[];
    generatedAt: string;
    filters: BudgetFilters;
    sort: ServiceRequestSort;
};

const generatedAtFormat = new Intl.DateTimeFormat('en-US', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

export default function BudgetReport({
    metrics,
    budgetByStatus,
    budgetByPriority,
    serviceRequests,
    generatedAt,
    filters,
    sort,
}: Props) {
    useEffect(() => {
        const params = new URLSearchParams(window.location.search);

        if (params.get('print') !== '1') {
            return;
        }

        let cancelled = false;

        void document.fonts.ready.then(() => {
            if (!cancelled) {
                window.print();
            }
        });

        return () => {
            cancelled = true;
        };
    }, []);
    return (
        <>
            <Head title="Budget Report" />

            <div className="budget-report mx-auto flex w-full max-w-7xl flex-col gap-6 p-6">
                <div className="flex justify-end gap-2 print:hidden">
                    <Button
                        variant="outline"
                        onClick={() => {
                            void downloadBudgetPdf({
                                serviceRequests,
                                generatedAt,
                                filters,
                                sort,
                                metrics,
                                budgetByStatus,
                                budgetByPriority,
                            }).catch((error: unknown) => {
                                if (
                                    error instanceof
                                    UnsupportedPdfCharactersError
                                ) {
                                    toast.warning(error.message);

                                    return;
                                }

                                toast.error('Unable to generate the PDF.');
                            });
                        }}
                    >
                        <FileText className="size-4 text-red-600" />
                        Download PDF
                    </Button>

                    <Button variant="outline" onClick={() => window.print()}>
                        <Printer className="size-4" />
                        Print
                    </Button>
                </div>

                <div className="budget-report-header flex flex-col gap-1">
                    <h1 className="text-xl font-semibold">Budgets</h1>

                    <div className="budget-report-subtitle flex flex-wrap items-center justify-between gap-2">
                        <p className="text-sm text-muted-foreground">
                            Monitor and analyze service request budgets.
                        </p>

                        <p className="text-xs text-muted-foreground">
                            Generated:{' '}
                            {generatedAtFormat.format(new Date(generatedAt))}
                        </p>
                    </div>
                </div>

                <BudgetReportFilters filters={filters} sort={sort} />

                <BudgetSummary
                    metrics={metrics}
                    budgetByStatus={budgetByStatus}
                    budgetByPriority={budgetByPriority}
                />

                <div className="budget-report-table flex flex-col gap-4">
                    <h2 className="text-lg font-semibold">Budgeted Requests</h2>

                    <ServiceRequestTable
                        serviceRequests={serviceRequests}
                        variant="budgets"
                        linkTitles={false}
                    />

                    <p className="text-sm text-muted-foreground">
                        Total budgeted requests: {serviceRequests.length}
                    </p>
                </div>
            </div>
        </>
    );
}
