import {
    sharedWallboardApi,
    wallboardApi,
    type Dashboard,
    type EntryInput,
    type MeasureValue,
    type Pane,
    type Registry,
    type SharedWallboardApi,
    type WallboardApi,
} from '@zekini/wallboard-react';

/**
 * The wallboard package's routes are mounted once, under v1 (config/wallboard.php). They answer the package's
 * own shapes, so they are never read through the v2 envelope, whichever version the rest of the app calls.
 */
export const WALLBOARD_API_BASE = '/api/v1';

/** Where a share link opens in a browser. The token rides in the fragment, which never reaches a server. */
export const WALL_PATH = '/wall';

type Fetch = (input: string, init?: RequestInit) => Promise<Response>;
type Values = Record<string, MeasureValue>;

/** The signed-in client: the package's calls, with this app's CSRF token and a share link people can open. */
export function signedInWallboard(apiBase: string, csrfToken: string): WallboardApi {
    const send: Fetch = (input, init = {}) =>
        fetch(input, {
            ...init,
            credentials: 'same-origin',
            headers: { ...(init.headers as Record<string, string> | undefined), 'X-CSRF-TOKEN': csrfToken },
        });
    const api = wallboardApi(`${apiBase}/wallboard`, send);

    return {
        ...api,
        // The server names its own JSON address; the page that shows the board is this app's /wall.
        issueShare: async (id, options) => {
            const link = await api.issueShare(id, options);
            const token = link.url.split('#')[1] ?? '';

            return { ...link, url: `${window.location.origin}${WALL_PATH}#${token}` };
        },
    };
}

export type MeasureName = { label: string; unit: string };

/** What each figure is called, as the server last said. A share link's kiosk has no registry to ask. */
const names = new Map<string, MeasureName>();

export function measureName(measure: string | null): MeasureName | undefined {
    return measure === null ? undefined : names.get(measure);
}

type ValuesAnswer = {
    data: Values;
    meta?: { can_edit?: boolean; can_view?: boolean; measures?: Record<string, MeasureName> };
};

async function readAnswer(response: Response): Promise<ValuesAnswer> {
    if (!response.ok) {
        throw new Error(`Could not load the figures (${response.status}).`);
    }

    const body = (await response.json()) as ValuesAnswer;

    for (const [measure, name] of Object.entries(body.meta?.measures ?? {})) {
        names.set(measure, name);
    }

    return body;
}

const readValues = (response: Response): Promise<Values> => readAnswer(response).then((body) => body.data);

function signedInAnswer(apiBase: string): Promise<ValuesAnswer> {
    return fetch(`${apiBase}/wallboard-values`, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
    }).then(readAnswer);
}

/** The figures a signed-in screen loads once, and once more after a dropped socket comes back. */
export function loadValues(apiBase: string): Promise<Values> {
    return signedInAnswer(apiBase).then((body) => body.data);
}

/** What the signed-in viewer is offered: nothing, the dashboards, or the dashboards and their editor. */
export function loadAccess(apiBase: string): Promise<{ canEdit: boolean; canView: boolean }> {
    return signedInAnswer(apiBase).then((body) => ({
        canEdit: body.meta?.can_edit === true,
        canView: body.meta?.can_view === true,
    }));
}

/**
 * A share link's client and its figures. The kiosk screen keeps a passcode to itself, so the figures call
 * reuses the headers of the last board load that worked: the token, and the passcode when the link has one.
 */
export function sharedWallboard(apiBase: string): { api: SharedWallboardApi; loadValues: () => Promise<Values> } {
    let accepted: Record<string, string> | null = null;
    let waiting: Array<() => void> = [];

    const send: Fetch = async (input, init = {}) => {
        const response = await fetch(input, init);

        if (response.ok) {
            accepted = { ...(init.headers as Record<string, string>) };
            waiting.forEach((resume) => resume());
            waiting = [];
        }

        return response;
    };

    return {
        api: sharedWallboardApi(`${apiBase}/wallboard`, send),
        loadValues: async () => {
            if (accepted === null) {
                // The board is still loading, or still asking for its passcode.
                await new Promise<void>((resume) => waiting.push(resume));
            }

            return fetch(`${apiBase}/wallboard-values/shared`, {
                cache: 'no-store',
                credentials: 'omit',
                headers: { ...accepted },
            }).then(readValues);
        },
    };
}

/** The package has no create call: a new dashboard is one POST. */
export async function createDashboard(apiBase: string, csrfToken: string, name: string): Promise<Dashboard> {
    const response = await fetch(`${apiBase}/wallboard/dashboards`, {
        body: JSON.stringify({ name }),
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        method: 'POST',
    });

    if (!response.ok) {
        throw new Error(
            response.status === 403
                ? 'Only an organisation admin can create a dashboard.'
                : `Could not create the dashboard (${response.status}).`,
        );
    }

    return ((await response.json()) as { data: Dashboard }).data;
}

export function measureOfPane(pane: Pane): string | null {
    const data = pane.settings['data'];
    const key = typeof data === 'object' && data !== null ? (data as Record<string, unknown>)['measure'] : null;

    return typeof key === 'string' ? key : null;
}

/** How many tiles sit side by side on the 12-column grid of the default board. */
const TILES_PER_ROW = 4;
const TILE = { h: 2, w: 3 };

/**
 * The panes of the default board: one number tile per figure the viewer may see. A pane the viewer already has
 * for a figure is reused; a missing one is created with nothing but its type and measure, so every other
 * setting stays the package's default.
 */
export async function ensureDefaultPanes(api: WallboardApi, registry: Registry, library: Pane[]): Promise<Pane[]> {
    const panes = [...library];

    for (const measure of registry.measures) {
        if (!panes.some((candidate) => measureOfPane(candidate) === measure.key)) {
            panes.push(await api.createPane(measure.label, { data: { measure: measure.key }, type: 'number' }));
        }
    }

    return panes;
}

/** The default board, four tiles to a row, from the panes the viewer has. Reset layout restores exactly this. */
export function defaultEntries(registry: Registry, library: Pane[]): EntryInput[] {
    const entries: EntryInput[] = [];

    for (const measure of registry.measures) {
        const pane = library.find((candidate) => measureOfPane(candidate) === measure.key);

        if (pane !== undefined) {
            const index = entries.length;

            entries.push({
                layout: {
                    ...TILE,
                    x: (index % TILES_PER_ROW) * TILE.w,
                    y: Math.floor(index / TILES_PER_ROW) * TILE.h,
                },
                pane: pane.id,
            });
        }
    }

    return entries;
}
