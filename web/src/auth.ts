import type { AuthBootstrap } from '@zekini/auth';
import type { RealtimeConfig } from './realtime';

export type Bootstrap = AuthBootstrap & {
    appName: string;
    version: string;
    /** Which build of the app the server handed this page (App\Support\SpaBuild). */
    build?: string;
    /** `© <year> <owner> · v<version>`, as zekini/app-chrome writes it (App\Support\SiteFooter). */
    siteFooter?: string;
    termsUrl: string;
    currentOrganisationId: number | null;
    googleEnabled: boolean;
    ssoEnabled?: boolean;
    /** /login is the shared zekini SSO page: somebody signed out is sent there. */
    ssoLoginPage?: boolean;
    /** This session began at Fleet SSO, so signing out has to end it there too. */
    ssoSession?: boolean;
    /** Where the websocket is (App\Support\RealtimeConfig); null while live updates are off. */
    realtime?: RealtimeConfig | null;
};

export * from '@zekini/auth';
