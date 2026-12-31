import { render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AppSidebar } from '@/components/app-sidebar';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import { resetInertia, setPage } from '../support/inertia';

vi.mock('@inertiajs/react', async () => {
    const { createInertiaMock } = await import('../support/inertia');

    return createInertiaMock();
});

const baseUser = {
    id: 1,
    name: 'Jane Doe',
    email: 'jane@example.com',
    email_verified_at: null,
    is_admin: false,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
};

function renderSidebar({
    isAdmin = false,
    canManageCommunity = true,
}: {
    isAdmin?: boolean;
    canManageCommunity?: boolean;
}) {
    setPage({
        url: '/dashboard',
        props: {
            canManageCommunity,
            auth: {
                user: { ...baseUser, is_admin: isAdmin },
            },
        },
    });

    return render(
        <TooltipProvider>
            <SidebarProvider>
                <AppSidebar />
            </SidebarProvider>
        </TooltipProvider>,
    );
}

beforeEach(() => {
    resetInertia();
});

afterEach(() => {
    resetInertia();
});

describe('the main navigation', () => {
    it('shows Communities to app admins', () => {
        renderSidebar({ isAdmin: true, canManageCommunity: true });

        expect(
            screen.getByRole('link', { name: 'Communities' }),
        ).toBeInTheDocument();
    });

    it('hides Communities from non-admin community managers', () => {
        renderSidebar({ isAdmin: false, canManageCommunity: true });

        expect(
            screen.queryByRole('link', { name: 'Communities' }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'Positions' }),
        ).toBeInTheDocument();
    });
});
