import type { InertiaLinkProps } from '@inertiajs/react';
import { ClipboardList, Wallet } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { index as serviceRequestsIndex } from '@/routes/service-requests';
import { index as budgetsIndex } from '@/routes/budgets';

export type Application = {
    name: string;
    description: string;
    icon: LucideIcon;
    href: NonNullable<InertiaLinkProps['href']>;
};

// Add a new entry here to show another application on the dashboard.
export const applications: Application[] = [
    {
        name: 'RequestFlow',
        description: 'Internal Business Request Management',
        icon: ClipboardList,
        href: serviceRequestsIndex(),
    },
    {
        name: 'Budgets',
        description: 'Budget Monitoring and Financial Reporting',
        icon: Wallet,
        href: budgetsIndex(),
    },
];
