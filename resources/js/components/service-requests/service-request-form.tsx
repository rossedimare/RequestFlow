import { Form, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
    PRIORITY_LABELS,
    REQUEST_PRIORITIES,
    REQUEST_STATUSES,
    STATUS_LABELS,
} from '@/types/service-request';
import type { Currency, ServiceRequest } from '@/types/service-request';
import type { RouteFormDefinition } from '@/wayfinder';
import { useRef, useState } from 'react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { formatCurrency, dateFormat } from '@/lib/formatters';

type Props = {
    // Wayfinder form definition (store.form() or update.form(request)),
    // so this component does not need to know which URL it submits to.
    action: RouteFormDefinition<'post'>;
    // Present when editing: its values prefill the fields.
    serviceRequest?: ServiceRequest;
    submitLabel: string;
    cancelHref: string;
    currencies: Currency[];
    currenciesAvailable: boolean;
};

export function ServiceRequestForm({
    action,
    serviceRequest,
    submitLabel,
    cancelHref,
    currencies,
    currenciesAvailable,
}: Props) {
    const isEditing = serviceRequest !== undefined;
    const budgetLocked =
        !currenciesAvailable && Boolean(serviceRequest?.target_currency);
    const existingCurrency = serviceRequest?.target_currency;
    const existingCurrencyUnavailable =
        Boolean(existingCurrency) &&
        !currencies.some((currency) => currency.iso_code === existingCurrency);
    const [confirmationOpen, setConfirmationOpen] = useState(false);
    const confirmed = useRef(false);
    const formRef = useRef<HTMLFormElement | null>(null);

    const requiresConfirmation = (form: HTMLFormElement): boolean => {
        if (!isEditing || !currenciesAvailable) {
            return false;
        }

        const formData = new FormData(form);

        const rawAmount = formData.get('amount_usd');
        const rawCurrency = formData.get('target_currency');

        const amount = typeof rawAmount === 'string' ? rawAmount : '';
        const currency = typeof rawCurrency === 'string' ? rawCurrency : '';

        return (
            amount.trim() !== '' &&
            Number(amount) > 0 &&
            currency !== 'NONE' &&
            currency !== ''
        );
    };

    return (
        <Form
            {...action}
            onSubmitCapture={(event) => {
                if (confirmed.current) {
                    confirmed.current = false;
                    return;
                }

                if (requiresConfirmation(event.currentTarget)) {
                    event.preventDefault();
                    event.stopPropagation();

                    formRef.current = event.currentTarget;

                    setConfirmationOpen(true);
                }
            }}
            data-test="service-request-form"
            className="max-w-2xl space-y-6"
            transform={(data) => {
                const payload = { ...data };

                if (!currenciesAvailable) {
                    delete payload.target_currency;

                    if (budgetLocked) {
                        delete payload.amount_usd;
                    }

                    return payload;
                }

                if (payload.target_currency === 'NONE') {
                    payload.target_currency = null;
                }

                return payload;
            }}
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="title">Title</Label>
                        <Input
                            id="title"
                            name="title"
                            defaultValue={serviceRequest?.title}
                            maxLength={255}
                            required
                            aria-invalid={errors.title ? true : undefined}
                        />
                        <InputError message={errors.title} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="description">Description</Label>
                        <Textarea
                            id="description"
                            name="description"
                            defaultValue={serviceRequest?.description}
                            rows={6}
                            maxLength={5000}
                            required
                            aria-invalid={errors.description ? true : undefined}
                        />
                        <InputError message={errors.description} />
                    </div>

                    {!currenciesAvailable && (
                        <div
                            role="status"
                            className="rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-400"
                        >
                            {budgetLocked
                                ? 'Currency conversion is temporarily unavailable. Your existing budget will be preserved and cannot be modified at this time.'
                                : 'Currency conversion is temporarily unavailable. You can still save a budget in USD.'}
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor="amount_usd">Budget (USD)</Label>
                        <Input
                            id="amount_usd"
                            name="amount_usd"
                            type="number"
                            min="0"
                            max="999999999.99"
                            step="0.01"
                            defaultValue={serviceRequest?.amount_usd ?? ''}
                            disabled={budgetLocked}
                            aria-invalid={errors.amount_usd ? true : undefined}
                        />
                        <InputError message={errors.amount_usd} />
                    </div>

                    <div className="grid items-start gap-6 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="target_currency">Convert to</Label>

                            {currenciesAvailable ? (
                                <Select
                                    name="target_currency"
                                    defaultValue={
                                        serviceRequest?.target_currency ??
                                        'NONE'
                                    }
                                >
                                    <SelectTrigger id="target_currency">
                                        <SelectValue placeholder="Select a currency (optional)" />
                                    </SelectTrigger>

                                    <SelectContent>
                                        <SelectItem value="NONE">
                                            No conversion (USD only)
                                        </SelectItem>

                                        {existingCurrencyUnavailable &&
                                            existingCurrency && (
                                                <SelectItem
                                                    value={existingCurrency}
                                                >
                                                    {existingCurrency} —
                                                    Previously saved currency
                                                </SelectItem>
                                            )}

                                        {currencies.map((currency) => (
                                            <SelectItem
                                                key={currency.iso_code}
                                                value={currency.iso_code}
                                            >
                                                {currency.iso_code} —{' '}
                                                {currency.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            ) : (
                                <Input
                                    id="target_currency"
                                    value={
                                        serviceRequest?.target_currency ??
                                        'No conversion (USD only)'
                                    }
                                    disabled
                                />
                            )}

                            <InputError message={errors.target_currency} />
                        </div>

                        {serviceRequest &&
                            serviceRequest.converted_amount !== null &&
                            serviceRequest.target_currency !== null && (
                                <div className="space-y-1">
                                    <p className="text-sm text-muted-foreground">
                                        Last saved conversion
                                    </p>

                                    <p className="text-xl font-semibold">
                                        {formatCurrency(
                                            serviceRequest.converted_amount,
                                            serviceRequest.target_currency,
                                        )}
                                    </p>

                                    {serviceRequest.exchange_rate_date !==
                                        null && (
                                        <p className="text-xs text-muted-foreground">
                                            Exchange rate date:{' '}
                                            {dateFormat.format(
                                                new Date(
                                                    serviceRequest.exchange_rate_date,
                                                ),
                                            )}
                                        </p>
                                    )}
                                </div>
                            )}
                    </div>

                    <div className="grid gap-6 sm:grid-cols-2">
                        {/* New requests always start as "open" on the server,
                            so status can only be chosen when editing. */}
                        {isEditing && (
                            <div className="grid gap-2">
                                <Label htmlFor="status">Status</Label>
                                <Select
                                    name="status"
                                    defaultValue={serviceRequest.status}
                                >
                                    <SelectTrigger id="status">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {REQUEST_STATUSES.map((status) => (
                                            <SelectItem
                                                key={status}
                                                value={status}
                                            >
                                                {STATUS_LABELS[status]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.status} />
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="priority">Priority</Label>
                            <Select
                                name="priority"
                                defaultValue={
                                    serviceRequest?.priority ?? 'medium'
                                }
                            >
                                <SelectTrigger id="priority">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {REQUEST_PRIORITIES.map((priority) => (
                                        <SelectItem
                                            key={priority}
                                            value={priority}
                                        >
                                            {PRIORITY_LABELS[priority]}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.priority} />
                        </div>
                    </div>

                    <div className="flex items-center gap-4">
                        <Button
                            type="submit"
                            disabled={processing}
                            data-test="submit-service-request-button"
                        >
                            {submitLabel}
                        </Button>
                        <Link
                            href={cancelHref}
                            className="text-sm text-muted-foreground hover:underline"
                        >
                            Cancel
                        </Link>
                    </div>
                    <AlertDialog
                        open={confirmationOpen}
                        onOpenChange={setConfirmationOpen}
                    >
                        <AlertDialogContent>
                            <AlertDialogHeader>
                                <AlertDialogTitle>
                                    Update currency conversion?
                                </AlertDialogTitle>
                                <AlertDialogDescription>
                                    Saving these changes will attempt to refresh
                                    the currency conversion using the latest
                                    available exchange rate. The converted
                                    amount may change.
                                </AlertDialogDescription>
                            </AlertDialogHeader>
                            <AlertDialogFooter>
                                <AlertDialogCancel>Cancel</AlertDialogCancel>
                                <AlertDialogAction
                                    onClick={() => {
                                        if (formRef.current === null) {
                                            return;
                                        }

                                        confirmed.current = true;
                                        formRef.current.requestSubmit();
                                        confirmed.current = false;
                                    }}
                                >
                                    Confirm and save
                                </AlertDialogAction>
                            </AlertDialogFooter>
                        </AlertDialogContent>
                    </AlertDialog>
                </>
            )}
        </Form>
    );
}
