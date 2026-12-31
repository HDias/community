import { render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ContributionHistory from '@/pages/contributions/history';
import { resetInertia, setLayoutProps } from '../support/inertia';

vi.mock('@inertiajs/react', async () => {
    const { createInertiaMock } = await import('../support/inertia');

    return createInertiaMock();
});

const community = { id: 7, name: 'Quilombo São Roque', slug: 'sao-roque' };

type Props = Parameters<typeof ContributionHistory>[0];
type Month = Props['months'][number];

function month(overrides: Partial<Month> = {}): Month {
    return {
        reference_month: '2026-06',
        status: 'paid',
        amount: '50.00',
        ...overrides,
    };
}

function renderPage(overrides: Partial<Props> = {}) {
    const props: Props = {
        community,
        months: [],
        ...overrides,
    };

    return render(<ContributionHistory {...props} />);
}

beforeEach(() => {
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

describe('the monthly grid', () => {
    it('shows a paid month with its badge and amount', () => {
        renderPage({
            months: [
                month({
                    reference_month: '2026-06',
                    status: 'paid',
                    amount: '50.00',
                }),
            ],
        });

        const row = screen.getAllByRole('row')[1];

        expect(within(row).getByText('June 2026')).toBeInTheDocument();
        expect(within(row).getByText('Paid')).toBeInTheDocument();
        expect(within(row).getByText('R$ 50.00')).toBeInTheDocument();
    });

    it('shows a pending month with its badge and no amount', () => {
        renderPage({
            months: [
                month({
                    reference_month: '2026-05',
                    status: 'pending',
                    amount: null,
                }),
            ],
        });

        const row = screen.getAllByRole('row')[1];

        expect(within(row).getByText('May 2026')).toBeInTheDocument();
        expect(within(row).getByText('Pending')).toBeInTheDocument();
        expect(within(row).queryByText(/R\$/)).not.toBeInTheDocument();
    });

    it('shows an empty state when there are no months', () => {
        renderPage({ months: [] });

        expect(
            screen.getByText('No contribution history yet.'),
        ).toBeInTheDocument();
    });
});
