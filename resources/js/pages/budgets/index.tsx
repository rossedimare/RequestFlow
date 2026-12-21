import { Head, router } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Printer } from 'lucide-react';
import Heading from '@/components/heading';
import { exportCsv, index, report } from '@/routes/budgets';
import type { BudgetBreakdownItem } from '@/components/budgets/budget-breakdown';
import { Pagination } from '@/components/service-requests/pagination';
import { ServiceRequestTable } from '@/components/service-requests/service-request-table';
import { BudgetFilters as BudgetFiltersForm } from '@/components/budgets/budget-filters';
import type { BudgetFilters, BudgetMetrics } from '@/types/budget';
import type {
    Paginated,
    ServiceRequest,
    ServiceRequestSort,
    ServiceRequestSortColumn,
} from '@/types/service-request';
import { Button } from '@/components/ui/button';
import { BudgetSummary } from '@/components/budgets/budget-summary';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    downloadBudgetPdf,
    UnsupportedPdfCharactersError,
} from '@/lib/budget-pdf';
import type { BudgetPdfData } from '@/lib/budget-pdf';

type Props = {
    metrics: BudgetMetrics;
    budgetByStatus: BudgetBreakdownItem[];
    budgetByPriority: BudgetBreakdownItem[];
    serviceRequests: Paginated<ServiceRequest>;
    filters: BudgetFilters;
    sort: ServiceRequestSort;
};

export default function BudgetsIndex({
    metrics,
    budgetByStatus,
    budgetByPriority,
    serviceRequests,
    filters,
    sort,
}: Props) {
    const [isDownloadingPdf, setIsDownloadingPdf] = useState(false);

    async function handleDownloadPdf() {
        setIsDownloadingPdf(true);

        try {
            const response = await fetch(
                report.url({
                    query: {
                        ...filters,
                        sort: sort.column,
                        direction: sort.direction,
                    },
                }),
                {
                    headers: {
                        Accept: 'application/json',
                    },
                },
            );

            if (!response.ok) {
                throw new Error('Unable to retrieve the budget report.');
            }

            const data = (await response.json()) as BudgetPdfData;

            await downloadBudgetPdf(data);
        } catch (error) {
            if (error instanceof UnsupportedPdfCharactersError) {
                toast.warning(error.message);
            } else {
                toast.error('Unable to generate the PDF.');
            }
        } finally {
            setIsDownloadingPdf(false);
        }
    }

    function handleSort(column: ServiceRequestSortColumn) {
        const direction =
            sort.column === column && sort.direction === 'asc' ? 'desc' : 'asc';

        router.get(
            index().url,
            {
                ...filters,
                sort: column,
                direction,
            },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }

    return (
        <>
            <Head title="Budgets" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Budgets"
                        description="Monitor and analyze service request budgets."
                    />

                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <a
                                href={exportCsv.url({
                                    query: {
                                        ...filters,
                                        sort: sort.column,
                                        direction: sort.direction,
                                    },
                                })}
                            >
                                <FileSpreadsheet className="size-4 text-green-600 dark:text-green-400" />
                                Export CSV
                            </a>
                        </Button>

                        <Button
                            variant="outline"
                            disabled={isDownloadingPdf}
                            onClick={() => {
                                void handleDownloadPdf();
                            }}
                        >
                            <FileText className="size-4 text-red-600" />
                            {isDownloadingPdf
                                ? 'Generating PDF...'
                                : 'Download PDF'}
                        </Button>

                        <Button variant="outline" asChild>
                            <a
                                href={report.url({
                                    query: {
                                        ...filters,
                                        sort: sort.column,
                                        direction: sort.direction,
                                        print: 1,
                                    },
                                })}
                                target="_blank"
                                rel="noopener"
                            >
                                <Printer className="size-4" />
                                Print
                            </a>
                        </Button>
                    </div>
                </div>

                <BudgetFiltersForm
                    key={JSON.stringify(filters)}
                    filters={filters}
                    sort={sort}
                />

                <BudgetSummary
                    metrics={metrics}
                    budgetByStatus={budgetByStatus}
                    budgetByPriority={budgetByPriority}
                />

                <div className="flex flex-col gap-4">
                    <h2 className="text-lg font-semibold">Budgeted Requests</h2>

                    <ServiceRequestTable
                        serviceRequests={serviceRequests.data}
                        variant="budgets"
                        sort={sort}
                        onSort={handleSort}
                    />

                    <Pagination paginator={serviceRequests} />
                </div>
            </div>
        </>
    );
}

BudgetsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Budgets',
            href: index(),
        },
    ],
};
