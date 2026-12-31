import { Head, setLayoutProps } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';

type ContributionMonth = {
    reference_month: string;
    status: 'paid' | 'pending';
    amount: string | null;
};

type Props = {
    community: { id: number; name: string; slug: string };
    months: ContributionMonth[];
};

function formatMonth(value: string): string {
    const [year, month] = value.split('-').map(Number);

    return new Date(year, month - 1, 1).toLocaleDateString('en-US', {
        month: 'long',
        year: 'numeric',
    });
}

export default function ContributionHistory({ community, months }: Props) {
    setLayoutProps({
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: '/dashboard',
            },
            {
                title: 'My Contribution History',
                href: '/contributions/history',
            },
        ],
    });

    return (
        <>
            <Head title={`My Contribution History - ${community.name}`} />
            <div className="mx-auto w-full max-w-3xl px-6 py-8">
                <h1 className="mb-6 text-lg font-semibold">
                    My Contribution History
                </h1>

                {months.length > 0 ? (
                    <table className="w-full text-sm">
                        <thead className="border-b bg-muted/50">
                            <tr>
                                <th className="px-4 py-2 text-left font-medium">
                                    Month
                                </th>
                                <th className="px-4 py-2 text-left font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Amount
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {months.map((month) => (
                                <tr key={month.reference_month}>
                                    <td className="px-4 py-2">
                                        {formatMonth(month.reference_month)}
                                    </td>
                                    <td className="px-4 py-2">
                                        <Badge
                                            variant={
                                                month.status === 'paid'
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {month.status === 'paid'
                                                ? 'Paid'
                                                : 'Pending'}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        {month.amount
                                            ? `R$ ${month.amount}`
                                            : '-'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                ) : (
                    <p className="text-sm text-muted-foreground/70">
                        No contribution history yet.
                    </p>
                )}
            </div>
        </>
    );
}
