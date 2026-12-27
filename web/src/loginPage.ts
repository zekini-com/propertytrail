import type { Bootstrap } from './auth';

/**
 * Whether somebody signed out is sent to the shared SSO page at /login. Not while they still owe a two-factor code,
 * which this app asks for itself, and not from /login, which would load itself over and over.
 */
export function leavesForLoginPage(
    bootstrap: Bootstrap | undefined,
    location: Pick<Location, 'pathname' | 'search'>,
): boolean {
    return (
        bootstrap?.ssoLoginPage === true &&
        !bootstrap.authenticated &&
        bootstrap.twoFactorPending !== true &&
        !new URLSearchParams(location.search).has('auth_error') &&
        location.pathname.replace(/\/$/, '') !== '/login'
    );
}
