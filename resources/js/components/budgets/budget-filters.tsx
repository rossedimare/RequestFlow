import { router, useForm } from '@inertiajs/react';
import { ServiceRequestFilterFields } from '@/components/service-requests/service-request-filter-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/budgets';
import type { BudgetFilters as Filters } from '@/types/budget';
import type { ServiceRequestSort } from '@/types/service-request';

type Props = {
    filters: Filters;
    sort: ServiceRequestSort;
};

const EMPTY_FILTERS = {
    search: '',
    status: '',
    priority: '',
    date_from: '',
    date_to: '',
    min_amount: '',
    max_amount: '',
};

export function BudgetFilters({ filters, sort }: Props) {
    const form = useForm({
        search: filters.search ?? '',
        status: filters.status ?? '',
        priority: filters.priority ?? '',
        date_from: filters.date_from ?? '',
        date_to: filters.date_to ?? '',
        min_amount: String(filters.min_amount ?? ''),
        max_amount: String(filters.max_amount ?? ''),
    });

    function applyFilters() {
        form.transform((data) => ({
            ...Object.fromEntries(
                Object.entries(data)
                    .map(([key, value]) => [key, value.trim()])
                    .filter(([, value]) => value !== ''),
            ),
            sort: sort.column,
            direction: sort.direction,
        }));

        form.get(index.url(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    function clearFilters() {
        form.setData({ ...EMPTY_FILTERS });
        form.clearErrors();

        router.get(
            index.url(),
            {
                sort: sort.column,
                direction: sort.direction,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    return (
        <form
            className="flex flex-col gap-4 rounded-xl border p-4"
            onSubmit={(event) => {
                event.preventDefault();
                applyFilters();
            }}
        >
            <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                <ServiceRequestFilterFields
                    search={form.data.search}
                    status={form.data.status || null}
                    priority={form.data.priority || null}
                    onSearchChange={(value) => form.setData('search', value)}
                    onStatusChange={(value) =>
                        form.setData('status', value ?? '')
                    }
                    onPriorityChange={(value) =>
                        form.setData('priority', value ?? '')
                    }
                />
            </div>

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div className="flex flex-col gap-2">
                    <Label htmlFor="date_from">Date from</Label>

                    <Input
                        id="date_from"
                        type="date"
                        value={form.data.date_from}
                        max={form.data.date_to || undefined}
                        onChange={(event) =>
                            form.setData('date_from', event.target.value)
                        }
                    />
                </div>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="date_to">Date to</Label>

                    <Input
                        id="date_to"
                        type="date"
                        value={form.data.date_to}
                        min={form.data.date_from || undefined}
                        onChange={(event) =>
                            form.setData('date_to', event.target.value)
                        }
                    />
                </div>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="min_amount">Min. budget (USD)</Label>

                    <Input
                        id="min_amount"
                        type="number"
                        min="0"
                        max="999999999.99"
                        step="0.01"
                        placeholder="0.00"
                        value={form.data.min_amount}
                        onChange={(event) =>
                            form.setData('min_amount', event.target.value)
                        }
                    />
                </div>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="max_amount">Max. budget (USD)</Label>

                    <Input
                        id="max_amount"
                        type="number"
                        min={form.data.min_amount || '0'}
                        max="999999999.99"
                        step="0.01"
                        placeholder="0.00"
                        value={form.data.max_amount}
                        onChange={(event) =>
                            form.setData('max_amount', event.target.value)
                        }
                    />
                </div>
            </div>

            {Object.keys(form.errors).length > 0 && (
                <div
                    role="alert"
                    className="flex flex-col gap-1 text-sm text-destructive"
                >
                    {Object.entries(form.errors).map(([field, message]) => (
                        <p key={field}>{message}</p>
                    ))}
                </div>
            )}

            <div className="flex flex-wrap justify-end gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    disabled={form.processing}
                    onClick={clearFilters}
                >
                    Clear filters
                </Button>

                <Button type="submit" disabled={form.processing}>
                    Apply filters
                </Button>
            </div>
        </form>
    );
}
