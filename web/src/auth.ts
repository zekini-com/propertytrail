import type { AuthBootstrap } from '@zekini/auth';
import type { RealtimeConfig } from './realtime';

export type Bootstrap = AuthBootstrap & {
    appName: string;
    version: string;
    /** Which build of the app the server handed this page (App\Support\SpaBuild). */
    build?: string;
    termsUrl: string;
    currentOrganisationId: number | null;
    googleEnabled: boolean;
    /** Where the websocket is (App\Support\RealtimeConfig); null while live updates are off. */
    realtime?: RealtimeConfig | null;
};

export * from '@zekini/auth';
