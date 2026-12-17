import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import CaptureSignOff from './CaptureSignOff';

const review = (status: string, signed: object | null = null) => ({
    data: {
        status,
        content_hash: 'a'.repeat(64),
        declaration_version: 'draft',
        declarations: [
            { key: 'identity', text: 'I am Thandi Tenant.' },
            { key: 'accuracy', text: 'This record is accurate.' },
            { key: 'effect', text: 'Signing is not agreeing to pay.' },
        ],
        tenant_name: 'Thandi Tenant',
        rooms: [{ name: 'Hall', condition: 'good', photo_count: 4, issues: [{ kind: 'damaged', note: 'Cracked tile' }] }],
        signed,
    },
});

const props = { apiBase: '/api/v1', token: 'secret', unlock: null, passkeyRegistered: false, onUnlock: vi.fn(), onFix: vi.fn(), onBack: vi.fn() };

beforeEach(() => {
    // jsdom has no canvas and logs "Not implemented" through console.error; the pad only needs a context object.
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({} as CanvasRenderingContext2D);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

describe('tenant sign-off', () => {
    it('walks the summary one room per screen, then each declaration', async () => {
        const fetcher = vi.fn().mockResolvedValue(new Response(JSON.stringify(review('unsigned')), { status: 200 }));
        vi.stubGlobal('fetch', fetcher);
        render(<CaptureSignOff {...props} />);

        expect(await screen.findByText('Hall')).toBeTruthy();
        expect(screen.getByText('damaged: Cracked tile')).toBeTruthy();
        expect((fetcher.mock.calls[0][1] as RequestInit & { headers: Record<string, string> }).headers['X-Capture-Token']).toBe('secret');

        expect(screen.getByText('You have reported 1 problem.')).toBeTruthy();
        const proceed = screen.getByRole('button', { name: 'Proceed to Declarations & Sign →' }) as HTMLButtonElement;
        expect(proceed.disabled).toBe(true);
        fireEvent.click(screen.getByLabelText('Yes, I have reported every room, meter and defect.'));
        fireEvent.click(proceed);

        const next = screen.getByRole('button', { name: 'Sign & Seal Record' }) as HTMLButtonElement;
        expect(screen.getByText('I am Thandi Tenant.')).toBeTruthy();
        expect(screen.getByText('This record is accurate.')).toBeTruthy();
        expect(screen.getByText('Signing is not agreeing to pay.')).toBeTruthy();
        expect(screen.getAllByRole('checkbox')).toHaveLength(3);
        expect(next.disabled).toBe(true);
    });

    it('shows meters, keys and flagged items before the final question, and asks again when nothing is reported', async () => {
        const body = review('unsigned');
        const clean = { ...body.data, rooms: [{ name: 'Hall', condition: 'good', photo_count: 4, issues: [] }] };
        const records = [
            { kind: 'meter', key: 'water', label: 'Water', reading: '00123', expected: null, actual: null, condition: null, note: null },
            { kind: 'keys', key: 'key', label: 'Keys', reading: null, expected: null, actual: 2, condition: null, note: null },
            { kind: 'inventory', key: 'kettle', label: 'Kettle', reading: null, expected: 1, actual: 0, condition: 'good', note: null },
        ];
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(JSON.stringify({ data: { ...clean, records } }), { status: 200 })));
        render(<CaptureSignOff {...props} />);

        await screen.findByText('Hall');
        expect(screen.getByText('Water 00123 · 2 keys')).toBeTruthy();
        expect(screen.getByText('Kettle: 0 of 1')).toBeTruthy();
        expect(screen.getByText('You have flagged 1 item.')).toBeTruthy();
    });

    it('asks a specific question when no problem is reported anywhere', async () => {
        const body = review('unsigned');
        const clean = { ...body.data, rooms: [{ name: 'Hall', condition: 'good', photo_count: 4, issues: [] }] };
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(JSON.stringify({ data: clean }), { status: 200 })));
        render(<CaptureSignOff {...props} />);

        await screen.findByText('Hall');
        expect(screen.getByText("You haven't reported any damage or defects anywhere in the unit. Are you sure?")).toBeTruthy();
    });

    it('sends the tenant back to the capture when something is wrong', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(JSON.stringify(review('changed')), { status: 200 })));
        const onFix = vi.fn();
        render(<CaptureSignOff {...props} onFix={onFix} />);

        expect(await screen.findByText('Your record changed after you signed. Check it and sign again.')).toBeTruthy();
        fireEvent.click(screen.getByText('Something is wrong or missing'));
        expect(onFix).toHaveBeenCalled();
    });

    it('emails the copy to the address the tenant types instead of downloading it', async () => {
        const signed = { version: 1, reference: 'SO-7-incoming-v1-aaaaaaaa', signed_at: '2026-11-27T08:00:00Z' };
        const fetcher = vi
            .fn()
            .mockResolvedValueOnce(new Response(JSON.stringify(review('signed', signed)), { status: 200 }))
            .mockResolvedValueOnce(new Response(JSON.stringify({ data: { sent: true } }), { status: 200 }));
        vi.stubGlobal('fetch', fetcher);
        render(<CaptureSignOff {...props} />);

        expect(await screen.findByText('Signed. Thank you.')).toBeTruthy();
        expect(screen.getByText('Reference SO-7-incoming-v1-aaaaaaaa')).toBeTruthy();
        expect(screen.queryByText('Download your copy')).toBeNull();

        fireEvent.click(screen.getByText('Email me a copy'));
        fireEvent.change(screen.getByLabelText('Your email address'), { target: { value: 'thandi@example.com' } });
        fireEvent.click(screen.getByText('Send my copy'));

        expect(await screen.findByText('Sent to thandi@example.com.')).toBeTruthy();
        expect(fetcher.mock.calls[1][0]).toBe('/api/v1/capture/sign-off/email');
        expect(JSON.parse((fetcher.mock.calls[1][1] as RequestInit).body as string)).toEqual({ email: 'thandi@example.com' });
    });

    it('emails the copy to the address on file in one tap, without asking for it', async () => {
        const signed = { version: 1, reference: 'SO-7-incoming-v1-aaaaaaaa', signed_at: '2026-11-27T08:00:00Z' };
        const body = review('signed', signed);
        const fetcher = vi
            .fn()
            .mockResolvedValueOnce(new Response(JSON.stringify({ data: { ...body.data, email_to: 't•••@example.com' } }), { status: 200 }))
            .mockResolvedValueOnce(new Response(JSON.stringify({ data: { sent: true, to: 't•••@example.com' } }), { status: 200 }));
        vi.stubGlobal('fetch', fetcher);
        render(<CaptureSignOff {...props} />);

        await screen.findByText('Signed. Thank you.');
        expect(screen.queryByLabelText('Your email address')).toBeNull();
        fireEvent.click(screen.getByText('Email my copy (t•••@example.com)'));

        expect(await screen.findByText('Sent to t•••@example.com.')).toBeTruthy();
        expect(JSON.parse((fetcher.mock.calls[1][1] as RequestInit).body as string)).toEqual({});
    });

    it('offers the copy on WhatsApp', async () => {
        const signed = { version: 1, reference: 'SO-7-incoming-v1-aaaaaaaa', signed_at: '2026-11-27T08:00:00Z' };
        const body = review('signed', signed);
        const fetcher = vi
            .fn()
            .mockResolvedValueOnce(new Response(JSON.stringify({ data: { ...body.data, whatsapp_to: '•••• 1545' } }), { status: 200 }))
            .mockResolvedValueOnce(new Response(JSON.stringify({ data: { sent: true } }), { status: 200 }));
        vi.stubGlobal('fetch', fetcher);
        render(<CaptureSignOff {...props} />);

        await screen.findByText('Signed. Thank you.');
        fireEvent.click(screen.getByText('WhatsApp me a copy (•••• 1545)'));

        expect(await screen.findByText('Sent on WhatsApp to •••• 1545.')).toBeTruthy();
        expect(fetcher.mock.calls[1][0]).toBe('/api/v1/capture/sign-off/whatsapp');
    });
});
