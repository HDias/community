import { Head, router, setLayoutProps } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type ContributionMonth = {
    reference_month: string;
    status: 'paid' | 'pending';
    amount: string | null;
};

type PaginatedMonths = {
    data: ContributionMonth[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    community: { id: number; name: string; slug: string };
    months: PaginatedMonths;
    totalMonthly: string;
    totalDonations: string;
    totalContributed: string;
};

function formatMonth(value: string): string {
    const [year, month] = value.split('-').map(Number);

    return new Date(year, month - 1, 1).toLocaleDateString('en-US', {
        month: 'long',
        year: 'numeric',
    });
}

export default function ContributionHistory({
    community,
    months,
    totalMonthly,
    totalDonations,
    totalContributed,
}: Props) {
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

                <dl className="mb-6 grid gap-3 rounded-lg border p-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-muted-foreground">
                            Monthly contributions
                        </dt>
                        <dd className="text-lg font-semibold">
                            R$ {totalMonthly}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Donations</dt>
                        <dd className="text-lg font-semibold">
                            R$ {totalDonations}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">
                            Total contributed
                        </dt>
                        <dd className="text-lg font-semibold">
                            R$ {totalContributed}
                        </dd>
                    </div>
                </dl>

                {months.data.length > 0 ? (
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
                            {months.data.map((month) => (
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

                {months.total > 0 && (
                    <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">
                            {months.total} month
                            {months.total === 1 ? '' : 's'}
                        </p>
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={!months.prev_page_url}
                                onClick={() => {
                                    if (months.prev_page_url) {
                                        router.visit(months.prev_page_url, {
                                            preserveScroll: true,
                                        });
                                    }
                                }}
                            >
                                Previous
                            </Button>
                            <span className="text-sm text-muted-foreground">
                                Page {months.current_page} of{' '}
                                {months.last_page}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={!months.next_page_url}
                                onClick={() => {
                                    if (months.next_page_url) {
                                        router.visit(months.next_page_url, {
                                            preserveScroll: true,
                                        });
                                    }
                                }}
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
