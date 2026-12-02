import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CaptureInventory from './CaptureInventory';

const rooms = [
    {
        room_id: 1,
        room: 'Kitchen',
        items: [
            { id: 10, label: 'Fridge', expected_quantity: 1, status: 'present', note: null },
            { id: 11, label: 'Kettle', expected_quantity: 1, status: 'present', note: null },
        ],
    },
];

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('inventory checklist', () => {
    it('starts every item present, flags one with a tap and saves only the flagged ones', async () => {
        const fetchMock = vi.fn(async (_url: string, init?: RequestInit) =>
            init?.method === 'POST'
                ? new Response(JSON.stringify({ data: { saved: true } }), { status: 201 })
                : new Response(JSON.stringify({ data: rooms }), { status: 200 }),
        );
        vi.stubGlobal('fetch', fetchMock);
        const onSaved = vi.fn();

        render(<CaptureInventory apiBase="/api/v1" token="t" unlock={null} onSaved={onSaved} onBack={() => undefined} />);

        expect(await screen.findByText('Kitchen')).toBeTruthy();
        expect(screen.getAllByText('✓ Present · Good')).toHaveLength(2);

        fireEvent.click(screen.getByLabelText('Fridge: ✓ Present · Good'));
        fireEvent.click(screen.getByRole('button', { name: /Save · 1 flagged/ }));

        await waitFor(() => expect(onSaved).toHaveBeenCalled());

        const post = fetchMock.mock.calls.find(([, init]) => init?.method === 'POST');
        expect(JSON.parse(String(post?.[1]?.body))).toEqual({ flags: [{ item_id: 10, status: 'missing', note: null }] });
    });
});
