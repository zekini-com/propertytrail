import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import WallPage from './WallPage';

function respond(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

const BOARD = {
    data: {
        display: { theme: 'dark', rotation: [] },
        entries: [
            {
                id: 'entry-1',
                layout: { h: 2, w: 3, x: 0, y: 0 },
                pane_id: 'pane-1',
                settings: { data: { measure: 'properties' }, type: 'number' },
            },
        ],
        id: 'dash-1',
        name: 'Office wall',
    },
};

const FIGURES = {
    data: { properties: { at: '2026-12-14T08:00:00+00:00', value: 4 } },
    meta: { measures: { properties: { label: 'Properties', unit: 'properties' } } },
};

type Call = { headers: Record<string, string>; method: string; url: string };

/** A server whose share link may sit behind a passcode; it records what each call carried. */
function server(passcode?: string) {
    const calls: Call[] = [];

    vi.stubGlobal(
        'fetch',
        vi.fn((input: RequestInfo | URL, init?: RequestInit) => {
            const url = String(input);
            const headers = { ...(init?.headers as Record<string, string>) };
            calls.push({ headers, method: init?.method ?? 'GET', url });

            if (url.endsWith('/wallboard/pairings')) {
                return Promise.resolve(
                    respond({ code: 'K7P2QX', device_secret: 'secret', expires_at: '2026-12-14T08:10:00+00:00' }),
                );
            }

            if (headers['X-Share-Token'] !== 'tok123') {
                return Promise.resolve(respond({}, 404));
            }

            if (passcode !== undefined && headers['X-Share-Passcode'] !== passcode) {
                return Promise.resolve(respond({}, 428));
            }

            return Promise.resolve(respond(url.endsWith('/wallboard-values/shared') ? FIGURES : BOARD));
        }),
    );

    return calls;
}

function tileText(): string {
    return document.querySelector('[data-wallboard-tile="properties"]')?.textContent ?? '';
}

describe('WallPage', () => {
    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
        vi.useRealTimers();
    });

    it('opens a share link as a read-only board with its figures, the token in headers only', async () => {
        const calls = server();

        render(<WallPage apiBase="/api/v1" token="tok123" />);

        await waitFor(() => expect(tileText()).toContain('4'));
        expect(tileText()).toContain('Properties');
        expect(calls.map((call) => call.url).sort()).toEqual([
            '/api/v1/wallboard-values/shared',
            '/api/v1/wallboard/shared',
        ]);
        expect(calls.every((call) => call.headers['X-Share-Token'] === 'tok123')).toBe(true);
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('asks for a passcode and only then reads the figures, with that passcode', async () => {
        const calls = server('open-sesame');

        render(<WallPage apiBase="/api/v1" token="tok123" />);

        fireEvent.change(await screen.findByLabelText('Passcode'), { target: { value: 'open-sesame' } });
        expect(calls.some((call) => call.url.endsWith('/wallboard-values/shared'))).toBe(false);
        fireEvent.click(screen.getByRole('button', { name: 'Open' }));

        await waitFor(() => expect(tileText()).toContain('4'));
        const figures = calls.filter((call) => call.url.endsWith('/wallboard-values/shared'));
        expect(figures.every((call) => call.headers['X-Share-Passcode'] === 'open-sesame')).toBe(true);
    });

    it('says so when the link is no longer active', async () => {
        server();

        render(<WallPage apiBase="/api/v1" token="revoked" />);

        expect((await screen.findByRole('alert')).textContent).toContain('no longer active');
    });

    it('shows a code to link the screen by when it is opened without a link', async () => {
        const calls = server();

        render(<WallPage apiBase="/api/v1" token="" />);

        expect(await screen.findByText('K7P2QX')).toBeTruthy();
        expect(calls[0]).toMatchObject({ method: 'POST', url: '/api/v1/wallboard/pairings' });
    });
});
