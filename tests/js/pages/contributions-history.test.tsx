import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { UserEvent } from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ContributionHistory from '@/pages/contributions/history';
import { resetInertia, router, setLayoutProps } from '../support/inertia';

vi.mock('@inertiajs/react', async () => {
    const { createInertiaMock } = await import('../support/inertia');

    return createInertiaMock();
});

const community = { id: 7, name: 'Quilombo São Roque', slug: 'sao-roque' };

type Month = {
    reference_month: string;
    status: 'paid' | 'pending';
    amount: string | null;
};

type PaginatedMonths = {
    data: Month[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = Parameters<typeof ContributionHistory>[0];

function month(overrides: Partial<Month> = {}): Month {
    return {
        reference_month: '2026-06',
        status: 'paid',
        amount: '50.00',
        ...overrides,
    };
}

function paginated(
    data: Month[],
    overrides: Partial<PaginatedMonths> = {},
): PaginatedMonths {
    return {
        data,
        current_page: 1,
        last_page: 1,
        total: data.length,
        prev_page_url: null,
        next_page_url: null,
        ...overrides,
    };
}

function renderPage(overrides: Partial<Props> = {}) {
    const props: Props = {
        community,
        months: paginated([]),
        totalMonthly: '0.00',
        totalDonations: '0.00',
        totalContributed: '0.00',
        ...overrides,
    };

    return render(<ContributionHistory {...props} />);
}

let user: UserEvent;

beforeEach(() => {
    user = userEvent.setup();
    resetInertia();
});

afterEach(() => {
    resetInertia();
});

describe('page chrome', () => {
    it('sets breadcrumbs back to the dashboard', () => {
        renderPage();

        expect(setLayoutProps).toHaveBeenCalledWith({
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
    });
});

describe('the totals', () => {
    it('shows monthly total, donations total and their sum', () => {
        renderPage({
            totalMonthly: '120.00',
            totalDonations: '30.00',
            totalContributed: '150.00',
        });

        expect(screen.getByText('Monthly contributions')).toBeInTheDocument();
        expect(screen.getByText('R$ 120.00')).toBeInTheDocument();
        expect(screen.getByText('Donations')).toBeInTheDocument();
        expect(screen.getByText('R$ 30.00')).toBeInTheDocument();
        expect(screen.getByText('Total contributed')).toBeInTheDocument();
        expect(screen.getByText('R$ 150.00')).toBeInTheDocument();
    });
});

describe('the monthly grid', () => {
    it('shows a paid month with its badge and amount', () => {
        renderPage({
            months: paginated([
                month({
                    reference_month: '2026-06',
                    status: 'paid',
                    amount: '50.00',
                }),
            ]),
        });

        const row = screen.getAllByRole('row')[1];

        expect(within(row).getByText('June 2026')).toBeInTheDocument();
        expect(within(row).getByText('Paid')).toBeInTheDocument();
        expect(within(row).getByText('R$ 50.00')).toBeInTheDocument();
    });

    it('shows a pending month with its badge and no amount', () => {
        renderPage({
            months: paginated([
                month({
                    reference_month: '2026-05',
                    status: 'pending',
                    amount: null,
                }),
            ]),
        });

        const row = screen.getAllByRole('row')[1];

        expect(within(row).getByText('May 2026')).toBeInTheDocument();
        expect(within(row).getByText('Pending')).toBeInTheDocument();
        expect(within(row).queryByText(/R\$/)).not.toBeInTheDocument();
    });

    it('shows an empty state when there are no months', () => {
        renderPage({ months: paginated([]) });

        expect(
            screen.getByText('No contribution history yet.'),
        ).toBeInTheDocument();
    });
});

describe('the pagination', () => {
    it('shows the total and navigates to the next page', async () => {
        renderPage({
            months: paginated([month()], {
                current_page: 1,
                last_page: 2,
                total: 25,
                next_page_url: '/contributions/history?page=2',
            }),
        });

        expect(screen.getByText('25 months')).toBeInTheDocument();
        expect(screen.getByText('Page 1 of 2')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Previous' }),
        ).toBeDisabled();

        await user.click(screen.getByRole('button', { name: 'Next' }));

        expect(router.visit).toHaveBeenCalledWith(
            '/contributions/history?page=2',
            { preserveScroll: true },
        );
    });
});
