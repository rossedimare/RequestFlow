import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { DeleteServiceRequest } from '@/components/service-requests/delete-service-request';
import { PriorityBadge } from '@/components/service-requests/priority-badge';
import { StatusBadge } from '@/components/service-requests/status-badge';
import { Button } from '@/components/ui/button';
import { edit, index } from '@/routes/service-requests';
import type {
    ServiceRequest,
    ServiceRequestPermissions,
} from '@/types/service-request';
import { formatCurrency, dateFormat } from '@/lib/formatters';

type Props = {
    serviceRequest: ServiceRequest;
    can: ServiceRequestPermissions;
};

const dateTimeFormat = new Intl.DateTimeFormat('en-US', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

export default function ServiceRequestsShow({ serviceRequest, can }: Props) {
    const hasBudget = serviceRequest.amount_usd !== null;
    const hasTargetCurrency = serviceRequest.target_currency !== null;
    const hasConversion =
        serviceRequest.converted_amount !== null &&
        serviceRequest.target_currency !== null;

    return (
        <>
            <Head title={serviceRequest.title} />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={serviceRequest.title}
                        description={`Request #${serviceRequest.id}`}
                    />

                    <div className="flex items-center gap-2">
                        <Link
                            href={index()}
                            className="text-sm text-muted-foreground hover:underline"
                        >
                            Back to requests
                        </Link>
                        {can.update && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={edit(serviceRequest)}
                                    data-test="edit-service-request-link"
                                >
                                    Edit
                                </Link>
                            </Button>
                        )}
                        {can.delete && (
                            <DeleteServiceRequest
                                serviceRequest={serviceRequest}
                            />
                        )}
                    </div>
                </div>

                <div className="grid gap-6 rounded-xl border border-sidebar-border/70 p-6 md:grid-cols-3 dark:border-sidebar-border">
                    <section className="space-y-2 md:col-span-2">
                        <h3 className="text-sm font-medium text-muted-foreground">
                            Description
                        </h3>
                        <p className="text-sm whitespace-pre-wrap">
                            {serviceRequest.description}
                        </p>
                    </section>

                    <dl className="space-y-4 text-sm">
                        <div className="space-y-1">
                            <dt className="text-muted-foreground">Status</dt>
                            <dd>
                                <StatusBadge status={serviceRequest.status} />
                            </dd>
                        </div>
                        <div className="space-y-1">
                            <dt className="text-muted-foreground">Priority</dt>
                            <dd>
                                <PriorityBadge
                                    priority={serviceRequest.priority}
                                />
                            </dd>
                        </div>
                        <div className="space-y-1">
                            <dt className="text-muted-foreground">
                                Created by
                            </dt>
                            <dd>
                                {serviceRequest.creator?.name ?? 'Unknown user'}
                            </dd>
                        </div>
                        <div className="space-y-1">
                            <dt className="text-muted-foreground">Created</dt>
                            <dd>
                                {dateTimeFormat.format(
                                    new Date(serviceRequest.created_at),
                                )}
                            </dd>
                        </div>
                        <div className="space-y-1">
                            <dt className="text-muted-foreground">
                                Last updated
                            </dt>
                            <dd>
                                {dateTimeFormat.format(
                                    new Date(serviceRequest.updated_at),
                                )}
                            </dd>
                        </div>
                    </dl>
                </div>

                {hasBudget && (
                    <section className="space-y-4 rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border">
                        <h3 className="text-lg font-medium">Budget</h3>

                        <dl className="grid gap-6 md:grid-cols-2">
                            <div className="space-y-1">
                                <dt className="text-sm text-muted-foreground">
                                    Original amount
                                </dt>
                                <dd className="text-xl font-semibold">
                                    {formatCurrency(
                                        serviceRequest.amount_usd!,
                                        'USD',
                                    )}
                                </dd>
                            </div>

                            {hasTargetCurrency && (
                                <div className="space-y-1">
                                    <dt className="text-sm text-muted-foreground">
                                        Converted amount
                                    </dt>

                                    <dd className="text-xl font-semibold">
                                        {hasConversion ? (
                                            formatCurrency(
                                                serviceRequest.converted_amount!,
                                                serviceRequest.target_currency!,
                                            )
                                        ) : (
                                            <span className="text-sm font-medium text-amber-600 dark:text-amber-400">
                                                Conversion to{' '}
                                                {serviceRequest.target_currency}{' '}
                                                unavailable
                                            </span>
                                        )}
                                    </dd>
                                </div>
                            )}
                        </dl>
                        {hasConversion &&
                            serviceRequest.exchange_rate_date !== null && (
                                <p className="border-t pt-3 text-sm text-muted-foreground">
                                    Exchange rate date:{' '}
                                    {dateFormat.format(
                                        new Date(
                                            serviceRequest.exchange_rate_date,
                                        ),
                                    )}
                                </p>
                            )}
                    </section>
                )}
            </div>
        </>
    );
}

ServiceRequestsShow.layout = {
    breadcrumbs: [
        {
            title: 'Requests',
            href: index(),
        },
    ],
};
