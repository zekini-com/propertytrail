import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import '@zekini/ui/alerts.css';
import { ReloadBar } from '@zekini/ui/reload';
import { initTheme } from '@zekini/ui/theme';
import App from './App';
import BrandRoute from './brand/BrandRoute';
import CapturePage from './CapturePage';
import SignPage from './SignPage';
import WallPage from './WallPage';
import { WALLBOARD_API_BASE } from './wallboard';
import './styles.css';

const root = document.getElementById('root');

if (root === null) {
    throw new Error('Root element not found');
}

// Same key as App\Support\ThemeBoot, which themes the page before first paint (standards docs/theme.md).
initTheme({ storageKey: 'propertytrail-theme' });

const signingMatch = /^\/sign\/([^/]+)\/?$/.exec(window.location.pathname);

const apiBase = window.__PROPERTYTRAIL_BOOTSTRAP__?.apiBase ?? '/api/v1';

function page() {
    if (/^\/brand\/?$/.test(window.location.pathname)) {
        return <BrandRoute />;
    }

    if (/^\/capture\/?$/.test(window.location.pathname)) {
        // The token stays in the fragment, so a bookmark or reload resumes the capture.
        return <CapturePage apiBase={apiBase} token={window.location.hash.slice(1)} />;
    }

    if (/^\/wall\/?$/.test(window.location.pathname)) {
        // A dashboard share link: the token is in the fragment. With none, the screen asks to be linked by code.
        return (
            <WallPage
                apiBase={WALLBOARD_API_BASE}
                realtime={window.__PROPERTYTRAIL_BOOTSTRAP__?.realtime}
                token={window.location.hash.slice(1)}
            />
        );
    }

    return signingMatch === null ? <App /> : <SignPage apiBase={apiBase} token={decodeURIComponent(signingMatch[1])} />;
}

// The server says which build it handed this page; the bar offers a reload once it hands out another one
// (standards docs/reload-prompt.md). It never reloads by itself, so a capture in progress is not lost.
const build = window.__PROPERTYTRAIL_BOOTSTRAP__?.build ?? '';

createRoot(root).render(
    <StrictMode>
        <ReloadBar version={{ buildId: build }} />
        {page()}
    </StrictMode>,
);

if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        void navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => undefined);
    });
}
