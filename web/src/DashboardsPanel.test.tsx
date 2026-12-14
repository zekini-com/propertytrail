import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DashboardsPanel from './DashboardsPanel';

function respond(body: unknown, status = 200): Response {
    return new Response(status === 204 ? null : JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

const MEASURES = [
    { key: 'properties', label: 'Properties', unit: 'properties' },
    { key: 'active_leases', label: 'Active leases', unit: 'leases' },
];

const REGISTRY = {
    measures: MEASURES.map((measure) => ({
        ...measure,
        default_range: { compare: 'none', preset: 'live' },
        default_type: 'number',
        demographics: [],
        dimensions: [],
        filters: [],
        thresholds: [],
    })),
    types: ['number'],
};

function dashboard(overrides: Record<string, unknown> = {}) {
    return {
        client_id: '3',
        display: { theme: 'dark', rotation: [] },
        id: 'dash-1',
        name: 'Office wall',
        owner_id: '7',
        share_expires_at: null,
        shared: false,
        version: 1,
        visibility: 'only_me',
        ...overrides,
    };
}

type Call = { body: unknown; headers: Record<string, string>; method: string; url: string };

/** A server with one saved dashboard, or none, that records every call the screens make. */
function server(options: { canEdit: boolean; canView?: boolean; saved?: boolean }) {
    const calls: Call[] = [];
    const panes: Array<Record<string, unknown>> = [];

    const fetchMock = vi.fn((input: RequestInfo | URL, init?: RequestInit) => {
        const url = String(input);
        const method = init?.method ?? 'GET';
        const body = typeof init?.body === 'string' ? (JSON.parse(init.body) as Record<string, unknown>) : undefined;
        calls.push({ body, headers: { ...(init?.headers as Record<string, string>) }, method, url });

        if (url.endsWith('/wallboard-values')) {
            return Promise.resolve(
                respond({
                    data: { properties: { at: '2026-12-14T08:00:00+00:00', value: 12 } },
                    meta: {
                        can_edit: options.canEdit,
                        can_view: options.canView ?? true,
                        measures: Object.fromEntries(MEASURES.map(({ key, label, unit }) => [key, { label, unit }])),
                    },
                }),
            );
        }

        if (url.endsWith('/wallboard/dashboards') && method === 'GET') {
            return Promise.resolve(respond({ data: options.saved === false ? [] : [dashboard()] }));
        }

        if (url.endsWith('/wallboard/dashboards') && method === 'POST') {
            return Promise.resolve(respond({ data: dashboard({ name: body?.['name'] }) }, 201));
        }

        if (url.endsWith('/wallboard/registry')) {
            return Promise.resolve(respond({ data: REGISTRY }));
        }

        if (url.endsWith('/wallboard/panes') && method === 'GET') {
            return Promise.resolve(respond({ data: panes }));
        }

        if (url.endsWith('/wallboard/panes') && method === 'POST') {
            const pane = {
                client_id: '3',
                id: `pane-${panes.length + 1}`,
                name: body?.['name'],
                schema_version: 1,
                settings: body?.['settings'],
                version: 1,
            };
            panes.push(pane);

            return Promise.resolve(respond({ data: pane }, 201));
        }

        if (url.endsWith('/wallboard/dashboards/dash-1/entries')) {
            return Promise.resolve(respond({ data: dashboard({ version: 2 }) }));
        }

        if (url.endsWith('/wallboard/dashboards/dash-1/share')) {
            return Promise.resolve(
                respond({ expires_at: null, url: 'https://propertytrail.test/api/v1/wallboard/shared#tok123' }, 201),
            );
        }

        if (url.endsWith('/wallboard/dashboards/dash-1/pair')) {
            return Promise.resolve(respond({ code: 'ABC123', message: 'Screen linked. It opens the board in a moment.' }));
        }

        if (url.endsWith('/wallboard/dashboards/dash-1')) {
            return Promise.resolve(
                respond({
                    data: dashboard({
                        entries: panes.map((pane, index) => ({
                            id: `entry-${index}`,
                            layout: { h: 2, w: 3, x: index * 3, y: 0 },
                            overrides: null,
                            pane_id: pane['id'],
                        })),
                        panes: panes.length > 0 ? panes : [
                            {
                                client_id: '3',
                                id: 'pane-a',
                                name: 'Properties',
                                schema_version: 1,
                                settings: { data: { measure: 'properties' }, type: 'number' },
                                version: 1,
                            },
                        ],
                        ...(panes.length > 0
                            ? {}
                            : {
                                  entries: [
                                      { id: 'entry-a', layout: { h: 2, w: 3, x: 0, y: 0 }, overrides: null, pane_id: 'pane-a' },
                                  ],
                              }),
                        version: 2,
                    }),
                }),
            );
        }

        return Promise.resolve(respond({}, 404));
    });

    vi.stubGlobal('fetch', fetchMock);

    return calls;
}

function panel() {
    return render(<DashboardsPanel apiBase="/api/v1" csrfToken="csrf-1" organisationId={3} viewerId={7} />);
}

describe('DashboardsPanel', () => {
    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('shows nothing to a member who may not see organisation-wide figures', async () => {
        const calls = server({ canEdit: false, canView: false });

        const { container } = panel();

        await waitFor(() => expect(calls.some((call) => call.url.endsWith('/wallboard-values'))).toBe(true));
        expect(container.textContent).toBe('');
        expect(calls.some((call) => call.url.includes('/wallboard/dashboards'))).toBe(false);
    });

    it('lists the saved dashboards without New or the screen link for a viewer who cannot edit', async () => {
        server({ canEdit: false });

        panel();

        expect(await screen.findByText('Office wall')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Kiosk' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'New' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Link screen' })).toBeNull();
    });

    it('starts a new dashboard as the default board, one tile per figure, and opens it in the editor', async () => {
        const calls = server({ canEdit: true, saved: false });

        panel();
        fireEvent.click(await screen.findByRole('button', { name: 'New' }));

        expect(await screen.findByRole('button', { name: 'Reset layout' })).toBeTruthy();

        const created = calls.filter((call) => call.method === 'POST' && call.url.endsWith('/wallboard/panes'));
        expect(created.map((call) => call.body)).toEqual([
            { name: 'Properties', settings: { data: { measure: 'properties' }, type: 'number' } },
            { name: 'Active leases', settings: { data: { measure: 'active_leases' }, type: 'number' } },
        ]);

        const saved = calls.find((call) => call.url.endsWith('/dashboards/dash-1/entries'));
        expect(saved?.body).toEqual({
            entries: [
                { layout: { h: 2, w: 3, x: 0, y: 0 }, pane: 'pane-1' },
                { layout: { h: 2, w: 3, x: 3, y: 0 }, pane: 'pane-2' },
            ],
            version: 1,
        });
        expect(saved?.headers['X-CSRF-TOKEN']).toBe('csrf-1');
    });

    it('hands out a share link that opens the wall page, not the JSON address the server names', async () => {
        server({ canEdit: true });

        panel();
        fireEvent.click(await screen.findByRole('button', { name: 'Share' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Create link' }));

        expect(await screen.findByDisplayValue(`${window.location.origin}/wall#tok123`)).toBeTruthy();
    });

    it('links a screen by the code it shows', async () => {
        const calls = server({ canEdit: true });

        panel();
        fireEvent.change(await screen.findByLabelText('Code on the screen'), { target: { value: 'abc123' } });
        fireEvent.click(screen.getByRole('button', { name: 'Link screen' }));

        expect((await screen.findByRole('status')).textContent).toContain('Screen linked');
        expect(calls.find((call) => call.url.endsWith('/dashboards/dash-1/pair'))?.body).toEqual({ code: 'ABC123' });
    });

    it('puts a dashboard on the wall with its figure and leaves again on Exit', async () => {
        server({ canEdit: false });

        panel();
        fireEvent.click(await screen.findByRole('button', { name: 'Kiosk' }));

        const tile = await waitFor(() => {
            const found = document.querySelector('[data-wallboard-tile="properties"]');
            expect(found?.textContent).toContain('12');

            return found;
        });
        expect(tile?.textContent).toContain('Properties');
        // No socket was handed over, so the board must not claim to be live.
        expect(document.querySelector('[data-stale]')).not.toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Exit display' }));

        expect(await screen.findByRole('button', { name: 'Kiosk' })).toBeTruthy();
        expect(document.querySelector('[data-wallboard-kiosk]')).toBeNull();
    });
});
