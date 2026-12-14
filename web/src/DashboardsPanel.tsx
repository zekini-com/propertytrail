import {
    KIOSK_Z_INDEX,
    KioskFrame,
    SavedDashboardsScreen,
    WallboardEditor,
    WallboardKiosk,
    type Dashboard,
    type EchoLike,
    type Pane,
    type Registry,
    type WallboardApi,
} from '@zekini/wallboard-react';
import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react';
import { createEcho, type RealtimeConfig } from './realtime';
import { Button, Card } from './ui';
import {
    createDashboard,
    defaultEntries,
    ensureDefaultPanes,
    loadAccess,
    loadValues,
    signedInWallboard,
} from './wallboard';
import { renderTile } from './WallboardTile';

type Props = {
    apiBase: string;
    csrfToken: string;
    organisationId: number | null;
    /** Where the websocket is, or nothing while live updates are off: a board then says it is offline. */
    realtime?: RealtimeConfig | null;
    viewerId: number;
};

type Mode = { screen: 'list' } | { screen: 'edit'; id: string } | { screen: 'kiosk'; dashboard: Dashboard };

type Editing = { dashboard: Dashboard; library: Pane[]; registry: Registry };

function messageOf(failure: unknown, fallback: string): string {
    return failure instanceof Error && failure.message !== '' ? failure.message : fallback;
}

/** The card colour the editor checks a pane's colours against, read from the one token file (styles.css). */
function surfaceColour(): string | undefined {
    const surface = getComputedStyle(document.documentElement).getPropertyValue('--surface').trim();

    return surface === '' ? undefined : surface;
}

/** One dashboard on the wall: its panes are read once, then the package follows the pushes. */
function Frame(props: { api: WallboardApi; apiBase: string; dashboardId: string; echo: EchoLike | null }) {
    const { api, apiBase, dashboardId, echo } = props;
    const [panes, setPanes] = useState<Pane[]>([]);
    const values = useCallback(() => loadValues(apiBase), [apiBase]);

    useEffect(() => {
        let live = true;

        api.loadDashboard(dashboardId)
            .then((dashboard) => {
                if (live) {
                    setPanes(dashboard.panes ?? []);
                }
            })
            .catch(() => undefined);

        return () => {
            live = false;
        };
    }, [api, dashboardId]);

    return (
        <div style={{ padding: 24 }}>
            <KioskFrame
                api={api}
                dashboardId={dashboardId}
                echo={echo}
                loadValues={values}
                panes={panes}
                renderPane={renderTile}
            />
        </div>
    );
}

/** Links a TV that is showing a code on /wall to one of the viewer's dashboards. */
function LinkScreen({ api, refreshKey }: { api: WallboardApi; refreshKey: number }) {
    const [dashboards, setDashboards] = useState<Dashboard[]>([]);
    const [dashboardId, setDashboardId] = useState('');
    const [code, setCode] = useState('');
    const [notice, setNotice] = useState<{ ok: boolean; text: string } | null>(null);

    useEffect(() => {
        api.listDashboards()
            .then((loaded) => {
                setDashboards(loaded);
                setDashboardId((current) => (loaded.some((dashboard) => dashboard.id === current) ? current : (loaded[0]?.id ?? '')));
            })
            .catch(() => setDashboards([]));
    }, [api, refreshKey]);

    if (dashboards.length === 0) {
        return null;
    }

    async function link(event: FormEvent): Promise<void> {
        event.preventDefault();
        setNotice(null);

        try {
            const answer = await api.pairScreen(dashboardId, code.trim().toUpperCase());
            setNotice({ ok: true, text: answer.message });
            setCode('');
        } catch (failure) {
            setNotice({ ok: false, text: messageOf(failure, 'Could not link the screen.') });
        }
    }

    return (
        <form className="mt-4 flex flex-wrap items-end gap-3 text-sm" onSubmit={(event) => void link(event)}>
            <label>
                Link a screen to
                <select
                    className="ml-2 rounded border border-slate-300 p-1"
                    onChange={(event) => setDashboardId(event.target.value)}
                    value={dashboardId}
                >
                    {dashboards.map((dashboard) => (
                        <option key={dashboard.id} value={dashboard.id}>
                            {dashboard.name}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                Code on the screen
                <input
                    autoComplete="off"
                    className="ml-2 w-28 rounded border border-slate-300 p-1 uppercase"
                    maxLength={6}
                    onChange={(event) => setCode(event.target.value)}
                    required
                    value={code}
                />
            </label>
            <Button type="submit" variant="secondary">
                Link screen
            </Button>
            {notice !== null && (
                <p className={notice.ok ? 'text-emerald-700' : 'text-red-700'} role={notice.ok ? 'status' : 'alert'}>
                    {notice.text}
                </p>
            )}
        </form>
    );
}

/**
 * The organisation's dashboards: the saved list, the editor and the wall display, all drawn by the shared
 * wallboard package (standards docs/customisable-dashboards.md). This app supplies only its figures, who may
 * see them and how a tile looks.
 */
export default function DashboardsPanel({ apiBase, csrfToken, organisationId, realtime = null, viewerId }: Props) {
    const api = useMemo(() => signedInWallboard(apiBase, csrfToken), [apiBase, csrfToken]);
    const echo = useMemo<EchoLike | null>(
        () => (realtime === null ? null : (createEcho(realtime) as unknown as EchoLike)),
        [realtime],
    );
    const [access, setAccess] = useState<{ canEdit: boolean; canView: boolean } | null>(null);
    const [mode, setMode] = useState<Mode>({ screen: 'list' });
    const [editing, setEditing] = useState<Editing | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [listKey, setListKey] = useState(0);

    useEffect(() => {
        if (organisationId === null) {
            return;
        }

        loadAccess(apiBase)
            .then(setAccess)
            .catch(() => setAccess(null));
    }, [apiBase, organisationId]);

    const openEditor = useCallback(
        async (id: string): Promise<void> => {
            setError(null);

            try {
                const [dashboard, library, registry] = await Promise.all([
                    api.loadDashboard(id),
                    api.listPanes(),
                    api.registry(),
                ]);
                setEditing({ dashboard, library, registry });
                setMode({ screen: 'edit', id });
            } catch (failure) {
                setError(messageOf(failure, 'Could not open the dashboard.'));
            }
        },
        [api],
    );

    const startNew = useCallback(async (): Promise<void> => {
        setError(null);

        try {
            const created = await createDashboard(apiBase, csrfToken, 'New dashboard');
            const registry = await api.registry();
            const library = await ensureDefaultPanes(api, registry, await api.listPanes());
            // A new dashboard starts as the default board, saved, so it shows figures before anyone arranges it.
            await api.saveEntries(created.id, defaultEntries(registry, library), created.version);
            await openEditor(created.id);
        } catch (failure) {
            setError(messageOf(failure, 'Could not create the dashboard.'));
            setListKey((key) => key + 1);
        }
    }, [api, apiBase, csrfToken, openEditor]);

    const backToList = useCallback(() => {
        setEditing(null);
        setMode({ screen: 'list' });
        setListKey((key) => key + 1);
    }, []);

    useEffect(() => {
        if (mode.screen !== 'kiosk') {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                backToList();
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [backToList, mode.screen]);

    if (organisationId === null || access === null || !access.canView) {
        return null;
    }

    if (mode.screen === 'kiosk') {
        return (
            <>
                <WallboardKiosk
                    dashboardId={mode.dashboard.id}
                    display={mode.dashboard.display}
                    renderFrame={(id) => <Frame api={api} apiBase={apiBase} dashboardId={id} echo={echo} />}
                />
                <button
                    className="wallboard-exit"
                    onClick={backToList}
                    style={{ zIndex: KIOSK_Z_INDEX + 1 }}
                    type="button"
                >
                    Exit display
                </button>
            </>
        );
    }

    return (
        <Card>
            <div id="dashboards" />
            <h2 className="text-lg font-semibold">Dashboards</h2>
            <p className="mt-2 text-sm text-slate-600">
                Your organisation's figures on one screen. Arrange a board, put it on a wall display, or share it
                with a read-only link.
            </p>

            {error !== null && (
                <p className="mt-3 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">
                    {error}
                </p>
            )}

            <div className="wallboard mt-4 text-sm">
                {mode.screen === 'edit' && editing !== null ? (
                    <WallboardEditor
                        api={api}
                        dashboard={editing.dashboard}
                        defaultEntries={defaultEntries(editing.registry, editing.library)}
                        key={`${editing.dashboard.id}-${editing.dashboard.version}`}
                        library={editing.library}
                        onExit={backToList}
                        onReload={() => void openEditor(editing.dashboard.id)}
                        onSaved={backToList}
                        paneBackground={surfaceColour()}
                        registry={editing.registry}
                        renderPane={renderTile}
                    />
                ) : (
                    <>
                        <SavedDashboardsScreen
                            api={api}
                            canCreate={access.canEdit}
                            hasClients
                            isAdmin={access.canEdit}
                            key={listKey}
                            onEdit={(dashboard) => void openEditor(dashboard.id)}
                            onKiosk={(dashboard) => setMode({ screen: 'kiosk', dashboard })}
                            onNew={() => void startNew()}
                            viewerId={String(viewerId)}
                        />
                        {access.canEdit && <LinkScreen api={api} refreshKey={listKey} />}
                    </>
                )}
            </div>
        </Card>
    );
}
