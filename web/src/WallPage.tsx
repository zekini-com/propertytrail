import { PairScreen, SharedKioskScreen, pairingApi, type EchoLike } from '@zekini/wallboard-react';
import { useCallback, useMemo, useState } from 'react';
import { createEcho, type RealtimeConfig } from './realtime';
import { sharedWallboard, WALL_PATH } from './wallboard';
import { renderTile } from './WallboardTile';

type Props = {
    apiBase: string;
    realtime?: RealtimeConfig | null;
    /** The share token: the part after `#` in the link. Empty on a screen that is still to be linked. */
    token: string;
};

/**
 * A dashboard on a wall screen, with no sign-in: read-only, behind a share link. Opened with a link it shows
 * the board; opened bare it shows a short code that someone signed in types against a dashboard.
 */
export default function WallPage({ apiBase, realtime = null, token: opened }: Props) {
    const [token, setToken] = useState(opened);
    const shared = useMemo(() => sharedWallboard(apiBase), [apiBase]);
    const pairing = useMemo(() => pairingApi(`${apiBase}/wallboard`), [apiBase]);
    const echo = useMemo<EchoLike | null>(
        () => (realtime === null ? null : (createEcho(realtime) as unknown as EchoLike)),
        [realtime],
    );
    const paired = useCallback((linked: string) => {
        // Kept in the fragment, so a reload of the TV reopens the board; a fragment never reaches a server.
        window.history.replaceState(null, '', `${WALL_PATH}#${linked}`);
        setToken(linked);
    }, []);

    if (token === '') {
        return <PairScreen api={pairing} onPaired={paired} />;
    }

    return (
        <SharedKioskScreen
            api={shared.api}
            echo={echo}
            key={token}
            loadValues={shared.loadValues}
            renderPane={renderTile}
            token={token}
        />
    );
}
