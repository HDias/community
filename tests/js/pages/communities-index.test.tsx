import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { UserEvent } from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import CommunitiesIndex from '@/pages/communities/index';
import { jsonResponse } from '../support/fetch';
import { resetInertia } from '../support/inertia';

vi.mock('@inertiajs/react', async () => {
    const { createInertiaMock } = await import('../support/inertia');

    return createInertiaMock();
});

const community = {
    id: 2,
    name: 'Quilombo São Roque',
    slug: 'quilombo-sao-roque',
    description: null,
    address: null,
    city: 'Santos',
    state: 'SP',
    members_count: 12,
    role: 'president',
    is_current: false,
    is_owner: true,
};

let user: UserEvent;
let fetchMock: ReturnType<typeof vi.fn>;

beforeEach(() => {
    user = userEvent.setup();
    resetInertia();
    fetchMock = vi.fn().mockResolvedValue(jsonResponse([]));
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    resetInertia();
    vi.unstubAllGlobals();
});

describe('the community edit panel', () => {
    it('does not offer switching the current community', async () => {
        render(<CommunitiesIndex communities={[community]} canCreate />);

        await user.click(screen.getByText(community.name));

        expect(
            screen.getByRole('button', { name: 'Save changes' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'Switch to this' }),
        ).not.toBeInTheDocument();
    });
});
