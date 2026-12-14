import type { AuthBootstrap } from '@zekini/auth';

export type Bootstrap = AuthBootstrap & {
    appName: string;
    version: string;
    /** Which build of the app the server handed this page (App\Support\SpaBuild). */
    build?: string;
    termsUrl: string;
    currentOrganisationId: number | null;
    googleEnabled: boolean;
};

export * from '@zekini/auth';
